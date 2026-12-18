<?php

namespace App\Services\Messaging;

use App\Models\Booking;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Composes and dispatches the customer-facing WhatsApp messages tied to a
 * booking's lifecycle: confirmation on booking, reminders 24h and 2h before
 * pickup, and the live tracking link when the driver goes En Route.
 *
 * Reminder + driver-detail wording mirrors the exact WhatsApp text the office
 * sends by hand (WhatsApp *bold*, a "• Driver details" block, and the
 * "*Central Executive Transfers*" sign-off).
 */
class BookingNotifier
{
    /** The sign-off appended to reminder / driver-detail messages. */
    private const FOOTER = '*Central Executive Transfers*';

    public function __construct(private readonly WhatsAppService $whatsApp) {}

    /** Sent immediately when a booking is created. */
    public function sendConfirmation(Booking $booking): ?Message
    {
        $to = $booking->customerContactNumber();
        if (blank($to)) {
            return null;
        }

        $body = "Hi {$this->firstName($booking)}, your Central Executive Transfers booking is confirmed."
            ."\nRef: {$booking->reference}"
            ."\nPickup: {$booking->pickup_at->format('D d M, H:i')}"
            ."\nFrom: ".Str::limit($booking->pickup_address, 80)
            ."\nTo: ".Str::limit($booking->destination_address, 80)
            ."\nVehicle: {$booking->vehicleType?->name}."
            ."\nWe'll be in touch. Reply to this message if anything changes.";

        return $this->whatsApp->send($to, $body, [
            'type' => 'confirmation',
            'booking' => $booking,
        ]);
    }

    /**
     * Queues the ~24h and 2h reminders. The 24h reminder targets 24h before
     * pickup but is shifted into the 08:00–22:00 sending window so it never
     * lands overnight (matching how the office sends them by hand) — a night
     * pickup (e.g. 05:00) is reminded at 08:00 the day before, not at 05:00.
     * The 2h nudge is only queued if it too falls inside the window.
     */
    public function scheduleReminders(Booking $booking): void
    {
        $to = $booking->customerContactNumber();
        if (blank($to)) {
            return;
        }

        // Allow a just-passed pickup (last 12h) as well as future ones, so a
        // late / last-minute booking still gets a due-now reminder rather than
        // none at all. Only a genuinely old pickup is skipped.
        if (! $booking->pickup_at || $booking->pickup_at->lt(now()->subHours(12))) {
            return;
        }

        // A single ~24h reminder — clamped into the daytime window. If the ideal
        // time has already passed (e.g. a job booked/imported inside 24h), make it
        // due now so it lands on the "to send" list immediately. That's the only
        // reminder — one clean nudge, no second 2h message.
        $at24h = $this->reminderTimeFor($booking);
        $this->queueReminder($booking, 'reminder_24h', $at24h->isPast() ? now() : $at24h);
    }

    /**
     * When the day-before reminder should go for this booking's CURRENT pickup:
     * pickup − 24h, clamped into the daytime send window and never later than the
     * evening cutoff (an 11pm pickup's reminder at 11pm reads as unprofessional).
     */
    private function reminderTimeFor(Booking $booking): Carbon
    {
        return $this->capToReminderCutoff($this->clampToSendWindow($booking->pickup_at->copy()->subDay()));
    }

    /**
     * Keep a still-queued reminder in step with the booking's CURRENT pickup. The
     * send time is stamped when the reminder is queued, so moving a booking (e.g.
     * Tue → Wed) left it on the old day (Jackie Donoghue, Nov 2026: pickup Wed
     * 18:00, reminder still Mon 18:00). Re-run whenever the pickup changes and on
     * every prepare pass. Sent/cancelled reminders are never touched.
     */
    public function retimeQueuedReminders(Booking $booking): void
    {
        if (! $booking->pickup_at) {
            return;
        }
        $target = $this->reminderTimeFor($booking);
        if ($target->isPast()) {
            $target = now();
        }

        $booking->messages()
            ->where('status', 'queued')
            ->where('type', 'reminder_24h')
            ->get()
            ->each(function ($m) use ($target) {
                if (! $m->scheduled_for || abs($m->scheduled_for->diffInMinutes($target)) >= 1) {
                    $m->forceFill(['scheduled_for' => $target])->save();
                }
            });
    }

    /**
     * Make sure a future booking has its reminder(s) prepared, without ever
     * duplicating them. Used to backfill imported bookings (which don't go
     * through the booking form) so every job shows a reminder ready to send.
     */
    /**
     * Make sure a recently-completed job has its review request queued, without
     * ever duplicating one. Backfills jobs that reached Complete outside the
     * live status flow (e.g. ETO imports marked done, or a completion recorded
     * before review requests existed) so every finished trip shows a review to
     * send. Only recent completions are targeted — we don't ask for a review on
     * a job from weeks ago. scheduleReviewRequest() enforces the both-legs rule.
     */
    public function ensureReviewRequest(Booking $booking): void
    {
        if (blank($booking->customerContactNumber()) || $booking->status->value !== 'complete') {
            return;
        }
        if ($booking->messages()->where('type', 'review_request')->exists()) {
            return;
        }

        $this->scheduleReviewRequest($booking);
    }

    /**
     * Pull any ALREADY-queued reminder for this booking back to the evening cutoff
     * (default 19:00) if it's scheduled later. Reminders keep the send time stamped
     * when they were created, so a rule change (or a reminder queued before it) is
     * only applied by re-timing existing ones here — run every prepare pass. Only
     * ever moves a reminder EARLIER, and only while it's still queued.
     */
    public function retimeQueuedRemindersToCutoff(Booking $booking): void
    {
        $messages = $booking->messages()
            ->where('status', 'queued')
            ->whereIn('type', ['reminder_24h', 'reminder_2h'])
            ->whereNotNull('scheduled_for')
            ->get();

        foreach ($messages as $m) {
            $capped = $this->capToReminderCutoff($m->scheduled_for->copy());
            if ($capped->lt($m->scheduled_for)) {
                $m->forceFill(['scheduled_for' => $capped])->save();
            }
        }
    }

    public function ensureReminders(Booking $booking): void
    {
        if (blank($booking->customerContactNumber())
            || ! $booking->pickup_at
            || $booking->pickup_at->lt(now()->subHours(12))) {
            return;
        }
        if ($booking->messages()->whereIn('type', ['reminder_24h', 'reminder_2h'])->exists()) {
            return;
        }

        $this->scheduleReminders($booking);
    }

    private function queueReminder(Booking $booking, string $type, Carbon $when): void
    {
        $this->whatsApp->send((string) $booking->customerContactNumber(), $this->reminderBody($booking), [
            'type' => $type,
            'booking' => $booking,
            'scheduled_for' => $when,
        ]);
    }

    /**
     * The exact office "Booking Reminder" wording, with the driver-detail block
     * appended once a driver is allocated. Rendered at SEND time (by the delivery
     * command) so the driver/car shown is always the current one.
     */
    public function reminderBody(Booking $booking): string
    {
        $lines = [
            '*Booking Reminder*',
            '',
            'Hi '.$this->firstName($booking).',',
            '',
            'This is a reminder that your pick-up is scheduled for '
                .$this->whenPhrase($booking->pickup_at).' at *'.$this->timeLabel($booking->pickup_at).'*',
        ];

        // Airport pick-ups: ask the customer to keep us posted — most importantly
        // to text "LANDED" so we can send the driver in to meet them.
        if ($air = $this->airportArrivalBlock($booking)) {
            $lines[] = '';
            $lines[] = $air;
        }

        if ($block = $this->driverBlock($booking)) {
            $lines[] = '';
            $lines[] = $block;
        }

        // Cash jobs: tell the customer exactly how much to hand the driver — the
        // BALANCE owed (cashToCollectDisplay nets off any deposit and applies the
        // return-leg/pairing rules), and nothing is shown when there's no cash to
        // collect (card/account/prepaid jobs).
        if ($cash = $booking->cashToCollectDisplay()) {
            $lines[] = '';
            $lines[] = '💷 *Payment:* please have *'.$cash.'* ready to pay the driver in cash.';
        }

        // Complimentary upgrade: the customer booked a class other than a V Class
        // but we've put them in one — tell them it's a free upgrade.
        if ($booking->isComplimentaryVClassUpgrade()) {
            $lines[] = '';
            $lines[] = '✨ *Complimentary upgrade:* we\'ve provided a Mercedes V Class for your journey at no extra charge — enjoy the ride.';
        }

        $lines[] = '';
        $lines[] = self::FOOTER;

        return implode("\n", $lines);
    }

    /**
     * Pickup time for messages — always 24-hour (e.g. 05:00, 14:30). A MORNING
     * time (before noon) gets " AM" appended so an early start reads clearly as
     * the morning, not the afternoon — still 24-hour, just tagged: "05:00 AM".
     * Midday/afternoon/evening stay plain 24-hour.
     */
    private function timeLabel(Carbon $pickup): string
    {
        $time = $pickup->format('H:i');

        return $pickup->hour < 12 ? $time.' AM' : $time;
    }

    /** "today" / "tomorrow" relative to now, else an ordinal date like "5th July". */
    private function whenPhrase(Carbon $pickup): string
    {
        $date = $pickup->copy()->startOfDay();
        $today = now()->startOfDay();

        return match (true) {
            $date->equalTo($today) => 'today',
            $date->equalTo($today->copy()->addDay()) => 'tomorrow',
            default => $pickup->format('jS F'),
        };
    }

    /**
     * Airport ARRIVAL instructions for the reminder — asks the customer to keep
     * us updated, most importantly to text "LANDED" so we can send the driver in.
     * Null for non-airport pick-ups.
     */
    private function airportArrivalBlock(Booking $booking): ?string
    {
        if (! $booking->isAirportPickup()) {
            return null;
        }

        // A foreign-number customer on a return (inbound) leg can't be reached by
        // the driver — the masked line won't bridge a non-UK number and they won't
        // find each other on WhatsApp — so route them through the OFFICE instead.
        // (17 Dec 2026, team review: a US visitor on a FIRST leg / one-way arrival was
        // told to "message your driver directly", but the driver can't text them back.)
        // The PASSENGER's number counts, not only the booker's (Bob US, booked by Steve UK).
        if ($booking->customerHasForeignNumber() || \App\Support\Phone::isForeign($booking->driverMessageNumber())) {
            return '✈️ Please drop us a message here once you\'ve landed, and keep us updated on your baggage, so we can arrange for your driver to meet you.';
        }

        // On every other airport pickup the customer messages their DRIVER directly
        // once they've landed (the driver's details are in the same message).
        return '✈️ Please message your driver directly once you\'ve landed so they can arrange to meet you.';
    }

    /**
     * The "• Driver details" block, or null if no driver is known. Prefers the
     * details the operator entered for this job (meta['driver_details'] — covers
     * third-party drivers not in the system), then the assigned driver + vehicle.
     */
    private function driverBlock(Booking $booking): ?string
    {
        // Multi-car job (e.g. a 3-car wedding): list EVERY car so the group knows
        // all the drivers coming, not just the lead.
        if ($booking->hasExtraDrivers()) {
            return $this->multiCarBlock($booking);
        }

        $lead = $this->leadCarDetails($booking);
        if ($lead === null) {
            return null;
        }

        return $this->formatDriverBlock($lead['name'], $lead['phone'], $lead['reg'], $lead['car']);
    }

    /**
     * The lead car's details [name, phone, reg, car] — the operator-entered
     * details for this job if present, else the assigned driver + vehicle. The
     * phone is the masked line when a Proxy session is open, else the real number.
     *
     * @return array{name: ?string, phone: ?string, reg: ?string, car: ?string}|null
     */
    private function leadCarDetails(Booking $booking): ?array
    {
        $masked = $booking->customerMaskedNumber();

        $manual = $booking->meta['driver_details'] ?? null;
        if (is_array($manual) && filled($manual['name'] ?? null)) {
            return [
                'name' => $manual['name'],
                'phone' => $masked ?: ($manual['phone'] ?? null),
                'reg' => $manual['reg'] ?? null,
                'car' => $manual['car'] ?? null,
            ];
        }

        $driver = $booking->driver;
        if (! $driver) {
            return null;
        }

        $vehicle = $booking->vehicle ?? $driver->driverProfile?->defaultVehicle;
        $car = trim(implode(' ', array_filter([$vehicle?->colour, $vehicle?->make, $vehicle?->model])));

        return [
            'name' => $this->driverDisplayName($driver),
            'phone' => $masked ?: $driver->phone,
            'reg' => $vehicle?->registration,
            'car' => $car,
        ];
    }

    /**
     * A multi-car job's driver block: a header with the car count, then one block
     * per car (Car 1 = lead, Car 2/3… = the extra cars). Extra cars aren't masked
     * (they reach the customer via the office), so their own number is shown.
     */
    private function multiCarBlock(Booking $booking): ?string
    {
        $cars = [];
        if ($lead = $this->leadCarDetails($booking)) {
            $cars[] = $lead;
        }
        foreach ($booking->extraDrivers() as $d) {
            $cars[] = [
                'name' => $d['name'] ?? 'Driver',
                // Only the LEAD driver's number goes to the customer — the group
                // coordinates through them, so extra cars carry no contact line.
                'phone' => null,
                'reg' => $d['reg'] ?? null,
                'car' => $d['car'] ?? null,
            ];
        }
        if ($cars === []) {
            return null;
        }

        $blocks = ['*Your drivers — '.count($cars).' cars*'];
        foreach ($cars as $i => $c) {
            $blocks[] = $this->formatDriverBlock($c['name'], $c['phone'], $c['reg'], $c['car'], 'Car '.($i + 1));
        }

        return implode("\n\n", $blocks);
    }

    /** Format the WhatsApp "• Driver details" block from raw values. */
    private function formatDriverBlock(?string $name, ?string $phone, ?string $reg, ?string $car, string $heading = 'Driver details'): string
    {
        $lines = ['*'.$heading.'*'];
        // Customers only ever see the driver's FIRST NAME — the directory name can
        // carry extra info (vehicle class, surname: "Hamza V Class Khan") for the
        // office, but none of that goes out to the customer. First word only.
        $lines[] = '• Driver Name: '.$this->firstWord($name);
        if (filled($phone)) {
            $lines[] = '• Driver Contact Number: '.$phone;
        }
        if (filled($reg)) {
            $lines[] = '• Vehicle Reg: '.Str::upper($reg);
        }
        if (filled($car)) {
            $lines[] = '• Vehicle Make & Model: '.Str::upper($car);
        }

        return implode("\n", $lines);
    }

    /** The first word of a name, trimmed — e.g. "Hamza V Class" → "Hamza". */
    private function firstWord(?string $name): string
    {
        $name = trim((string) $name);

        return $name === '' ? '' : \App\Support\PersonName::short($name);
    }

    /**
     * The name shown to customers: the operator-set callsign if present, else the
     * login local-part (abdi@… → "Abdi"), else the driver's first name.
     */
    private function driverDisplayName(User $driver): string
    {
        if (filled($driver->driverProfile?->callsign)) {
            return $driver->driverProfile->callsign;
        }

        $local = Str::before((string) $driver->email, '@');

        if ($local !== '' && ctype_alpha($local)) {
            return Str::ucfirst(Str::lower($local));
        }

        return Str::before($driver->name, ' ');
    }

    /** The daytime sending window [start, end] on the given day. */
    private function sendWindow(\Illuminate\Support\Carbon $day): array
    {
        [$sh, $sm] = array_pad(explode(':', (string) config('cet.send_window.start', '08:00')), 2, 0);
        [$eh, $em] = array_pad(explode(':', (string) config('cet.send_window.end', '23:00')), 2, 0);

        return [
            $day->copy()->setTime((int) $sh, (int) $sm),
            $day->copy()->setTime((int) $eh, (int) $em),
        ];
    }

    /**
     * Pull a reminder's send time back to the evening cutoff (default 19:00) if
     * it's later, so a late/evening pickup isn't reminded at an antisocial hour.
     * Only ever moves the time EARLIER — the send-window start still applies.
     */
    private function capToReminderCutoff(\Illuminate\Support\Carbon $when): \Illuminate\Support\Carbon
    {
        [$h, $m] = array_pad(explode(':', (string) config('cet.reminder_cutoff', '19:00')), 2, 0);
        $cutoff = $when->copy()->setTime((int) $h, (int) $m);

        return $when->gt($cutoff) ? $cutoff : $when;
    }

    private function withinSendWindow(\Illuminate\Support\Carbon $when): bool
    {
        [$start, $end] = $this->sendWindow($when);

        return $when->betweenIncluded($start, $end);
    }

    /**
     * Move a send time into the daytime window: before the start → the start of
     * that same day; after the end → the end of that same day.
     */
    private function clampToSendWindow(\Illuminate\Support\Carbon $when): \Illuminate\Support\Carbon
    {
        [$start, $end] = $this->sendWindow($when);

        if ($when->lt($start)) {
            return $start;
        }
        if ($when->gt($end)) {
            return $end;
        }

        return $when;
    }

    /**
     * Queues the review request for ~30 minutes after job completion, clamped
     * into the 08:00–22:00 window so it never lands overnight (a job completed
     * late at night becomes a review to send at 08:00). Left QUEUED for the
     * office to send by hand on WhatsApp — never auto-sent to the customer — so
     * it appears as a task on the dashboard and the booking, exactly like a
     * pickup reminder. No duplicates.
     */
    public function scheduleReviewRequest(Booking $booking, bool $force = false): ?Message
    {
        // The office can turn review requests OFF for a booking (bad experience / a
        // customer we'd rather not ask) — never queue one, even on a manual request.
        if ($booking->reviewSuppressed()) {
            return null;
        }

        $to = $booking->customerContactNumber();
        if (blank($to)) {
            return null;
        }

        // Return journeys get ONE review for the whole trip, only after BOTH
        // legs are completed — never a review mid-trip when just the outbound
        // is done. One-way jobs are unaffected.
        $sibling = $this->pairedLeg($booking);
        if ($sibling) {
            if ($sibling->status->value !== 'complete') {
                return null; // other leg still to run — ask after the full trip
            }
            if ($sibling->messages()->where('type', 'review_request')->exists()) {
                return null; // the pair already has its review request
            }
        }

        if ($booking->messages()->where('type', 'review_request')->exists()) {
            return null;
        }

        // One review ask per CUSTOMER, ever — if we've already asked them on any
        // earlier booking, don't ask again. No point requesting a review twice
        // from someone who's booked before. A manual "Request a review" ($force)
        // overrides this, so the office can always ask when it wants to.
        if (! $force && $this->customerAlreadyAskedForReview($booking)) {
            return null;
        }

        $delay = (int) config('cet.review_delay_minutes', 30);
        $when = $this->clampToSendWindow(now()->addMinutes($delay));

        return $this->whatsApp->send($to, $this->reviewBody($booking), [
            'type' => 'review_request',
            'booking' => $booking,
            'scheduled_for' => $when->isPast() ? now() : $when,
        ]);
    }

    /**
     * True when this person has already been sent (or queued) a review request on
     * any OTHER booking — so a repeat customer is never asked twice.
     *
     * Matches on the PHONE NUMBER the review goes to first: repeat customers can
     * land as separate customer records (a calendar import creates a new Customer
     * when the number isn't an exact match), so a customer_id-only check misses
     * them. Falls back to the stored customer_id for numbers we can't parse.
     */
    /**
     * True when this customer has EVER been asked for a review — on this booking
     * or any earlier one. Used to stop asking a repeat customer again (e.g. the
     * tip page won't re-prompt someone already asked). Once only.
     */
    public function customerHasBeenAskedForReview(Booking $booking): bool
    {
        if ($booking->messages()->where('type', 'review_request')->exists()) {
            return true;
        }

        return $this->customerAlreadyAskedForReview($booking);
    }

    /**
     * Should we invite a review for this booking RIGHT NOW (e.g. on the tip page)?
     * No if the customer has already been asked (once per customer), and no
     * mid-trip: a return pair gets ONE review only after BOTH legs are complete,
     * so tipping after the outbound never triggers an early ask.
     */
    public function canInviteReview(Booking $booking): bool
    {
        if ($this->customerHasBeenAskedForReview($booking)) {
            return false;
        }

        $sibling = $this->pairedLeg($booking);

        return ! ($sibling && $sibling->status->value !== 'complete');
    }

    private function customerAlreadyAskedForReview(Booking $booking): bool
    {
        $phone = \App\Support\Phone::wa($booking->customerContactNumber());
        if (filled($phone)) {
            // Last 9 digits identify the line regardless of +44 / 0 formatting;
            // then confirm an exact normalised match on the small result set.
            $tail = substr($phone, -9);
            $addresses = Message::where('type', 'review_request')
                ->where('booking_id', '!=', $booking->id)
                ->where('to_address', 'like', '%'.$tail.'%')
                ->pluck('to_address');

            foreach ($addresses as $addr) {
                if (\App\Support\Phone::wa($addr) === $phone) {
                    return true;
                }
            }
        }

        // Also match on the stored customer record (covers unparseable numbers).
        $customerId = $booking->customer_id;
        if (! $customerId) {
            return false;
        }

        $customerBookingIds = Booking::where('customer_id', $customerId)
            ->where('id', '!=', $booking->id)
            ->pluck('id');

        if ($customerBookingIds->isEmpty()) {
            return false;
        }

        return Message::where('type', 'review_request')
            ->whereIn('booking_id', $customerBookingIds)
            ->exists();
    }

    /**
     * Create the customer's TIP-LINK message the moment the job completes, ready
     * for the office to send by hand (WhatsApp / email) — like a reminder, it is
     * NEVER auto-delivered. One per booking; only when card tips are actually set
     * up and there's a contact number. Returns null when skipped.
     */
    public function scheduleTipRequest(Booking $booking): ?Message
    {
        if (! app(\App\Services\Payments\SquareTipService::class)->enabled()) {
            return null; // card tips aren't live — nothing to link to
        }

        $to = $booking->customerContactNumber();
        if (blank($to)) {
            return null;
        }

        if ($booking->messages()->where('type', 'tip_request')->exists()) {
            return null; // already created for this booking
        }

        return $this->whatsApp->send($to, $this->tipRequestBody($booking), [
            'type' => 'tip_request',
            'booking' => $booking,
            'scheduled_for' => now(), // ready to send straight away
        ]);
    }

    /** The customer-facing "leave your driver a tip" message, carrying the tip link. */
    public function tipRequestBody(Booking $booking): string
    {
        return implode("\n", [
            'Hi '.$this->firstName($booking).',',
            '',
            'Thank you for travelling with '.self::FOOTER.'!',
            'If you\'d like to leave a tip, you can do so securely here — 100% goes to your driver:',
            $booking->tipUrl(),
            '',
            self::FOOTER,
        ]);
    }

    /**
     * True when this booking has a paired return leg that hasn't completed yet —
     * i.e. a review queued against it now is premature (the whole trip isn't
     * done). Used to prune leftover outbound-leg reviews.
     */
    public function hasPendingReturnLeg(Booking $booking): bool
    {
        $sibling = $this->pairedLeg($booking);

        return $sibling !== null && $sibling->status->value !== 'complete';
    }

    /**
     * The other leg of a return pair (linked either direction), or null for a
     * one-way job. Falls back to the ETO reference pattern for legs booked
     * together but imported as separate, unlinked records.
     */
    private function pairedLeg(Booking $booking): ?Booking
    {
        if ($booking->linked_booking_id) {
            return Booking::find($booking->linked_booking_id);
        }

        if ($linked = Booking::where('linked_booking_id', $booking->id)->first()) {
            return $linked;
        }

        return $this->etoSiblingLeg($booking);
    }

    /**
     * The sibling leg of a return booked together on ETO. Both legs carry the
     * SAME reference base and differ only by the trailing leg letter — "a" for
     * the outbound, "b" for the return (e.g. IARIY1a ↔ IARIY1b). Null when the
     * reference doesn't fit that shape or the sibling isn't in the system.
     */
    private function etoSiblingLeg(Booking $booking): ?Booking
    {
        $ref = trim((string) $booking->external_reference);
        if ($ref === '' || ! preg_match('/^(.+)([ab])$/i', $ref, $m)) {
            return null;
        }

        $siblingRef = $m[1].(strtolower($m[2]) === 'a' ? 'b' : 'a');

        return Booking::where('id', '!=', $booking->id)
            ->whereRaw('LOWER(external_reference) = ?', [strtolower($siblingRef)])
            ->first();
    }

    /**
     * The exact office "leave us a review" wording, greeting the LEAD PASSENGER.
     * Rendered fresh at send time so the name/link are always current.
     */
    public function reviewBody(Booking $booking): string
    {
        // Review only — a single, clean call to action. No tip link here: two
        // asks in one message hurt review conversion, and reviews matter more.
        // The tip link lives elsewhere (the booking page / tracking page).
        return implode("\n", [
            'Hi '.$this->firstName($booking).',',
            '',
            'We hope you had a smooth journey with '.self::FOOTER.'!',
            "We'd love to hear your feedback.",
            'If you could take a moment to leave us a quick review, it really helps us improve our service and means a lot to us 🙏',
            '👉 Google: '.config('cet.review_url'),
            'Thank you for choosing us, and we look forward to assisting you again soon.',
            '',
            self::FOOTER,
            config('cet.website'),
        ]);
    }

    /**
     * "Here's your driver" — sent when a driver is allocated, giving the customer
     * the driver's name and the car (make, colour, registration) so they know
     * exactly who and what to look for. Skipped if no driver/number is set.
     */
    /**
     * The full customer-facing "driver details" message: a greeting, the intro
     * line, the *Driver details* block, then the sign-off. Rendered live (from the
     * current driver/vehicle) so the booking page and re-sends always show the
     * up-to-date wording. Null when there's no driver to describe yet.
     */
    public function driverDetailsBody(Booking $booking): ?string
    {
        $block = $this->driverBlock($booking);
        if (! $block) {
            return null;
        }

        // The person being met has a non-UK number (17 Dec 2026: Bob Feeser, US): say
        // plainly this is the OFFICE (so the chat isn't mistaken for the driver) and
        // give one number to RING — texts from the UK line can't reach them.
        $abroad = \App\Support\Phone::isForeign($booking->driverMessageNumber());
        $body = 'Hi '.$this->firstName($booking).','."\n\n"
            .($abroad ? 'This is the Central Executive Transfers office. ' : '')
            .'Please find your driver\'s details below:'."\n\n"
            .$block;

        $callLine = false;
        if ($abroad && ($line = $booking->customerMaskedNumber())) {
            $callLine = true;
            $body .= "\n\n".'📞 To reach your driver, please *call* '.$line.'. Texts can\'t reach your number, so please call rather than text. If there\'s no answer, wait where you are and try again in a couple of minutes, or reply here and we\'ll help.';
        }

        // Free upgrade: booked a class other than a V Class but we've provided one.
        if ($booking->isComplimentaryVClassUpgrade()) {
            $body .= "\n\n".'✨ *Complimentary upgrade:* we\'ve provided a Mercedes V Class for your journey at no extra charge — enjoy the ride.';
        }

        // Foreign-number customer on a return (inbound) leg: the driver can't
        // reach them directly, so tell them to liaise with the office once landed.
        // No call line to give (masking off): the office relays, as before.
        if (! $callLine && $booking->isAirportPickup() && ($abroad || $booking->customerHasForeignNumber())) {
            $body .= "\n\n".'✈️ Please drop us a message here once you\'ve landed, and keep us updated on your baggage, so we can arrange for your driver to meet you.';
        }

        return $body."\n\n".self::FOOTER;
    }

    public function sendDriverDetails(Booking $booking): ?Message
    {
        $to = $booking->driverMessageNumber(); // the passenger being met, else the booker
        $body = $this->driverDetailsBody($booking);
        if (blank($to) || ! $body) {
            return null;
        }

        return $this->whatsApp->send($to, $body, [
            'type' => 'driver_details',
            'booking' => $booking,
        ]);
    }

    /**
     * Sent when the driver marks Passenger On Board — reassures the booker
     * (often not the passenger, e.g. a company booking a client's transfer)
     * that the journey is underway.
     */
    public function sendPassengerOnBoard(Booking $booking): ?Message
    {
        $to = $booking->customerContactNumber();
        if (blank($to)) {
            return null;
        }

        $body = 'Passenger on board — your Central Executive Transfers journey is underway. '
            ."Ref: {$booking->reference}";

        return $this->whatsApp->send($to, $body, [
            'type' => 'custom',
            'booking' => $booking,
        ]);
    }

    /** Sent when the driver marks Arrived at the pickup. */
    public function sendArrived(Booking $booking): ?Message
    {
        $to = $booking->driverMessageNumber(); // the passenger at the pickup, else the booker
        if (blank($to)) {
            return null;
        }

        $driver = $booking->driver?->name ? " ({$booking->driver->name})" : '';
        $body = "Your Central Executive Transfers driver{$driver} has arrived at the pickup point. "
            ."Ref: {$booking->reference}";

        return $this->whatsApp->send($to, $body, ['type' => 'custom', 'booking' => $booking]);
    }

    /** Sent when the driver goes En Route, including the live tracking link. */
    public function sendTrackingLink(Booking $booking, string $url): ?Message
    {
        $to = $booking->driverMessageNumber(); // the passenger watching for the car, else the booker
        if (blank($to)) {
            return null;
        }

        $body = "Your CET driver is on the way. Track your car live: {$url}"
            ."\nRef: {$booking->reference}";

        return $this->whatsApp->send($to, $body, [
            'type' => 'tracking_link',
            'booking' => $booking,
        ]);
    }

    /**
     * The greeting name — the LEAD PASSENGER (who's actually travelling), not the
     * booker. Uses meta['lead_name'], then the name on the calendar event title
     * (what the operator already sees), then the customer.
     */
    private function firstName(Booking $booking): string
    {
        // Trust the calendar title first — it's the operator's source of truth
        // and always leads with the passenger — then meta, then the customer.
        $lead = $this->nameFromCalendarTitle($booking)
            ?: ($booking->meta['lead_name'] ?? null)
            ?: $booking->customer?->name;

        return \App\Support\PersonName::short((string) $lead, 'there');
    }

    /**
     * The passenger name from the calendar event title, e.g. "*Jo Brown EMA
     * (COVER)*" → "Jo Brown". Strips the bold markers/emojis, the airport code
     * and the driver tag.
     */
    private function nameFromCalendarTitle(Booking $booking): ?string
    {
        $title = $booking->calendarEvent?->title;
        if (blank($title)) {
            return null;
        }

        // Strip the bold markers AND every emoji/symbol (♿, ✈️, 💰, 👀, 🚼 …) —
        // \p{So}/\p{Sk} + the variation selector/ZWJ cover them all, so a new
        // marker emoji can never leak into the greeting as the "name" again.
        $name = trim(preg_replace('/[*\p{So}\p{Sk}\x{FE0F}\x{200D}]/u', '', Str::before($title, ' (')));
        $name = trim((string) preg_replace(
            '/\s+(MAN|LHR|LGW|STN|EMA|LBA|HUY|LPL|BHX|LTN|BRS|EDI|GLA|NCL|LCY|DSA|Free Roam|Return).*$/iu',
            '',
            $name
        ));

        return $name !== '' ? $name : null;
    }
}
