<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\TrackingLink;
use App\Models\User;
use App\Services\Messaging\BookingNotifier;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The despatch status engine. Enforces the legal job lifecycle, writes the full
 * audit trail (every transition with actor and GPS position), and fires the
 * side effects each status implies — e.g. generating the tracking link and
 * sending it to the customer the moment the driver goes En Route.
 */
class BookingStatusService
{
    /**
     * Transitions a driver may perform on their own job. Cancelled and No-Show
     * are deliberately EXCLUDED — only an admin (Majid / the office) can mark
     * those.
     */
    private const DRIVER_ALLOWED = ['accepted', 'en_route', 'arrived', 'collected', 'complete'];

    public function __construct(
        private readonly RotationService $rotation,
        private readonly BookingNotifier $notifier,
        private readonly WaitingListService $waitingList,
        private readonly \App\Services\Push\WebPushService $push,
        private readonly \App\Services\Watchdog\AdminAlerts $adminAlerts,
        private readonly \App\Services\Telephony\TwilioProxyService $proxy,
    ) {}

    public function canTransition(BookingStatus $from, BookingStatus $to): bool
    {
        return $from->canTransitionTo($to);
    }

    /**
     * Allocate a driver to a booking with one tap (manual override). Moves the
     * booking to "allocated". Does NOT advance the rotation pointer — manual
     * allocation is a deliberate override of the rotation.
     */
    public function allocateDriver(Booking $booking, User $driver, User $actor): Booking
    {
        return DB::transaction(function () use ($booking, $driver, $actor) {
            $booking->forceFill(['driver_id' => $driver->id])->save();

            return $this->transition($booking, BookingStatus::Allocated, $actor, note: "Allocated to {$driver->name}");
        });
    }

    /**
     * Auto-allocate using the rotation engine (Executive saloon jobs). Returns
     * the booking; driver is null when the vehicle type does not affect rotation.
     */
    public function autoAllocate(Booking $booking, User $actor): Booking
    {
        return DB::transaction(function () use ($booking, $actor) {
            $driver = $this->rotation->allocate($booking);

            if ($driver) {
                $this->transition($booking->refresh(), BookingStatus::Allocated, $actor, note: "Auto-allocated to {$driver->name} (rotation)");
            }

            return $booking->refresh();
        });
    }

    /**
     * A public web booking has just been PAID in full (Square webhook). Promote it
     * from a pending request to a confirmed job: stamp the VAT breakdown for the
     * receipt, allocate a rotation driver where the vehicle type uses rotation,
     * build the calendar event (the sync job pushes it to Google when live), and
     * tell the office. Idempotent — safe to call again on a repeated webhook, and
     * a no-op for anything that isn't a still-pending paid web booking.
     */
    public function confirmPaidWebBooking(Booking $booking, ?User $actor = null, bool $emailCustomer = true): Booking
    {
        if ($booking->source !== 'web'
            || ($booking->payment_status ?? null) !== 'paid'
            || $booking->status !== BookingStatus::Pending) {
            return $booking;
        }

        return DB::transaction(function () use ($booking, $actor, $emailCustomer) {
            // Freeze the VAT split at the moment of payment for the receipt.
            if ($vat = $booking->fareVatBreakdown()) {
                $booking->forceFill(['meta' => array_merge($booking->meta ?? [], [
                    'vat' => $vat,
                    'confirmed_paid_at' => now()->toIso8601String(),
                ])])->save();
            }

            // Consume a voucher only now the booking is actually paid (so an
            // abandoned checkout never burns a one-use code). Idempotent.
            $voucherMeta = $booking->meta['voucher'] ?? null;
            if (is_array($voucherMeta) && ! empty($voucherMeta['id']) && empty($voucherMeta['redeemed'])) {
                if ($voucher = \App\Models\Voucher::find($voucherMeta['id'])) {
                    $voucher->redeem();
                }
                $meta = $booking->meta ?? [];
                $meta['voucher']['redeemed'] = now()->toIso8601String();
                $booking->forceFill(['meta' => $meta])->save();
            }

            // Rotation for executive-saloon-style jobs; null for others (left for
            // the office to allocate by hand).
            $driver = $this->rotation->allocate($booking);
            if ($driver) {
                $booking->forceFill(['driver_id' => $driver->id])->save();
                $booking->statusHistory()->create([
                    'from_status' => BookingStatus::Pending->value,
                    'to_status' => BookingStatus::Allocated->value,
                    'changed_by' => $actor?->id,
                    'note' => "Auto-allocated to {$driver->name} (rotation) — web booking paid",
                    'created_at' => now(),
                ]);
                $booking->forceFill(['status' => BookingStatus::Allocated->value])->save();
            }

            // Build our calendar event; pushed to Google by cet:sync-calendar when
            // the integration is live. Never fatal to the confirmation.
            try {
                app(\App\Services\CalendarEventBuilder::class)
                    ->buildFor($booking->fresh(['customer', 'vehicleType', 'airport', 'driver']));
            } catch (\Throwable) {
            }

            $fresh = $booking->fresh();

            // Email the customer the PAID confirmation + invoice (once) — unless the office
            // marked it paid by hand: then the office sends it themselves (never automatic).
            if ($emailCustomer) {
                $this->emailPaidConfirmation($fresh);
            }
            $fresh = $fresh->fresh();

            $name = $fresh->bookerName();
            \App\Models\WatchdogEvent::log('web_booking_paid', 'Web booking PAID — '.$name, 'info', $fresh);
            $this->adminAlerts->notify('web_booking',
                '💳 Web booking PAID — '.$name,
                $name.' paid £'.number_format((float) ($fresh->fareGross() ?? 0), 2).' online for '
                    .$fresh->pickup_at?->format('D d M, H:i').'.'
                    .($fresh->driver ? ' Auto-allocated to '.$fresh->driver->name.'.' : ' Needs a driver.'),
                'info', $fresh);

            return $fresh;
        });
    }

    /**
     * Send the customer the PAID booking confirmation (with the invoice attached)
     * once their payment lands — for ANY booking (web or office-made), with a
     * customer email, exactly once. Uses its own `paid_email_sent` flag so it
     * fires even when a pending confirmation was already emailed at booking time.
     * A send failure is reported to the office, never fatal.
     */
    public function emailPaidConfirmation(Booking $booking): void
    {
        // Once per PAYMENT, not once per booking: a balance paid after a re-price
        // (£55 then £45) is a new payment and gets its own receipt.
        if (! $this->paidEmailDue($booking, 'paid_email_sent', 'paid_email_for')) {
            return;
        }
        // Only a booking that's now fully paid gets the PAID confirmation — a part
        // payment (deposit link) must not tell the customer they're all settled.
        if (($booking->transactionsAmountDue() ?? 0) > 0.009) {
            return;
        }
        // Never auto-email an IMPORTED customer (ETO / calendar migration data) — the
        // same rule the rest of the system follows. In-system bookings (web / phone /
        // intake) have no import marker and are fine to email.
        if (in_array($booking->source_system, ['eto', 'calendar'], true)) {
            return;
        }
        // Safety gate: never auto-email about an old, finished, cancelled or
        // address-less booking.
        $reason = '';
        if (! $booking->customerEmailAllowed($reason)) {
            \Illuminate\Support\Facades\Log::info('[email] paid confirmation skipped ('.$reason.') for '.$booking->reference);

            return;
        }

        try {
            \Illuminate\Support\Facades\Mail::to($booking->customer->email)
                ->send(new \App\Mail\BookingConfirmationMail($booking, paid: true));
            $booking->forceFill(['meta' => array_merge($booking->meta ?? [], array_filter([
                'paid_email_sent' => now()->toIso8601String(),
                'paid_email_for' => $booking->meta['square_payment']['id'] ?? null,
            ]))])->save();
        } catch (\Throwable $e) {
            \App\Support\MailFailure::report('paid booking confirmation', $e, $booking);
        }
    }

    /**
     * Has this booking's CURRENT online payment not had this email yet? A flag
     * with no payment id (sent before per-payment tracking, or a hand "Mark
     * paid") counts as sent for the first recorded payment.
     */
    private function paidEmailDue(Booking $booking, string $sentFlag, string $forFlag): bool
    {
        $meta = $booking->meta ?? [];
        if (empty($meta[$sentFlag])) {
            return true;
        }
        $current = $meta['square_payment']['id'] ?? null;
        if ($current === null) {
            return false;
        }
        $sentFor = $meta[$forFlag] ?? ($meta['square_payment']['history'][0]['id'] ?? $current);

        return $sentFor !== $current;
    }

    /**
     * Should the reconcile sweep re-run the paid flow for this booking? True when
     * its latest online payment is recorded but the office or (an emailable)
     * customer still hasn't had the paid email for it — e.g. the send failed.
     */
    public function paidEmailsOutstanding(Booking $booking): bool
    {
        if (blank($booking->meta['square_payment'] ?? null)) {
            return false;
        }
        if (filled(config('cet.ops_email')) && $this->paidEmailDue($booking, 'office_email_paid_sent', 'office_email_paid_for')) {
            return true;
        }
        $reason = '';

        // A payment the OFFICE recorded by hand never auto-emails the customer — the
        // office sends that copy itself (without this, the 5-minute sweep emailed the
        // customer after every manual "Mark paid").
        return ! $booking->latestPaymentIsOfficeRecorded()
            && ! in_array($booking->source_system, ['eto', 'calendar'], true)
            && $booking->customerEmailAllowed($reason)
            && ($booking->transactionsAmountDue() ?? 0) <= 0.009
            && $this->paidEmailDue($booking, 'paid_email_sent', 'paid_email_for');
    }

    /**
     * Notify the OFFICE (ops inbox) about a booking at a given stage — 'new'
     * when a booking is created, 'paid' when its fare is paid online. Sent at
     * most once per stage per booking (stamped in meta) so retries/webhooks
     * don't double-send. No-op when there's no ops inbox configured.
     */
    public function emailOffice(Booking $booking, string $stage = 'new'): void
    {
        $ops = $booking->officeInbox(); // PVT inbox for non-VAT once enabled
        $flag = 'office_email_'.$stage.'_sent';
        if (blank($ops)) {
            return;
        }
        // "Payment received" goes once per PAYMENT (a balance after a re-price is a
        // new payment); the other stages once per booking.
        $due = $stage === 'paid'
            ? $this->paidEmailDue($booking, $flag, 'office_email_paid_for')
            : empty($booking->meta[$flag]);
        if (! $due) {
            return;
        }

        try {
            \Illuminate\Support\Facades\Mail::to($ops)
                ->send(new \App\Mail\OfficeBookingMail($booking->fresh(), $stage));
            $booking->forceFill(['meta' => array_merge($booking->meta ?? [], array_filter([
                $flag => now()->toIso8601String(),
                'office_email_paid_for' => $stage === 'paid' ? ($booking->meta['square_payment']['id'] ?? null) : null,
            ]))])->save();
        } catch (\Throwable $e) {
            // Was a log line only — now it also lands on the dashboard alerts and
            // the booking's email history, so a missed office email is seen.
            \App\Support\MailFailure::report('office booking email ('.$stage.')', $e, $booking, $ops);
        }
    }

    /**
     * A fare has just been paid — the single entry point however we learn of it
     * (a provider webhook, or the office opening a booking the webhook was missed
     * for). Idempotent: every step is guarded, so it's safe to call repeatedly.
     *
     *  1. Heal the status column to paid (a recorded payment is authoritative).
     *  2. Web bookings: allocate + build the calendar + alert the office.
     *  3. Email the CUSTOMER the paid confirmation + invoice (once).
     *  4. Email the OFFICE the "payment received" confirmation (once) — so admins
     *     always get the second email when a customer pays.
     */
    public function onFarePaid(Booking $booking, bool $emailCustomer = true): Booking
    {
        // One at a time per booking (15 Nov 2026: two webhook events for the same
        // payment arrived together and BOTH sent the customer and the office their
        // "paid" emails before either was stamped). A second caller waits for the
        // first to finish, then finds everything already done.
        $lock = null;
        try {
            $lock = \Illuminate\Support\Facades\Cache::lock('fare-paid:'.$booking->id, 60);
            $lock->block(20);
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            return $booking->fresh() ?? $booking; // still busy after 20s: the first run handles it
        } catch (\Throwable) {
            $lock = null; // lock store unavailable — never let that stop a payment being processed
        }
        try {
            return $this->onFarePaidLocked($booking, $emailCustomer);
        } finally {
            try {
                $lock?->release();
            } catch (\Throwable) {
            }
        }
    }

    private function onFarePaidLocked(Booking $booking, bool $emailCustomer): Booking
    {
        $booking->reconcilePaidStatus();
        $fresh = $booking->fresh();
        // A first web payment already raises "Web booking PAID" below.
        $webPaidAlertFires = $fresh->source === 'web' && $fresh->status === BookingStatus::Pending
            && ($fresh->payment_status ?? null) === 'paid';

        // Web bookings: allocation + calendar + web-paid alert (internally guarded
        // to source=web, paid, still pending). The customer email waits until the
        // rest of the trip is settled below, so the one receipt reads right.
        $this->confirmPaidWebBooking($fresh, null, false);
        $fresh = $fresh->fresh();

        // A return CAN be paid in one go (the combined pay link charges the whole
        // trip) — but a leg is also often paid on its OWN. Only settle the other
        // legs when THIS payment actually covered the whole group total; never mark a
        // sibling paid off a single-leg payment (that falsely showed the unpaid
        // return as paid and emailed the customer). The amount recorded on this leg
        // is the authority.
        $group = $fresh->tripBookings();
        if ($group->count() > 1) {
            $thisPaid = (float) ($fresh->meta['square_payment']['amount'] ?? 0);
            if ($thisPaid <= 0) {
                $thisPaid = (float) $fresh->transactionsPaidTotal();
            }
            // What's PAYABLE (VAT-inclusive on a VAT invoice) — the pay link charges
            // that, so the fare before VAT would leave each leg showing VAT owed.
            $groupTotal = round($group->sum(fn (Booking $b) => (float) ($b->amountPayable() ?? 0)), 2);
            // Only cascade when the payment genuinely covers the whole trip.
            if ($groupTotal > 0 && $thisPaid + 0.01 >= $groupTotal) {
                $basePaymentId = $fresh->meta['square_payment']['id'] ?? ('GRP-'.$fresh->id);
                $entity = $fresh->meta['square_payment']['entity'] ?? null;
                foreach ($group as $leg) {
                    if ($leg->is($fresh) || $leg->fareIsPaid()) {
                        continue;
                    }
                    $legPaymentId = $basePaymentId.'-L'.$leg->id;
                    $leg->markFarePaid($legPaymentId, (float) ($leg->amountPayable() ?? 0), $entity);
                    // ONE receipt per trip: the paying leg's confirmation lists every
                    // journey, so count it as sent for this leg too — otherwise this
                    // leg, the reconcile sweep or opening the booking emails the
                    // customer a duplicate.
                    $leg = $leg->fresh();
                    $leg->forceFill(['meta' => array_merge($leg->meta ?? [], [
                        'paid_email_sent' => now()->toIso8601String(),
                        'paid_email_for' => $legPaymentId,
                        // ONE office "Payment received" per trip too (27 Nov 2026: a £264
                        // return sent the office two, one per leg, two minutes apart).
                        'office_email_paid_sent' => now()->toIso8601String(),
                        'office_email_paid_for' => $legPaymentId,
                    ])])->save();
                    $leg->reconcilePaidStatus();
                    // Mark it paid + confirm the web booking, never a customer email.
                    $this->confirmPaidWebBooking($leg->fresh(), null, false);
                }
            }
        }
        $fresh = $fresh->fresh();

        // The two confirmation emails, each sent at most once, AFTER the whole trip
        // is settled (sent before, a £220 return read "Paid £115, Remaining £105").
        // A payment the OFFICE recorded by hand ($emailCustomer = false) notifies the
        // office only — the customer copy is sent with 'Send confirmation to customer'.
        if ($emailCustomer) {
            $this->emailPaidConfirmation($fresh);
        }
        $this->emailOffice($fresh->fresh(), 'paid');

        if ($emailCustomer && ! $webPaidAlertFires) {
            $this->alertPaymentReceived($fresh->fresh());
        }

        // Paid → the red "awaiting payment" alerts for this trip clear themselves
        // (directors, 18 Dec 2026). Only the payment alerts; nothing else is touched.
        if ($fresh->fresh()->fareIsPaid()) {
            self::clearUnpaidAlerts($fresh->tripBookings()->pluck('id')->push($fresh->id)->unique()->all());
        }

        return $fresh->fresh();
    }

    /** Acknowledge the open "new booking / awaiting payment" alerts for these bookings. */
    public static function clearUnpaidAlerts(array $bookingIds): void
    {
        try {
            \App\Models\WatchdogEvent::whereIn('booking_id', $bookingIds)->whereNull('acknowledged_at')
                ->where(fn ($q) => $q->whereIn('event_type', ['web_booking', 'new_booking_repeat', 'awaiting_payment'])
                    ->orWhere('event_type', 'like', 'unpaid_%'))
                ->update(['acknowledged_at' => now()]);
        } catch (\Throwable) {
            // never block a payment over the alerts feed
        }
    }

    /**
     * Tell the office the moment a CARD payment lands (Stripe/Square, any booking —
     * office-made or a website balance). 25 Nov 2026: a £105 card-link payment came in
     * and only an email went; nothing on the dashboard or phone. Once per payment.
     */
    private function alertPaymentReceived(Booking $booking): void
    {
        $sq = $booking->meta['square_payment'] ?? [];
        $last = ! empty($sq['history']) ? end($sq['history']) : $sq;
        $paymentId = $last['id'] ?? null;
        if (! $paymentId || ($booking->meta['payment_alert_for'] ?? null) === $paymentId) {
            return;
        }
        // Only a FRESH payment (last 2 hours): opening an old booking or the reconcile
        // sweep must never fire alerts for payments taken days ago.
        $at = ! empty($last['at']) ? \Illuminate\Support\Carbon::parse($last['at']) : null;
        if (! $at || $at->lt(now()->subHours(2))) {
            return;
        }
        $booking->forceFill(['meta' => array_merge($booking->meta ?? [], ['payment_alert_for' => $paymentId])])->save();

        // The PAYER is whoever booked (Claire pays for Guillaume's trip), not the passenger.
        $name = $booking->bookerName();
        $pax = $booking->displayName();
        $paxPart = filled($pax) && strcasecmp(trim((string) $pax), trim($name)) !== 0 ? $pax.', ' : '';
        $amount = '£'.number_format((float) ($last['amount'] ?? 0), 2);
        $due = (float) ($booking->transactionsAmountDue() ?? 0);
        $title = '💳 Payment received — '.$amount.' from '.$name;
        $body = $name.' paid '.$amount.' by card for '.$booking->reference
            .($booking->pickup_at || $paxPart ? ' ('.$paxPart.($booking->pickup_at?->format('D d M, H:i') ?? '').')' : '').'. '
            .($due > 0.009 ? '£'.number_format($due, 2).' still due.' : 'Fully paid.');

        try {
            \App\Models\WatchdogEvent::log('payment_received', $title, 'info', $booking, null, $body);
            $this->adminAlerts->notify('payment_received', $title, $body, 'info', $booking);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Payment alert failed for '.$booking->reference.': '.$e->getMessage());
        }
    }

    /**
     * Driver declines an offered (allocated) job: it returns to the pending pool
     * and the driver is cleared so the office (or rotation) can re-offer it.
     */
    public function declineJob(Booking $booking, User $driver): Booking
    {
        // Only an OFFER (allocated) or an accepted job the driver hasn't set off on can be
        // declined. QA 25 Nov 2026: a completed job went back to Pending with no driver,
        // and an en-route job was dropped after the customer's tracking link had gone out.
        if (! in_array($booking->status, [BookingStatus::Allocated, BookingStatus::Accepted], true)) {
            throw new InvalidArgumentException('This job can’t be declined now — it’s '.strtolower($booking->status->label()).'. Please call the office.');
        }

        $declined = DB::transaction(function () use ($booking, $driver) {
            $note = "Declined by {$driver->name}";
            $booking->statusHistory()->create([
                'from_status' => $booking->status->value,
                'to_status' => BookingStatus::Pending->value,
                'changed_by' => $driver->id,
                'note' => $note,
                'created_at' => now(),
            ]);
            $booking->forceFill(['status' => BookingStatus::Pending->value, 'driver_id' => null])->save();

            // Declined → the driver loses the masked line immediately.
            $this->proxy->closeSession($booking, 'driver declined');

            return $booking;
        });

        // Tell the office straight away: the job needs a new driver.
        try {
            $soon = $booking->pickup_at && $booking->pickup_at->lte(now()->addHours(6));
            app(\App\Services\Watchdog\AdminAlerts::class)->notifyDirectors(
                'unallocated',
                'Driver declined '.$booking->reference,
                $driver->name.' declined '.$booking->reference.' ('.$booking->pickup_at?->timezone(config('app.timezone'))->format('D d M H:i').'). It needs a new driver.',
                $soon ? 'critical' : 'warning',
                $booking,
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Decline alert failed: '.$e->getMessage());
        }

        return $declined;
    }

    /**
     * Perform a status transition, recording history (+ GPS) and side effects.
     *
     * @throws InvalidArgumentException when the transition is not permitted
     * @throws AuthorizationException when the actor may not perform it
     */
    public function transition(
        Booking $booking,
        BookingStatus $to,
        User $actor,
        ?float $lat = null,
        ?float $lng = null,
        ?string $note = null,
    ): Booking {
        $from = $booking->status;

        if ($from === $to) {
            return $booking;
        }

        if (! $this->canTransition($from, $to)) {
            throw new InvalidArgumentException("Cannot move a booking from {$from->value} to {$to->value}.");
        }

        $this->authorise($booking, $to, $actor);

        return $this->apply($booking, $from, $to, $actor, $lat, $lng, $note);
    }

    /**
     * Admin override — set a booking straight to a status (e.g. Completed, No
     * Show, Cancelled) from the dispatch board without walking every step of the
     * flow. Still authorised (admins only), logged, and fires the same side
     * effects (review request, waiting-list notify) as a normal transition.
     */
    public function forceTransition(Booking $booking, BookingStatus $to, User $actor, ?string $note = null): Booking
    {
        $from = $booking->status;
        if ($from === $to) {
            return $booking;
        }

        $this->authorise($booking, $to, $actor);

        return $this->apply($booking, $from, $to, $actor, null, null, $note);
    }

    /**
     * A DRIVER closing their OWN job from the drop-off. Skips the sequential
     * requirement (normally Complete only follows "Passenger on board"), so a
     * driver who's actually at the destination can ALWAYS finish — even if an
     * intermediate tap was missed on a long job. The caller (driver job screen /
     * link) still enforces the only rule that matters: within ~1 mile of the
     * drop-off with location on. Records the completing GPS fix, and only fires
     * from a live, accepted state so it can't resurrect a pending/allocated job.
     */
    public function completeByDriver(Booking $booking, ?User $driver, ?float $lat = null, ?float $lng = null): Booking
    {
        $from = $booking->status;
        if ($from === BookingStatus::Complete) {
            return $booking;
        }
        // Normal sequential path still applies when it legally can (keeps POB side
        // effects etc.); only short-circuit when the driver skipped a step.
        if ($this->canTransition($from, BookingStatus::Complete)) {
            return $this->apply($booking, $from, BookingStatus::Complete, $driver, $lat, $lng, null);
        }
        if (! in_array($from, [BookingStatus::Accepted, BookingStatus::EnRoute, BookingStatus::Arrived, BookingStatus::Collected], true)) {
            throw new InvalidArgumentException("Can't complete a job from {$from->value}.");
        }
        if ($driver) {
            $this->authorise($booking, BookingStatus::Complete, $driver);
        }

        return $this->apply($booking, $from, BookingStatus::Complete, $driver, $lat, $lng, 'completed at drop-off');
    }

    /**
     * A driver working the job through the shareable LINK (no login). The token
     * is the authentication; we still enforce a legal, driver-permitted step.
     * The change is stamped to the assigned user if there is one, else recorded
     * with no user and a "via job link" note.
     */
    public function linkTransition(Booking $booking, BookingStatus $to, ?float $lat = null, ?float $lng = null): Booking
    {
        $from = $booking->status;
        if ($from === $to) {
            return $booking;
        }
        if (! $this->canTransition($from, $to)) {
            throw new InvalidArgumentException("Cannot move a booking from {$from->value} to {$to->value}.");
        }
        if (! in_array($to->value, self::DRIVER_ALLOWED, true)) {
            throw new AuthorizationException('That status change is not allowed from the driver link.');
        }

        return $this->apply($booking, $from, $to, $booking->driver, $lat, $lng, 'via job link');
    }

    /** Persist the status change, record history and fire side effects. */
    private function apply(
        Booking $booking,
        BookingStatus $from,
        BookingStatus $to,
        ?User $actor,
        ?float $lat,
        ?float $lng,
        ?string $note,
    ): Booking {
        return DB::transaction(function () use ($booking, $from, $to, $actor, $lat, $lng, $note) {
            // Stamp that a PERSON set this status in the app. This is the office's
            // (or driver's) decision and it must STICK — the ETO email ingestion
            // won't silently revert it (e.g. re-cancel a booking the office put
            // back to allocated). Only in-app changes come through here; the email
            // importer writes status directly and never sets this lock.
            $booking->forceFill([
                'status' => $to->value,
                'meta' => array_merge($booking->meta ?? [], [
                    'status_locked_at' => now()->toIso8601String(),
                    'status_locked_to' => $to->value,
                ]),
            ])->save();

            $booking->statusHistory()->create([
                'from_status' => $from->value,
                'to_status' => $to->value,
                'changed_by' => $actor?->id,
                'gps_latitude' => $lat,
                'gps_longitude' => $lng,
                'note' => $note,
                'created_at' => now(),
            ]);

            $this->fireSideEffects($booking, $to);

            // Control-tower log: every transition is a feed row; no-show and
            // cancel are called out by name so the office spots them.
            $flagged = in_array($to, [BookingStatus::NoShow, BookingStatus::Cancelled], true);
            $who = $booking->driver?->name ?? 'unassigned';
            $title = $booking->pickup_at->format('H:i').' '.$booking->displayName().' → '.$to->label().' · '.$who;
            \App\Models\WatchdogEvent::log($flagged ? $to->value : 'status_changed', $title, 'info', $booking);

            // No-show / cancel also buzz the office phones immediately.
            if ($flagged) {
                $this->adminAlerts->notify('no_show_cancel', $to->label().' — '.$booking->pickup_at->format('H:i'), $title, 'info', $booking);
            }

            return $booking;
        });
    }

    private function authorise(Booking $booking, BookingStatus $to, User $actor): void
    {
        if ($actor->isAdmin()) {
            return;
        }

        if ($actor->isDriver()) {
            $ownsJob = $booking->driver_id === $actor->id;
            $allowed = in_array($to->value, self::DRIVER_ALLOWED, true);

            if ($ownsJob && $allowed) {
                return;
            }
        }

        throw new AuthorizationException('You are not permitted to make this status change.');
    }

    private function fireSideEffects(Booking $booking, BookingStatus $to): void
    {
        // Progress pings to the office (set off / arrived / POB / complete) are
        // only useful for LIVE jobs — today's and future ones. A past job (pickup
        // before today) being marked up retroactively by an admin isn't live, so
        // it must NOT buzz the office. Present + future only.
        $liveJob = $booking->pickup_at && $booking->pickup_at->gte(now()->startOfDay());

        // "Here's your driver" the moment a driver is allocated. Force-reload the
        // driver/vehicle relations so a stale (rotation-time) driver isn't used.
        if ($to === BookingStatus::Allocated && $booking->driver_id) {
            // Auto-fill the driver's pay (90% of the fare) the moment a job is
            // allocated, so "driver owed" is already correct in payroll without the
            // office confirming each one. Won't overwrite a price already offered.
            $booking->applyDefaultDriverPay();

            // Number masking FIRST: open the Twilio Proxy session so the
            // driver-details message below can already carry the masked line.
            if ($booking->driver) {
                $this->proxy->openSession($booking, $booking->driver);
            }

            $this->notifier->sendDriverDetails($booking->load(['customer', 'driver.driverProfile.defaultVehicle', 'vehicle', 'vehicleType']));

            // Buzz the driver's phone with the new job (even if the app is closed).
            // Title carries the date & time; body carries the route + passenger so
            // they know which job it is at a glance (matches the driver-link message).
            if ($booking->driver) {
                $fromPlace = \Illuminate\Support\Str::before((string) $booking->displayPickupAddress(), ',');
                $toPlace = $booking->airport?->code
                    ?: \Illuminate\Support\Str::before((string) $booking->displayDropoffAddress(), ',');
                $route = trim(trim((string) $fromPlace).' → '.trim((string) $toPlace), ' →');
                $name = $booking->meta['lead_name'] ?? $booking->displayName();
                $body = implode(' · ', array_filter([$route, $name]));
                $this->push->sendToUser(
                    $booking->driver,
                    'New job — '.$booking->pickup_at->format('D d M, H:i'),
                    $body,
                    ['url' => route('driver.job', $booking), 'tag' => 'job-'.$booking->id],
                );
            }
        }

        if ($to === BookingStatus::EnRoute) {
            $link = $this->ensureTrackingLink($booking);
            $this->notifier->sendTrackingLink($booking, route('track', $link->token));

            // Tell the office the driver has set off — a positive ping (info, not
            // an alarm). Shows in the alerts feed and pushes to admins who want it.
            // Live jobs only — a past job marked up later doesn't buzz the office.
            if ($liveJob) {
                $driver = $booking->driverPublicName() ?: 'The driver';
                $where = \Illuminate\Support\Str::before((string) $booking->pickup_address, ',');
                $body = $driver.' has set off for the '.$booking->pickup_at->format('H:i').($where ? ' '.$where : '').' job';
                \App\Models\WatchdogEvent::log('driver_set_off', $body, 'info', $booking);
                $this->adminAlerts->notify('driver_set_off', '🚗 '.$driver.' has set off', $body, 'info', $booking);
            }
        }

        // "Your driver has arrived" — sent when the driver marks Arrived.
        if ($to === BookingStatus::Arrived) {
            $this->notifier->sendArrived($booking);

            if ($liveJob) {
                $driver = $booking->driverPublicName() ?: 'The driver';
                $body = $driver.' has arrived at the pickup for the '.$booking->pickup_at->format('H:i').' '.($booking->displayCustomerName() ?: '').' job';
                \App\Models\WatchdogEvent::log('driver_arrived', $body, 'info', $booking);
                $this->adminAlerts->notify('driver_arrived', '📍 '.$driver.' arrived at pickup', $body, 'info', $booking);
            }
        }

        // "Passenger on board" — journey underway, reassures the booker.
        if ($to === BookingStatus::Collected) {
            // Freeze the waiting time (billable minutes past the grace period)
            // now the passenger is in the car and the wait has ended.
            $booking->recordWaitingTime();

            $this->notifier->sendPassengerOnBoard($booking);

            if ($liveJob) {
                $driver = $booking->driverPublicName() ?: 'The driver';
                $body = $driver.' has the passenger on board'.($booking->displayCustomerName() ? ' — '.$booking->displayCustomerName() : '').', en route to drop-off';
                \App\Models\WatchdogEvent::log('driver_on_board', $body, 'info', $booking);
                $this->adminAlerts->notify('driver_on_board', '🧍 '.$driver.' — passenger on board', $body, 'info', $booking);
            }

            // Shared/multi-pickup job: the FIRST passenger is aboard but there are
            // more pickups to collect — move the masked line on to the next party
            // (their number goes live, the collected passenger's drops) instead of
            // winding it down. The switchboard follows the current party on its
            // own; this re-points a Twilio Proxy session.
            if ($booking->hasMultiplePickupParties() && ! $booking->pickupsAllCollected()) {
                $this->proxy->syncCustomerParticipant($booking);
            } else {
                // POB is effectively the end of phone contact — the passenger is in
                // the car. Keep the masked line alive for a short grace window (30
                // min) to cover a bag-left-behind / follow-up call, then let it
                // close. This frees the pooled number for the next job far sooner
                // than holding it to drop-off + grace, and once closed a later call
                // can't reach a driver/customer the number was reassigned to (Twilio
                // rejects out-of-session callers). The terminal close below stays as
                // a backstop for any job that completes without passing through POB.
                $this->proxy->closeAfterMinutes($booking, \App\Services\Telephony\TwilioProxyService::POB_GRACE_MINUTES);
            }
        }

        // Review request 30 minutes after completion (delivered by the scheduler).
        if ($to === BookingStatus::Complete) {
            $this->notifier->scheduleReviewRequest($booking);
            // Tip link, created ready-to-send the moment the job completes (sent by
            // hand from the booking page, like every other customer message).
            $this->notifier->scheduleTipRequest($booking);

            if ($liveJob) {
                $driver = $booking->driverPublicName() ?: 'The driver';
                $body = $driver.' has completed the '.$booking->pickup_at->format('H:i').' '.($booking->displayCustomerName() ?: '').' job';
                \App\Models\WatchdogEvent::log('driver_complete', $body, 'info', $booking);
                $this->adminAlerts->notify('driver_complete', '🏁 '.$driver.' completed the job', $body, 'info', $booking);
            }
        }

        // A cancellation frees capacity — notify the waiting list.
        if ($to === BookingStatus::Cancelled) {
            $this->waitingList->notifyForCancellation($booking);
        }

        // Cancelled / no-show: there was no journey, so drop any queued reminder
        // or review request — they must never sit in the office worklists.
        if (in_array($to, [BookingStatus::Cancelled, BookingStatus::NoShow], true)) {
            $booking->messages()
                ->where('status', 'queued')
                ->whereIn('type', ['reminder_24h', 'reminder_2h', 'review_request', 'tip_request'])
                ->delete();
        }

        // Job closed (complete / cancelled / no-show): wind the public tracking
        // link down shortly after, so the customer sees the final status for a
        // little while and then the link expires. GPS pings already stop on
        // their own — the server rejects pings without an active job.
        if ($to->isTerminal()) {
            $link = $booking->trackingLink()->first();
            $cutoff = now()->addHours(2);
            if ($link && ($link->expires_at === null || $link->expires_at->gt($cutoff))) {
                $link->forceFill(['expires_at' => $cutoff])->save();
            }

            // The masked line dies with the job.
            $this->proxy->closeSession($booking, 'job '.$to->value);
        }
    }

    private function ensureTrackingLink(Booking $booking): TrackingLink
    {
        return $booking->trackingLink()->firstOrCreate([], [
            'token' => Str::random(40),
            'expires_at' => $booking->pickup_at->copy()->addHours(6),
        ]);
    }
}
