<?php

namespace App\Services\Watchdog;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\DriverLocation;
use App\Models\JobNudge;
use App\Models\Setting;
use App\Models\WatchdogEvent;
use App\Services\Push\WebPushService;
use App\Support\Geo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * The status watchdog — runs every minute and keeps jobs moving without the
 * office having to chase drivers:
 *
 *   1. "Time to set off" when the pickup is a drive-time away (allocated OR
 *      accepted — anything before Set off), escalating 10 min before pickup.
 *   2. Geofence detections: looks-like-you've-arrived / POB / job-done nudges
 *      from the GPS stream, jitter-proofed (≥2 consecutive qualifying pings)
 *      and skipped entirely while GPS is stale (> 3 min old).
 *   3. A time-based "is the job complete?" fallback that works with dead GPS.
 *
 * Idempotent by design: every send is recorded in job_nudges and each nudge
 * type fires at most twice per job (the repeat ≥5 min after the first, only
 * if the state hasn't moved on). Every decision is logged to watchdog_events
 * for the dashboard alerts feed.
 *
 * Pickup/drop-off coordinates aren't stored on bookings (Places saves text),
 * so the watchdog geocodes them lazily into booking.meta['geo'] — CLI-side,
 * where the network is reliable. When geocoding is unavailable the geofence
 * rules skip and the time-based rules still run, so the watchdog degrades
 * gracefully to "reminders by clock" rather than breaking.
 */
class StatusWatchdog
{
    /** Geofence radius for arrived/complete detection (metres). */
    public const GEOFENCE_M = 150;

    /** GPS older than this is stale — geofence rules don't run. */
    public const STALE_MINUTES = 3;

    /** A nudge repeats at most once, this long after the first send. */
    public const REPEAT_AFTER_MINUTES = 5;

    public const MAX_SENDS = 2;

    /**
     * How long after a pickup a not-yet-started job is still "present". Past
     * this, an Allocated/Accepted/Pending job is treated as history — the office
     * runs off the calendar and marks these complete by hand, and they must not
     * keep firing "set off"/"unallocated" alerts. Jobs already in progress
     * (En Route / Arrived / POB) stay live regardless of how long ago pickup was.
     */
    public const PAST_GRACE_MINUTES = 30;

    /** A driver nudge is "unacted" this long after its second send. */
    public const UNACTED_AFTER_MINUTES = 5;

    /**
     * Contingency: once the safe set-off time has passed by this many minutes and
     * the assigned driver STILL hasn't set off, escalate to the office as "at
     * risk" — early enough (roughly a drive-time before pickup) to arrange cover.
     * This is the safety net for the biggest miss mode: the assigned driver
     * (sometimes a director) simply forgetting. Repeats until set off or covered.
     */
    public const AT_RISK_AFTER_DEADLINE_MINUTES = 5;

    public const AT_RISK_REPEAT_MINUTES = 10;

    /** The emergency office auto-call re-dials this often until acknowledged. */
    public const AT_RISK_CALL_EVERY_MINUTES = 2;

    /**
     * Driver-nudge types that ESCALATE to a critical office alarm if the driver
     * ignores them → the statuses they nag about + the action wording.
     *
     * ONLY the pre-pickup miss modes are here: not set off, and not tapped Arrived
     * while en route. These are the ways a customer is left waiting / a job is
     * missed, so the office must know. Once the passenger is ON BOARD (POB /
     * Collected) — and even while boarding at Arrived — the driver is on scene with
     * the customer; a blaring "hasn't tapped POB/Complete" office alarm is never
     * warranted. Those states keep only the gentle driver nudge (info/warning),
     * NOT an office escalation, so we don't disturb a job that's already going fine.
     */
    private const UNACTED_MAP = [
        'set_off' => [[BookingStatus::Allocated, BookingStatus::Accepted], 'set off'],
        'set_off_urgent' => [[BookingStatus::Allocated, BookingStatus::Accepted], 'set off'],
        'arrived_detect' => [[BookingStatus::EnRoute], 'tapped Arrived'],
    ];

    public function __construct(
        private readonly WebPushService $push,
        private readonly AdminAlerts $admins,
    ) {}

    /**
     * Evaluate every live job in the window. Returns the number of nudges sent
     * (for the command's output).
     */
    public function run(): int
    {
        $sent = 0;

        $jobs = Booking::query()
            ->whereNotIn('status', [
                BookingStatus::Complete->value, BookingStatus::Cancelled->value,
                BookingStatus::NoShow->value,
            ])
            // Today's jobs, plus late-running jobs from yesterday evening and
            // early jobs just past midnight (BST-safe: everything compares in
            // the app clock, never raw UTC).
            ->whereBetween('pickup_at', [now()->subDay(), now()->addDay()])
            ->with(['driver', 'customer'])
            ->orderBy('pickup_at')
            ->get();

        foreach ($jobs as $booking) {
            // Only chase PRESENT/FUTURE jobs. A past pickup that never got moving
            // is history — don't notify about it (even allocated ones).
            if ($this->isPastJob($booking)) {
                continue;
            }
            if ($booking->driver_id) {
                $sent += $this->evaluate($booking);
                $sent += $this->stuckJobPass($booking);
            }
            $sent += $this->adminPass($booking);
        }

        $sent += $this->remindersPass();
        $sent += $this->newBookingRepeatsPass();
        $sent += $this->awaitingPaymentPass();
        // Customer change/cancel requests: re-alert until an admin taps Handled.
        try {
            $sent += app(\App\Services\CustomerRequests::class)->remindOpen();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[watchdog] customer request reminders failed: '.$e->getMessage());
        }

        return $sent;
    }

    /**
     * Directors (24 Nov 2026): a new website booking pushes 3 times: straight away
     * (from the widget), then at +2 and +5 minutes, until either director opens it
     * (meta seen_at, set by the booking page or acknowledging the alert).
     */
    private function newBookingRepeatsPass(): int
    {
        $sent = 0;
        $new = Booking::query()->where('source', 'web')
            ->where('created_at', '>=', now()->subMinutes(15))
            ->where('status', '!=', BookingStatus::Cancelled->value)
            ->with('customer')->get()
            ->filter(fn (Booking $b) => empty($b->meta['seen_at']))
            // An unpaid card booking gets ONE urgent alert (when it's made), not three
            // (directors, 18 Dec 2026); the unpaid reminders below follow it up.
            ->reject(fn (Booking $b) => $b->payment_status !== 'paid' && $b->payment_method?->value === 'card'
                && empty($b->meta['quote_request']));

        foreach ($new as $b) {
            $age = (int) $b->created_at->diffInMinutes(now());
            $done = \App\Models\JobNudge::where('booking_id', $b->id)->where('nudge_type', 'new_booking_repeat')->count();
            if (! (($done === 0 && $age >= 2) || ($done === 1 && $age >= 5))) {
                continue;
            }
            $name = $b->displayName() ?: 'a customer';
            $paid = $b->payment_status === 'paid';
            $title = (! empty($b->meta['quote_request']) ? '💬 Quote request — price needed — '
                : ($paid ? '🔔 New PAID booking — ' : ($b->payment_method === 'cash' ? '🔔 New CASH booking — ' : '🔔 New booking, awaiting payment — '))).$name;
            $sent += (int) $this->admins->send($b, 'new_booking_repeat', 'web_booking', $title,
                $name.' · '.$b->pickup_at?->timezone(config('app.timezone'))->format('D d M H:i').'. Open it to stop these reminders.',
                severity: 'critical', maxSends: 2, repeatMinutes: 2); // never muted by "critical only"
        }

        return $sent;
    }

    /**
     * Unpaid website bookings (card / quote) are never lost: reminders 1h after they
     * come in, every morning at 9, 24h before pickup and 3h before (urgent) — until
     * paid or cancelled by a director. Nothing is ever cancelled automatically.
     */
    private function awaitingPaymentPass(): int
    {
        $sent = 0;
        $uk = now()->timezone(config('app.timezone'));
        $rows = Booking::awaitingWebPayment()->where('pickup_at', '>=', now())->with('customer')->get();

        foreach ($rows as $b) {
            $name = $b->displayName() ?: 'a customer';
            $when = $b->pickup_at->timezone(config('app.timezone'))->format('D d M H:i');
            $price = $b->fareGross() ? ' · £'.number_format((float) $b->fareGross(), 2) : '';
            $body = $name.' · '.$when.$price.'. Still not paid. Call or send the pay link.';
            $tries = [];
            if ($b->pickup_at->lte(now()->addHours(3))) {
                $tries[] = ['unpaid_3h', '🚨 UNPAID, pickup within 3h — '.$name, 'critical'];
            }
            if ($b->pickup_at->lte(now()->addHours(24))) {
                $tries[] = ['unpaid_24h', '💳 Unpaid booking within 24h — '.$name, 'warning'];
            }
            if ((int) $uk->format('G') === 9) {
                $tries[] = ['unpaid_am_'.$uk->format('Ymd'), '💳 Still awaiting payment — '.$name, 'warning'];
            }
            if ($b->created_at->lte(now()->subHour())) {
                $tries[] = ['unpaid_1h', '💳 Booking still awaiting payment — '.$name, 'warning'];
            }
            // Space them out: after any unpaid reminder, wait an hour before the next
            // non-urgent one, and nothing else once the urgent 3h one has gone (QA 25
            // Nov 2026: three alerts arrived within minutes for one booking).
            $previous = JobNudge::where('booking_id', $b->id)->where('recipient_type', 'admin')
                ->where('nudge_type', 'like', 'unpaid_%')->orderByDesc('sent_at')->get();
            $urgentSent = $previous->contains('nudge_type', 'unpaid_3h');
            $recent = $previous->first()?->sent_at?->gt(now()->subHour());
            foreach ($tries as [$type, $title, $sev]) {
                if ($urgentSent || ($recent && $type !== 'unpaid_3h')) {
                    continue;
                }
                if ($this->admins->send($b, $type, 'awaiting_payment', $title, $body, severity: $sev, maxSends: 1)) {
                    $sent++;
                    break; // one reminder per booking per run
                }
            }
        }

        return $sent;
    }

    /**
     * A job that's history — its pickup is well in the past and it never got
     * moving (still Pending/Allocated/Accepted). These are handled off the
     * calendar and must not fire nudges/escalations. A job already in progress
     * (En Route / Arrived / POB) is always "live", however long ago pickup was,
     * so its complete-detection still runs.
     */
    public function isPastJob(Booking $booking): bool
    {
        if (in_array($booking->status, [
            BookingStatus::EnRoute, BookingStatus::Arrived, BookingStatus::Collected,
        ], true)) {
            return false;
        }

        return $booking->pickup_at
            && $booking->pickup_at->lt(now()->subMinutes(self::PAST_GRACE_MINUTES));
    }

    /** Run all rules for one job. */
    public function evaluate(Booking $booking): int
    {
        $sent = 0;
        $status = $booking->status;
        $pings = $this->recentPings($booking);
        $stale = $this->gpsIsStale($pings);

        // ── 1+2: set off (anything before En Route) ─────────────────────────
        if (in_array($status, [BookingStatus::Allocated, BookingStatus::Accepted], true)) {
            $airportLanding = $this->isAirportPickup($booking) ? $this->flightLandingAt($booking) : null;

            // Keep the SMART lead-time estimate fresh for jobs where the operator
            // hasn't set an explicit one, so the driver view, the booking page and
            // the checkpoint all read the same "alarm time" (meta) cheaply.
            $this->refreshLeadTimeEstimate($booking);

            // ── 0: "Getting ready" checkpoint — a gentle nudge from the LEAD TIME
            //    (the driver's alarm time for this job) asking them to confirm
            //    they're on it, so a forgotten job surfaces without alerting before
            //    their alarm. Stops in the last 10 min, where the URGENT set-off
            //    nudge takes over.
            if ($booking->checkpointActive()
                && ! ($booking->driver?->busyForAlerts()) // not while they're on another job
                && ! $booking->gettingReadyConfirmed()
                && ($promptAt = $booking->gettingReadyPromptAt())
                && now()->gte($promptAt)
                && now()->lt($booking->pickup_at->copy()->subMinutes(10))) {
                $sent += $this->nudge($booking, 'get_ready',
                    '🟢 '.$booking->pickup_at->format('H:i').' pickup — tap “Getting ready”',
                    'Getting ready for the '.$booking->pickup_at->format('H:i').' pickup at '.$this->shortAddress($booking->pickup_address).'? Open the job and tap “Getting ready”.',
                    severity: 'info');
            }

            if (now()->gte($booking->pickup_at->copy()->subMinutes(10))) {
                $sent += $this->nudge($booking, 'set_off_urgent',
                    'URGENT: '.$booking->pickup_at->format('H:i').' pickup — set off now',
                    'URGENT: '.$booking->pickup_at->format('H:i').' pickup at '.$this->shortAddress($booking->pickup_address).' — set off now',
                    severity: 'critical');
            } elseif (now()->gte($this->setOffNudgeAt($booking))) {
                // For an airport pickup, spell out the landing time and the "be
                // there by" so the driver knows why it's time to go NOW.
                [$title, $body] = $airportLanding
                    ? ['🛬 Set off for '.$this->shortAddress($booking->pickup_address).' — lands '.$airportLanding->format('H:i'),
                        'Flight lands '.$airportLanding->format('H:i').' — set off now to reach '.$this->shortAddress($booking->pickup_address).' by '.$airportLanding->copy()->addMinutes(self::AIRPORT_ARRIVE_AFTER_LANDING)->format('H:i')]
                    : ['🚗 Time to set off — pickup at '.$booking->pickup_at->format('H:i'),
                        'Time to set off for '.$this->shortAddress($booking->pickup_address).' — pickup at '.$booking->pickup_at->format('H:i')];
                $sent += $this->nudge($booking, 'set_off', $title, $body, severity: 'warning');
            }
        }

        // ── Geofence detections — only with fresh GPS and known coords ──────
        if (! $stale) {
            $pickup = $this->coords($booking, 'pickup');
            $dropoff = $this->coords($booking, 'dropoff');

            if ($status === BookingStatus::EnRoute && $pickup
                && $this->dwellingWithin($pings, $pickup, self::GEOFENCE_M, minutes: 2)) {
                $sent += $this->nudge($booking, 'arrived_detect',
                    '📍 Looks like you’ve arrived',
                    'Looks like you’ve arrived — tap Arrived');
            }

            if ($status === BookingStatus::Arrived && $pickup
                && $this->movingAwayFrom($pings, $pickup, minMph: 15)) {
                $sent += $this->nudge($booking, 'pob_detect',
                    '🧍 Passenger on board?',
                    'Passenger on board? Tap POB');
            }

            if ($status === BookingStatus::Collected && $dropoff
                && $this->dwellingWithin($pings, $dropoff, self::GEOFENCE_M, minutes: 3, maxMph: 5)) {
                $sent += $this->nudge($booking, 'complete_detect',
                    '🏁 Job done?',
                    'Job done? Tap Complete');
            }
        }
        // NB: we deliberately do NOT alert when GPS goes stale mid-job. A web app
        // can't track once the driver backgrounds the app, so a "GPS lost" would
        // fire on almost every job — pure noise. The geofence nudges above simply
        // skip while GPS is stale; the clock-based fallbacks still cover the job.

        // ── 6: complete fallback — pure clock, works with dead GPS. Anchored to
        //    when the customer got in the car (POB) so we never nag while the
        //    driver's still waiting at arrivals; only once the drive home should
        //    be done (see completeBy).
        if ($status === BookingStatus::Collected && now()->gte($this->completeBy($booking))) {
            $sent += $this->nudge($booking, 'complete_fallback',
                '🏁 Job still open',
                'Is the '.$booking->pickup_at->format('H:i').' job complete? Update the status',
                severity: 'warning');
        }

        return $sent;
    }

    /**
     * Buzz the office when a customer WhatsApp reminder is DUE to send, so it
     * doesn't get forgotten. Once per reminder (24h and 2h each), and only when
     * it's actually due — the reminder's scheduled time already sits inside the
     * 08:00–22:00 send window, so nothing fires overnight.
     */
    private function remindersPass(): int
    {
        $sent = 0;

        $due = \App\Models\Message::query()
            ->whereIn('type', ['reminder_24h', 'reminder_2h'])
            ->where('status', 'queued')
            ->whereNotNull('scheduled_for')
            ->where('scheduled_for', '<=', now())
            // Only for jobs still to run (or only just gone) — never nudge about a
            // reminder for a pickup that's already well in the past. Mirrors the
            // dashboard reminders list so the two always agree.
            ->whereHas('booking', fn ($q) => $q->reminderWorthy()
                ->whereNotIn('status', [
                    BookingStatus::Cancelled->value, BookingStatus::NoShow->value, BookingStatus::Complete->value,
                ])
                ->where('pickup_at', '>=', now()->subHours(12)))
            ->with('booking.customer')
            ->limit(40)
            ->get();

        foreach ($due as $m) {
            $booking = $m->booking;
            if (! $booking) {
                continue;
            }
            $name = $booking->displayName() ?: ($booking->customer?->name ?? 'a customer');

            $sent += (int) $this->admins->send(
                $booking,
                'reminder_due_'.$m->type,     // deduped once per booking × reminder type
                'reminder_due',
                '📲 Send reminder — '.$name,
                $name.' · '.$booking->pickup_at->format('D H:i').' pickup — open & send it on WhatsApp.',
                severity: 'info',
                maxSends: 1,
            );
        }

        return $sent;
    }

    /**
     * The admin escalation tier — pushes to the office when a job needs a
     * human: nobody allocated close to pickup, a driver ignoring nudges, or
     * GPS lost mid-job. Cadence/caps live in AdminAlerts (job_nudges rows
     * with recipient_type 'admin').
     */
    public function adminPass(Booking $booking): int
    {
        $sent = 0;
        $time = $booking->pickup_at->format('H:i');
        $where = $this->shortAddress($booking->pickup_address);

        // Unallocated with pickup ≤ 2h away — critical, every 30 min until
        // someone takes it.
        if (($booking->status === BookingStatus::Pending || ! $booking->driver_id)
            && ! $booking->status->isTerminal()
            && now()->gte($booking->pickup_at->copy()->subHours(2))) {
            $sent += (int) $this->admins->send($booking, 'admin_unallocated', 'unallocated',
                '🔴 Unallocated: '.$time.' '.$where,
                'Unallocated: '.$time.' pickup at '.$where.' — allocate a driver',
                severity: 'critical', maxSends: null, repeatMinutes: 30);

            return $sent; // no driver → nothing below applies
        }

        if (! $booking->driver_id) {
            return $sent;
        }

        // CONTINGENCY — the office safety net for a job about to be missed.
        //
        // ORDER MATTERS: the GREEN "Getting ready" check-in ALWAYS comes first. It
        // opens at the lead time (the driver's alarm), and the driver has a short
        // grace to tap "Getting ready" = "I'm on it". We escalate to the office
        // ONLY if that grace passes and they STILL haven't confirmed. So an AT RISK
        // can never fire before the check-in has even opened (the old "safe set-off
        // time passed" trigger fired too early — before the driver was ever asked).
        //
        // A CONFIRMED driver is trusted: no blaring office alert. This is exactly
        // the airport case — the driver knows it takes ~30 min after landing for the
        // customer to come out, so they deliberately leave later; once they've
        // tapped "Getting ready" the office is not alerted. They still get the
        // urgent set-off push near pickup, and the geofence/progress pings continue.
        $notReadyOverdue = ! $booking->gettingReadyConfirmed()
            && ($escalateAt = $booking->gettingReadyEscalateAt()) && now()->gte($escalateAt);
        // Never alert a driver who is CURRENTLY ON A JOB (en route / at pickup /
        // passenger on board) or who's flagged "hold my alerts" — a blaring phone
        // next to a passenger is unacceptable. In pilot mode (no backup) the whole
        // escalation simply waits until they're free; with a backup enabled it
        // still escalates, just to whoever's free instead of the busy driver.
        // Busy = held alerts or genuinely on another job (a stuck, forgotten job
        // doesn't count).
        $driverBusy = $this->driverBusyElsewhere($booking);
        $backupOn = (bool) config('cet.checkpoint.route_to_backup', false);

        if ($booking->checkpointActive()
            && in_array($booking->status, [BookingStatus::Allocated, BookingStatus::Accepted], true)
            && $notReadyOverdue
            && ! ($driverBusy && ! $backupOn)) {
            $driver = $booking->driver?->name ?? 'The driver';
            $mins = (int) round(now()->diffInMinutes($booking->pickup_at, false));
            $when = $mins > 1 ? 'pickup in '.$mins.' min' : ($mins >= 0 ? 'pickup now' : 'pickup '.abs($mins).' min ago');
            // They were asked to confirm they're on it and haven't.
            [$shortReason, $longReason, $callReason] = ['not confirmed', 'hasn’t confirmed they’re on it', 'has not confirmed they are on the way'];
            $sent += (int) $this->admins->send($booking, 'admin_at_risk', 'at_risk',
                '⚠️ AT RISK — '.$driver.' '.$shortReason.' · '.$time.' '.$where,
                $driver.' '.$longReason.' for the '.$time.' pickup at '.$where.' ('.$when.'). Chase them or arrange cover NOW.',
                severity: 'critical', maxSends: null, repeatMinutes: self::AT_RISK_REPEAT_MINUTES);

            // EMERGENCY AUTO-CALL — controlled by checkpoint.emergency_call. When on
            // it rings and keeps re-dialling every couple of minutes until someone
            // answers and presses a key (which sets at_risk_ack via the webhook).
            //
            // WHO IT RINGS (checkpoint.call_target):
            //   'office'  (default) — ring the BUSINESS LINE (it forwards to the
            //             on-call director on no-answer). Simple and predictable.
            //   'driver'  — ring the assigned driver's own phone first (unless they're
            //             mid-job), then the backup director when route_to_backup is on.
            if (config('cet.checkpoint.emergency_call', false) && $booking->emergencyCallActive() && empty($booking->meta['at_risk_ack'])) {
                $call = app(\App\Services\Telephony\OfficeAlertCall::class);
                if ($call->configured()) {
                    $priorCalls = JobNudge::where('booking_id', $booking->id)
                        ->where('nudge_type', 'office_call_at_risk')->where('recipient_type', 'office')
                        ->orderByDesc('sent_at')->get();
                    $lastCall = $priorCalls->first();
                    if (! $lastCall || $lastCall->sent_at->lt(now()->subMinutes(self::AT_RISK_CALL_EVERY_MINUTES))) {
                        $placed = false;
                        // Per-driver routing: the owner's own jobs ring the business
                        // line (forwards to the on-call director); every other driver
                        // (e.g. Maj) is rung DIRECTLY on their own phone.
                        $target = $booking->emergencyCallTarget();

                        if ($target === 'office') {
                            // Ring the business line directly — the number the office set up.
                            $placed = $call->ring($booking,
                                'The '.$time.' pickup at '.$where.' is at risk — the driver '.$callReason.'. Check on it now.');
                        } else {
                            // Ring the assigned driver first — UNLESS they're mid-job,
                            // in which case never ring them (passenger in the car); the
                            // backup tier below takes it when one is enabled. In pilot
                            // mode (backup off) every re-dial otherwise stays on them.
                            if (! $driverBusy && ($priorCalls->isEmpty() || ! $backupOn)) {
                                $placed = $call->ringDriver($booking,
                                    'Your '.$time.' pickup at '.$where.' — you have '.$callReason.'. Set off now.');
                            }
                            // Backup tier — only when it's turned on (rollout): a later
                            // re-dial, or the driver has no dialable number.
                            if (! $placed && $backupOn) {
                                $placed = $call->ringForJob($booking,
                                    $driver.' '.$callReason.' for the '.$time.' pickup at '.$where.'.');
                            }
                        }
                        if ($placed) {
                            JobNudge::create([
                                'booking_id' => $booking->id, 'nudge_type' => 'office_call_at_risk',
                                'recipient_type' => 'office', 'sent_at' => now(), 'channel' => 'call', 'created_at' => now(),
                            ]);
                            $sent++;
                        }
                    }
                }
            }
        }

        // Driver nudge sent twice and still no reaction 5 min later — UNLESS the
        // driver is on another active job right now (en route / at pickup / POB).
        // They physically can't set off for the next job while finishing this one,
        // so a "hasn't set off" alarm is wrong: never fire it while they're out.
        foreach (self::UNACTED_MAP as $type => [$statuses, $action]) {
            if (! in_array($booking->status, $statuses, true)) {
                continue;
            }
            if ($this->driverBusyElsewhere($booking)) {
                continue;
            }
            $last = JobNudge::where('booking_id', $booking->id)
                ->where('nudge_type', $type)->where('recipient_type', 'driver')
                ->orderByDesc('sent_at')->get();
            if ($last->count() < self::MAX_SENDS
                || $last->first()->sent_at->gt(now()->subMinutes(self::UNACTED_AFTER_MINUTES))) {
                continue;
            }

            $driver = $booking->driver?->name ?? 'Driver';
            $sent += (int) $this->admins->send($booking, 'admin_unacted_'.$type, 'unacted',
                '🔴 '.$driver." hasn't ".$action,
                $driver." hasn't ".$action.' for the '.$time.' '.$where.' job',
                severity: 'critical');
        }

        // Child seat needed but no driver has confirmed picking it up from the
        // office. Fires from 2h before pickup until someone confirms — capped so
        // it reminds a few times without spamming. Safety-critical, so it runs
        // even after set-off (a driver who left without the seat needs chasing).
        if ($booking->hasChildSeat()
            && ! $booking->anyChildSeatConfirmed()
            && now()->gte($booking->pickup_at->copy()->subHours(2))) {
            $seats = $booking->displayChildSeats();
            $sent += (int) $this->admins->send($booking, 'admin_child_seats', 'child_seats',
                '🚼 Child seat not confirmed — '.$time.' '.$where,
                'Driver hasn’t confirmed collecting the '.$seats.' for the '.$time.' '.$where.' job — check they’ve got it.',
                severity: 'warning', maxSends: 3, repeatMinutes: 30);
        }

        // NB: no "GPS lost mid-job" office alert. A web app stops sending GPS the
        // moment the driver backgrounds the app, so this would cry wolf on nearly
        // every job. (If we ever ship a native app with true background tracking,
        // re-enable it — then a GPS drop actually means something.)

        return $sent;
    }

    /** Be at the airport this many minutes after the flight lands (deplaning buffer). */
    private const AIRPORT_ARRIVE_AFTER_LANDING = 15;

    /** A driver ping older than this is ignored for set-off/lead-time maths. */
    public const GPS_LEAD_FRESH_MINUTES = 30;

    /**
     * Rule 1 lead time: drive time from the driver's last known position to the
     * pickup + a 5 min buffer, so a 30-min-away job is chased ~35 min before
     * pickup and a 20-min-away one ~25 min before. Clamped 15–90 (far airport
     * pickups need a longer lead). Flat 30 without GPS/coords.
     */
    public function setOffLeadMinutes(Booking $booking): int
    {
        // The clamp ceiling must cover our LONGEST real run: Sheffield → a London
        // airport is ~3h+, so cap at 5h (300), not 2.5h — otherwise a long airport
        // lead would be silently truncated and the driver chased far too late.
        $maxLead = 300;

        // Prefer the driver's live position (drive + 5 min buffer).
        $gpsDrive = $this->driveMinutesToPickup($booking);
        if ($gpsDrive !== null) {
            return max(15, min($maxLead, $gpsDrive + 5));
        }

        // No live GPS → estimate from the Sheffield base and add the base buffer
        // ("Sheffield + 10 mins"), so a driver who hasn't shared GPS still gets
        // chased at the right time — a distant pickup gets a long lead, a local
        // one a short one.
        $baseDrive = $this->baseToPickupMinutes($booking);
        if ($baseDrive !== null) {
            return max(15, min($maxLead, $baseDrive + (int) config('cet.base.buffer_minutes', 10)));
        }

        // No coords at all (couldn't geocode the pickup). An airport pickup still
        // needs a generous head start; anything else falls back to a flat 30.
        if ($this->isAirportPickup($booking)) {
            return max(30, min($maxLead, $this->estimatedDurationMinutes($booking) + 5));
        }

        return 30;
    }

    /**
     * Estimated driving minutes from the Firth Park base to the pickup — the
     * fallback used when a driver hasn't shared live GPS yet. Free straight-line
     * estimate; null if we can't geocode the pickup or have no base configured.
     */
    private function baseToPickupMinutes(Booking $booking): ?int
    {
        $base = $this->baseCoords();
        $pickup = $this->coords($booking, 'pickup');
        if (! $base || ! $pickup) {
            return null;
        }

        // Prefer the REAL Google road time from the base to the pickup. Both ends
        // are fixed, so cache it for the day — one cheap call gives an accurate lead
        // for a long airport run (the free straight-line model assumes 28 mph and
        // badly over-estimates a motorway run like Sheffield → a London airport).
        // Only within the set-off window, and falls back to the estimate.
        if ($this->withinRoadWindow($booking)) {
            $distance = app(\App\Services\Pricing\DistanceService::class);
            if ($distance->configured()) {
                $road = \Illuminate\Support\Facades\Cache::remember(
                    'base_road:'.$booking->id,
                    now()->addHours(6),
                    fn () => $distance->driveMinutesFromPoint($base[0], $base[1], $booking->pickup_address, $pickup[0], $pickup[1]),
                );
                if ($road !== null) {
                    return $road;
                }
            }
        }

        return Geo::estimateDriveMinutes($base[0], $base[1], $pickup[0], $pickup[1]);
    }

    /**
     * Are we close enough to a job's set-off to spend a live Maps call on it? The
     * anchor is the flight landing (for an airport pickup) or the booked pickup,
     * and the window is 5h — comfortably more than our longest run (Sheffield → a
     * London airport, ~3h+), so even a far pickup gets an accurate road time BEFORE
     * its set-off deadline, while far-future jobs stay on the free estimate.
     */
    private function withinRoadWindow(Booking $booking): bool
    {
        $anchor = ($this->isAirportPickup($booking) ? $this->flightLandingAt($booking) : null)
            ?? $booking->pickup_at;

        return $anchor !== null && now()->gte($anchor->copy()->subMinutes(300));
    }

    /** @return array{0: float, 1: float}|null */
    private function baseCoords(): ?array
    {
        $lat = config('cet.base.lat');
        $lng = config('cet.base.lng');

        return ($lat !== null && $lng !== null) ? [(float) $lat, (float) $lng] : null;
    }

    /**
     * The absolute time by which the driver must have set off.
     *
     * For an AIRPORT PICKUP with a known landing time, this is driven by the
     * flight, NOT the scheduled pickup: the driver must be at the airport ~20
     * min after landing, so they must leave (drive time) before that. Uses the
     * live landing time, so a delayed flight pushes it back and an early one
     * pulls it forward. Drive time is the driver→airport estimate from GPS, or
     * the job's own route length as a proxy (airport→home ≈ home→airport) when
     * we don't have a live position. Everything else is pickup − lead.
     */
    public function setOffDeadline(Booking $booking): Carbon
    {
        if ($this->isAirportPickup($booking) && ($landing = $this->flightLandingAt($booking))) {
            $drive = $this->driveMinutesToPickup($booking)
                ?? $this->baseToPickupMinutes($booking)
                ?? $this->estimatedDurationMinutes($booking);

            return $landing->copy()
                ->addMinutes(self::AIRPORT_ARRIVE_AFTER_LANDING)
                ->subMinutes($drive + 5); // 5-min safety so they arrive a touch early
        }

        return $booking->pickup_at->copy()->subMinutes($this->setOffLeadMinutes($booking));
    }

    /** Minutes after an office-set lead time before the "time to set off" nudge. */
    public const SET_OFF_AFTER_LEAD_MINUTES = 15;

    /**
     * When to send the "time to set off" nudge (directors, 17 Nov 2026). With an
     * office-set LEAD TIME: lead time + 15 min — the office has already decided when
     * the driver should be up — UNLESS live flight data shows the flight landing
     * EARLIER than planned, then the (earlier) flight-based time wins so the driver
     * isn't late. Without a lead time: the smart drive-time estimate, as before.
     */
    public function setOffNudgeAt(Booking $booking): Carbon
    {
        $explicit = $booking->explicitLeadTimeAt();
        if (! $explicit) {
            return $this->setOffDeadline($booking);
        }

        $at = $explicit->copy()->addMinutes(self::SET_OFF_AFTER_LEAD_MINUTES);
        if ($this->isAirportPickup($booking) && $this->flightLandingEarly($booking)) {
            $flightBased = $this->setOffDeadline($booking);
            if ($flightBased->lt($at)) {
                $at = $flightBased;
            }
        }

        return $at;
    }

    /** True when live flight data says the flight lands EARLIER than planned. */
    private function flightLandingEarly(Booking $booking): bool
    {
        $monitor = \App\Models\FlightMonitor::where('booking_id', $booking->id)->first();
        if (! $monitor?->estimated_arrival) {
            return false;
        }
        $planned = $monitor->scheduled_arrival
            ?? (filled($booking->meta['flight_landing_at'] ?? null) ? Carbon::parse($booking->meta['flight_landing_at'], config('app.timezone')) : null);

        return $planned && Carbon::parse($monitor->estimated_arrival)->lt(Carbon::parse($planned)->subMinute());
    }

    /**
     * Persist the SMART lead-time estimate onto a job that has no explicit
     * operator lead time, so the driver view and the booking page read a
     * concrete "alarm time" from meta without recomputing it per request. The
     * estimate is the safe set-off time (drive-time-based); stored only when it
     * has actually moved, to avoid needless writes.
     */
    private function refreshLeadTimeEstimate(Booking $booking): void
    {
        if ($booking->explicitLeadTimeAt() !== null) {
            return; // operator set it — never overwrite
        }

        $estimate = $this->setOffDeadline($booking)->toIso8601String();
        if (($booking->meta['lead_time_effective'] ?? null) === $estimate) {
            return;
        }

        $booking->forceFill(['meta' => array_merge($booking->meta ?? [], [
            'lead_time_effective' => $estimate,
        ])])->save();
    }

    /** Estimated driving minutes from the driver's last position to the pickup, or null. */
    private function driveMinutesToPickup(Booking $booking): ?int
    {
        $pickup = $this->coords($booking, 'pickup');
        // Only a RECENT position says where the driver is now. A ping left over
        // from last night's far-away job must not set this morning's alarm (it
        // once put a 12:15 city-centre job's alarm at 07:51) — older than this,
        // fall back to the Sheffield-base estimate.
        $last = $booking->driver_id
            ? DriverLocation::where('driver_id', $booking->driver_id)
                ->where('captured_at', '>=', now()->subMinutes(self::GPS_LEAD_FRESH_MINUTES))
                ->latest('captured_at')->first()
            : null;

        if (! $last) {
            return null;
        }

        // Prefer the REAL, traffic-aware road time (Google Routes API) from the
        // driver's live position to the pickup, so "set off now" fires at the
        // right moment on a busy road — cached briefly so the per-minute watchdog
        // doesn't hammer the API. Falls back to the free straight-line estimate.
        $road = $this->roadMinutesToPickup($booking, $last, $pickup);
        if ($road !== null) {
            return $road;
        }

        if (! $pickup) {
            return null;
        }

        return Geo::estimateDriveMinutes((float) $last->latitude, (float) $last->longitude, $pickup[0], $pickup[1]);
    }

    /**
     * Live road minutes (Google Routes, traffic-aware) from the driver to the
     * pickup — only when the job is within the set-off window (~3h) and Maps is
     * configured, cached ~4 min per booking + rounded driver position so the
     * every-minute watchdog spends at most a few Maps calls per job. Null => the
     * caller uses the free straight-line estimate.
     *
     * @param  array{0: float, 1: float}|null  $pickup
     */
    private function roadMinutesToPickup(Booking $booking, DriverLocation $last, ?array $pickup): ?int
    {
        if (! $this->withinRoadWindow($booking)) {
            return null; // too far out to spend a Maps call; the estimate is fine
        }

        $distance = app(\App\Services\Pricing\DistanceService::class);
        if (! $distance->configured()) {
            return null;
        }

        $key = 'setoff_road:'.$booking->id.':'.round((float) $last->latitude, 3).','.round((float) $last->longitude, 3);

        return \Illuminate\Support\Facades\Cache::remember($key, now()->addMinutes(10), function () use ($distance, $last, $booking, $pickup) {
            return $distance->driveMinutesFromPoint(
                (float) $last->latitude,
                (float) $last->longitude,
                $booking->pickup_address,
                $pickup[0] ?? null,
                $pickup[1] ?? null,
            );
        });
    }

    /* ── Geofence primitives ──────────────────────────────────────────────── */

    /** @return Collection<int, DriverLocation> newest first */
    private function recentPings(Booking $booking): Collection
    {
        return DriverLocation::where('booking_id', $booking->id)
            ->where('captured_at', '>=', now()->subMinutes(15))
            ->orderByDesc('captured_at')
            ->limit(40)
            ->get();
    }

    private function gpsIsStale(Collection $pings): bool
    {
        $latest = $pings->first();

        return ! $latest || $latest->captured_at->lt(now()->subMinutes(self::STALE_MINUTES));
    }

    /**
     * True when the LATEST run of consecutive pings inside the radius spans at
     * least $minutes and contains ≥2 pings (a single stray ping never counts).
     * With $maxMph set, every ping in the run must also be at/below that speed.
     *
     * @param  array{0: float, 1: float}  $target
     */
    private function dwellingWithin(Collection $pings, array $target, int $radiusM, int $minutes, ?float $maxMph = null): bool
    {
        if ($pings->count() < 2) {
            return false;
        }

        $run = [];
        foreach ($pings as $ping) { // newest → oldest
            $inside = Geo::haversineMeters((float) $ping->latitude, (float) $ping->longitude, $target[0], $target[1]) <= $radiusM;
            if (! $inside) {
                break; // run must be consecutive and end at the newest ping
            }
            if ($maxMph !== null && $this->pingMph($ping, $pings) > $maxMph) {
                break;
            }
            $run[] = $ping;
        }

        if (count($run) < 2) {
            return false;
        }

        $span = end($run)->captured_at->diffInSeconds($run[0]->captured_at, true);

        return $span >= $minutes * 60;
    }

    /**
     * True when the last two ping intervals BOTH move away from the target
     * faster than $minMph — two consecutive qualifying pings, so one jittery
     * fix can't fake a departure.
     *
     * @param  array{0: float, 1: float}  $target
     */
    private function movingAwayFrom(Collection $pings, array $target, float $minMph): bool
    {
        if ($pings->count() < 3) {
            return false;
        }

        [$new, $mid, $old] = [$pings[0], $pings[1], $pings[2]];

        $d = fn (DriverLocation $p) => Geo::haversineMeters((float) $p->latitude, (float) $p->longitude, $target[0], $target[1]);

        if (! ($d($new) > $d($mid) && $d($mid) > $d($old))) {
            return false;
        }

        foreach ([[$mid, $new], [$old, $mid]] as [$a, $b]) {
            $mph = $b->speed !== null
                ? (float) $b->speed * 2.23694 // geolocation speed is m/s
                : Geo::speedMph((float) $a->latitude, (float) $a->longitude, $a->captured_at,
                    (float) $b->latitude, (float) $b->longitude, $b->captured_at);
            if ($mph === null || $mph <= $minMph) {
                return false;
            }
        }

        return true;
    }

    /** Speed of one ping in mph — device-reported, else derived from its neighbour. */
    private function pingMph(DriverLocation $ping, Collection $pings): float
    {
        if ($ping->speed !== null) {
            return (float) $ping->speed * 2.23694;
        }

        $idx = $pings->search(fn ($p) => $p->id === $ping->id);
        $neighbour = $pings[$idx + 1] ?? null;
        if (! $neighbour) {
            return 0.0;
        }

        return Geo::speedMph(
            (float) $neighbour->latitude, (float) $neighbour->longitude, $neighbour->captured_at,
            (float) $ping->latitude, (float) $ping->longitude, $ping->captured_at,
        ) ?? 0.0;
    }

    /**
     * True when the driver has asked not to be alerted for THIS job — they've
     * manually held their alerts, or they're on a DIFFERENT active job right now.
     * (Their current job's own nudges are excluded so in-job prompts still work.)
     */
    private function driverBusyElsewhere(Booking $booking): bool
    {
        $driver = $booking->driver;
        if (! $driver) {
            return false;
        }
        // Held their own alerts (one combined account, so the hold is on the same
        // record the job is allocated to).
        if ($driver->alertsHeld()) {
            return true;
        }

        return Booking::where('driver_id', $driver->id)
            ->where('id', '!=', $booking->id)
            ->whereIn('status', [
                BookingStatus::EnRoute->value,
                BookingStatus::Arrived->value,
                BookingStatus::Collected->value,
            ])->get()
            // A job left open long after it should have finished, with no GPS, is a
            // forgotten tap, not a driver who's busy (QA 25 Nov 2026: one stuck job
            // silenced every alert on the driver's next job).
            ->contains(fn (Booking $other) => ! $this->isStuckOpen($other));
    }

    /**
     * An en route / arrived / on-board job that should have finished long ago
     * (pickup + journey time + 90 min) and has sent no GPS for 30 minutes.
     */
    public function isStuckOpen(Booking $booking): bool
    {
        if (! in_array($booking->status, [BookingStatus::EnRoute, BookingStatus::Arrived, BookingStatus::Collected], true)
            || ! $booking->pickup_at) {
            return false;
        }
        $due = $booking->pickup_at->copy()->addMinutes($this->estimatedDurationMinutes($booking) + 90);
        if (now()->lt($due)) {
            return false;
        }

        return ! DriverLocation::where('booking_id', $booking->id)
            ->where('captured_at', '>=', now()->subMinutes(30))->exists();
    }

    /** Tell the office about a job left open with no sign of life (once). */
    private function stuckJobPass(Booking $booking): int
    {
        if (! $this->isStuckOpen($booking)) {
            return 0;
        }
        $driver = $booking->driver?->name ?? 'The driver';
        $mins = (int) $booking->pickup_at->diffInMinutes(now());

        return (int) $this->admins->send($booking, 'admin_stuck_open', 'at_risk',
            '⚠️ Job still open — '.$booking->reference,
            $booking->reference.' still shows "'.$booking->status->label().'" '.$mins.' min after pickup and '.$driver.' has sent no GPS for 30 min. Check with them and close it.',
            'warning', 1);
    }

    /* ── Sending & idempotency ────────────────────────────────────────────── */

    /** Send a driver nudge if this type still has sends left. Returns 1 if sent. */
    private function nudge(Booking $booking, string $type, string $title, string $body, string $severity = 'info'): int
    {
        if (! $booking->driver || ! $this->shouldSend($booking, $type)) {
            return 0;
        }

        // NEVER buzz a driver who's told us to leave them alone: they've tapped
        // "hold my alerts", or they're already out on ANOTHER job (passenger in
        // the car). Nudges for the job they're CURRENTLY on still go through.
        if ($this->driverBusyElsewhere($booking)) {
            return 0;
        }

        $this->push->sendToUser($booking->driver, $title, $body, [
            'url' => route('driver.job', $booking),
            'tag' => 'nudge-'.$type.'-'.$booking->id,
        ]);

        JobNudge::create([
            'booking_id' => $booking->id,
            'nudge_type' => $type,
            'recipient_type' => 'driver',
            'recipient_id' => $booking->driver_id,
            'sent_at' => now(),
            'channel' => 'push',
            'created_at' => now(),
        ]);

        WatchdogEvent::log('nudge_'.$type, $body, $severity, $booking);

        return 1;
    }

    /** Max 2 sends per type per job; the repeat ≥5 min after the first. */
    private function shouldSend(Booking $booking, string $type): bool
    {
        $previous = JobNudge::where('booking_id', $booking->id)
            ->where('nudge_type', $type)
            ->where('recipient_type', 'driver')
            ->orderBy('sent_at')
            ->get();

        if ($previous->count() >= self::MAX_SENDS) {
            return false;
        }

        if ($previous->count() === 1) {
            return $previous->first()->sent_at->lte(now()->subMinutes(self::REPEAT_AFTER_MINUTES));
        }

        return true;
    }

    /** Log a watchdog observation once per job (not a push — feed only). */
    private function logOnce(Booking $booking, string $type, string $severity, string $title): void
    {
        $exists = WatchdogEvent::where('booking_id', $booking->id)->where('event_type', $type)->exists();
        if (! $exists) {
            WatchdogEvent::log($type, $title, $severity, $booking);
        }
    }

    /* ── Coordinates ──────────────────────────────────────────────────────── */

    /**
     * Pickup/drop-off coordinates for geofencing, from booking.meta['geo'],
     * geocoding lazily on first need. Returns [lat, lng] or null (→ geofence
     * rules skip; the time-based rules carry the job).
     *
     * @return array{0: float, 1: float}|null
     */
    public function coords(Booking $booking, string $which): ?array
    {
        $geo = $booking->meta['geo'] ?? [];
        if (isset($geo[$which][0], $geo[$which][1])) {
            return [(float) $geo[$which][0], (float) $geo[$which][1]];
        }

        // Failed recently? Don't hammer the API every minute — retry daily.
        $failedAt = $geo['failed_at'] ?? null;
        if ($failedAt && now()->parse($failedAt)->gt(now()->subDay())) {
            return null;
        }

        $address = $which === 'pickup' ? $booking->pickup_address : $booking->destination_address;
        $point = $this->geocode($address);

        $geo[$which] = $point; // null is stored too, but failed_at drives retry
        if ($point === null) {
            $geo['failed_at'] = now()->toIso8601String();
        }
        $booking->forceFill(['meta' => array_merge($booking->meta ?? [], ['geo' => $geo])])->save();

        return $point;
    }

    /** @return array{0: float, 1: float}|null */
    private function geocode(?string $address): ?array
    {
        $key = Setting::mapsKey();
        if (blank($address) || Str::lower(trim($address)) === 'unknown' || ! $key) {
            return null;
        }

        try {
            $response = Http::timeout(8)->get('https://maps.googleapis.com/maps/api/geocode/json', [
                'address' => $address,
                'region' => 'gb',
                'key' => $key,
            ]);
            $loc = $response->json('results.0.geometry.location');

            return isset($loc['lat'], $loc['lng']) ? [(float) $loc['lat'], (float) $loc['lng']] : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * The earliest time we should ask "is this job complete?".
     *
     * Best anchor is when the customer actually got in the car (POB) — from
     * there it's just the drive home, which naturally covers a long airport
     * wait (the nudge can't fire before POB anyway). With no POB timestamp we
     * estimate from the schedule: an airport PICKUP gets a generous allowance
     * (landing → clear the terminal → drive), using the flight's landing time
     * when we know it, else a fixed 2-hour window; a normal drop just gets the
     * drive plus a short buffer.
     */
    public function completeBy(Booking $booking): Carbon
    {
        // Hourly hire ("as directed"): the car is booked for N hours from pickup —
        // never ask before that block is over (a 6-hour 14:30 job was nagged at
        // 16:46 because "as directed" has no drop-off to measure).
        if ($hours = $booking->hourlyHours()) {
            $by = $booking->pickup_at->copy()->addMinutes($hours * 60 + self::HOURLY_BUFFER_MINUTES);

            return $this->notBeforeCalendarEnd($booking, $by);
        }

        // The real pickup → drop-off drive time, plus time for via stops and any
        // waiting the job includes, then a 30-min buffer, so "is the job complete?"
        // never fires until the journey should truly be finished.
        $drive = $this->estimatedDurationMinutes($booking) + $this->extraJobMinutes($booking);

        if ($pob = $this->pobAt($booking)) {
            $by = $pob->copy()->addMinutes($drive + self::COMPLETE_BUFFER_MINUTES);
        } elseif ($this->isAirportPickup($booking)) {
            $landing = $this->flightLandingAt($booking);
            $anchor = ($landing && $landing->gt($booking->pickup_at)) ? $landing : $booking->pickup_at;
            $by = $anchor->copy()->addMinutes(120 + $drive); // clear the airport + drive home
        } else {
            $by = $booking->pickup_at->copy()->addMinutes($drive + self::COMPLETE_BUFFER_MINUTES);
        }

        return $this->notBeforeCalendarEnd($booking, $by);
    }

    /** Buffer after an hourly-hire block ends before asking "complete?". */
    public const HOURLY_BUFFER_MINUTES = 15;

    /** Time allowed per via stop (drop someone / pick someone up). */
    public const STOP_MINUTES = 15;

    /** Waiting mentioned only in the notes ("wait and return", "waiting included"). */
    public const NOTED_WAIT_MINUTES = 60;

    /** Via stops and waiting that make the job longer than the straight drive. */
    private function extraJobMinutes(Booking $booking): int
    {
        $extra = count($booking->viaStops()) * self::STOP_MINUTES;

        $wait = $booking->waitingTimeInfo();
        if ($wait && (int) ($wait['minutes'] ?? 0) > 0) {
            $extra += (int) $wait['minutes'];
        } elseif ($booking->hasWaitingTime()) {
            $extra += self::NOTED_WAIT_MINUTES;
        }

        return $extra;
    }

    /**
     * The office stretches a job's calendar slot when it runs longer (a wedding
     * shuttle, a day of meetings). When the slot is longer than the default hour,
     * never ask before it ends.
     */
    private function notBeforeCalendarEnd(Booking $booking, Carbon $by): Carbon
    {
        $event = $booking->calendarEvent;
        if ($event && $event->start_at && $event->end_at
            && $event->end_at->diffInMinutes($event->start_at, true) > 60) {
            $end = $event->end_at->copy()->addMinutes(self::HOURLY_BUFFER_MINUTES);
            if ($end->gt($by)) {
                return $end;
            }
        }

        return $by;
    }

    /** Buffer added after the pickup → drop-off drive before asking "complete?". */
    public const COMPLETE_BUFFER_MINUTES = 30;

    /** When the driver marked the customer on-board (POB), or null. */
    private function pobAt(Booking $booking): ?Carbon
    {
        return $booking->statusHistory()
            ->where('to_status', BookingStatus::Collected->value)
            ->latest('created_at')->first()?->created_at;
    }

    /** True when the pickup itself is at an airport (an arrival job). */
    private function isAirportPickup(Booking $booking): bool
    {
        if (Str::startsWith(Str::lower((string) ($booking->meta['journey_label'] ?? '')), 'arrival')) {
            return true;
        }

        return \App\Support\AirportMatcher::isAirport($booking->pickup_address);
    }

    /**
     * The flight's landing time: the LIVE time from the monitor (estimated, else
     * scheduled) when the flight API is connected, otherwise the landing time the
     * CUSTOMER entered on the booking form (meta['flight_landing_at']). This is
     * what anchors an airport pickup's set-off — so the "set off" nudge fires
     * ahead of the landing, not at the pickup/check-in time, even before a live
     * flight feed is switched on. A live delay/early update then overrides it.
     */
    private function flightLandingAt(Booking $booking): ?Carbon
    {
        $monitor = \App\Models\FlightMonitor::where('booking_id', $booking->id)->first();
        $when = $monitor?->estimated_arrival ?? $monitor?->scheduled_arrival
            ?? ($booking->meta['flight_landing_at'] ?? null);

        if (! $when) {
            return null;
        }

        try {
            return $when instanceof Carbon
                ? $when
                : Carbon::parse($when, config('app.timezone'));
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Journey duration (pickup → drop-off) for the complete fallback. Uses a
     * stored duration if we have one, else the real pickup/drop-off coords
     * (geocoded once, then the free straight-line estimate) — a flat 60-min
     * default made long runs like Sheffield → Manchester (~1h40) nag to
     * complete far too early. Falls back to a generous 90 min only when we
     * genuinely can't geocode, so the nudge stays conservative.
     */
    public function estimatedDurationMinutes(Booking $booking): int
    {
        $meta = (int) ($booking->meta['duration_minutes'] ?? 0);
        if ($meta > 0) {
            return $meta;
        }

        $pickup = $this->coords($booking, 'pickup');
        $dropoff = $this->coords($booking, 'dropoff');
        if ($pickup && $dropoff) {
            return Geo::estimateDriveMinutes($pickup[0], $pickup[1], $dropoff[0], $dropoff[1]);
        }

        return 90;
    }

    private function shortAddress(?string $address): string
    {
        return Str::limit(Str::before((string) $address, ','), 40, '');
    }
}
