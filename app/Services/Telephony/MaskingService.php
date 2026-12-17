<?php

namespace App\Services\Telephony;

use App\Enums\BookingStatus;
use App\Models\Booking;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Number masking — the "switchboard" model. Two permanent CET lines bridge every
 * job with no per-job cost:
 *
 *   • customer_line — given to customers. A customer rings/texts it → we look up
 *     their upcoming/active job and connect them to their driver.
 *   • driver_line   — on the driver's job screen. A driver rings/texts it → we
 *     connect them to that job's customer.
 *
 * We identify the caller by their own phone number and route to the counterpart,
 * so the SAME two numbers serve unlimited concurrent jobs and can be handed out
 * 24h+ in advance (they never change). Neither party sees the other's real
 * number: the callee sees the CET line they'd call/text back on.
 *
 * The permanent numbers can be PRINTED on the job sheet 24h+ ahead, but they only
 * CONNECT from OPEN_BEFORE_MINUTES before pickup — earlier calls/texts get the
 * polite "contact the office" reply, so nobody reaches anyone before the job is
 * genuinely imminent.
 */
class MaskingService
{
    /**
     * How long before pickup the line starts connecting. The number is on the
     * job sheet earlier, but a call/text won't bridge until this window opens —
     * 90 min covers a driver setting off early for a distant airport run.
     */
    private const OPEN_BEFORE_MINUTES = 90;

    /**
     * Grace after pickup so a job running long (not yet marked Complete) still
     * bridges. Once it IS marked Complete the line closes immediately regardless
     * of this window — see resolve().
     */
    private const LOOKBEHIND_HOURS = 6;

    /** Both permanent lines set → the switchboard is live. */
    public function configured(): bool
    {
        return filled($this->customerLine()) && filled($this->driverLine());
    }

    public function customerLine(?\App\Models\Booking $booking = null): ?string
    {
        // An in-app Setting (Settings page) wins, so the number can be changed
        // without touching .env; falls back to the env/config value.
        $current = \App\Models\Setting::get('twilio_customer_line')
            ?: config('services.twilio_masking.customer_line');

        // Number CHANGEOVER: only the NAMED customers keep the PREVIOUS number
        // (their driver-details message already went out with it). Everyone else
        // uses the new/current number. Clear the names setting once done.
        $prev = \App\Models\Setting::get('twilio_customer_line_prev');
        $names = \App\Models\Setting::get('twilio_customer_line_prev_names');
        if ($booking && filled($prev) && filled($names)) {
            $who = strtolower(trim((string) ($booking->displayName() ?: $booking->customer?->name ?: '')));
            if ($who !== '') {
                foreach (array_filter(array_map('trim', explode(',', strtolower($names)))) as $name) {
                    if ($name !== '' && str_contains($who, $name)) {
                        return $prev;
                    }
                }
            }
        }

        return $current;
    }

    public function driverLine(): ?string
    {
        return \App\Models\Setting::get('twilio_driver_line')
            ?: config('services.twilio_masking.driver_line');
    }

    /**
     * Resolve an inbound caller to the job's counterpart and the caller-ID the
     * callee should see (the line they'd use to reply). Returns null if the
     * caller isn't a known party on a current job.
     *
     * @return array{dial: string, caller_id: ?string, to: string, booking: Booking}|null
     */
    public function resolve(string $fromNumber): ?array
    {
        $from = $this->normalise($fromNumber);
        if (! $from) {
            return null;
        }

        // Any live/upcoming job in the window — whether the driver is an assigned
        // system user OR was typed into the manual "Driver for this job" form.
        // Terminal jobs never bridge: once a job is Completed (or Cancelled /
        // No-Show) the line goes dead both ways, so a driver can't reach the
        // customer after drop-off. Post-trip contact goes via the office.
        $terminal = [
            BookingStatus::Complete->value,
            BookingStatus::Cancelled->value,
            BookingStatus::NoShow->value,
        ];
        // Wide fetch, then filter each job by its OWN live window (pickup minus
        // the per-booking lead) and close time (drop-off plus the per-booking
        // grace) — so the office can shorten/lengthen the window per booking.
        //
        // When a caller is a party on MORE THAN ONE live job at once (e.g. two
        // pickups booked for the same minute), caller ID alone can't say which
        // they mean — so route to the one that's most ACTIVE (on board > arrived
        // > en route > accepted > allocated), then the soonest pickup. That gets
        // a driver working two same-time jobs onto the one that's actually
        // happening rather than an arbitrary DB order.
        $bookings = Booking::with(['customer', 'driver'])
            ->whereNotIn('status', $terminal)
            ->whereBetween('pickup_at', [now()->subHours(12), now()->addHours(12)])
            ->get()
            ->sortBy(fn (Booking $b) => [-$this->activeRank($b->status), $b->pickup_at->timestamp])
            ->values();

        // Remember a caller who IS on a job but is outside its live window, so we
        // can play a tailored "not yet / all done" message instead of the generic
        // one — but only if no OTHER job of theirs is currently connectable.
        $outOfWindow = null;

        foreach ($bookings as $booking) {
            // The number the office actually hands to this customer — the office
            // contact OVERRIDE wins (e.g. the caller named in the notes, "Amy"),
            // then the calendar contact, then the linked record. This is what the
            // driver's line DIALS to reach the customer. Matching only
            // customer->phone here meant an office-set contact number couldn't be
            // recognised, so that person couldn't ring the driver at all.
            // The number the driver's line DIALS is the CURRENT leg's party — for
            // a shared/multi-pickup job this follows the journey (the collected
            // passenger drops off the line, the next pickup goes live); for an
            // ordinary job it's just the customer.
            $customerDial = $this->normalise($booking->currentCustomerContactNumber());
            // Accept ANY legitimate customer number as "the customer" so both the
            // office-set contact and the original record still connect — plus every
            // pickup party's own number on a shared job.
            $partyNumbers = array_map(
                fn ($p) => $this->normalise($p['phone'] ?? null),
                $booking->pickupParties(),
            );
            $customerNumbers = array_values(array_filter(array_unique(array_merge([
                $this->normalise($booking->displayContact()),
                $this->normalise($booking->calendarField('Contact No')),
                $this->normalise($booking->customer?->phone),
            ], $partyNumbers))));
            // The driver's number: an allocated login driver's OWN number is the
            // source of truth (never the manual driver_details, which could be a
            // different person with the same first name); a job with no login
            // driver uses the manually-entered details.
            $driver = $this->normalise($booking->driverRealPhone());

            $isCustomer = $customerDial && $driver && in_array($from, $customerNumbers, true);
            $isDriver = $driver && $driver === $from && $customerDial;
            if (! $isCustomer && ! $isDriver) {
                // A party on this job, but the OTHER side has no number on it (e.g. a
                // cover job with no driver phone): it can't connect. Say so, tied to
                // the booking, instead of "unknown caller" (29 Nov 2026).
                if (in_array($from, $customerNumbers, true) && ! $driver) {
                    $outOfWindow ??= ['office' => true, 'reason' => 'no_driver_number', 'booking' => $booking];
                } elseif ($driver && $driver === $from && ! $customerDial) {
                    $outOfWindow ??= ['office' => true, 'reason' => 'no_customer_number', 'booking' => $booking];
                }

                continue; // caller isn't a party on this job
            }

            // On a SHARED (multi-pickup) job only the LIVE party's line connects: a
            // party whose pickup hasn't come up yet, or who's already aboard, is not
            // bridged to the driver — they're pointed at the office instead. This
            // never applies to an ordinary single-customer job, where every
            // recognised number (record / calendar / office override) is the same
            // person and must still connect.
            if ($isCustomer && $booking->hasMultiplePickupParties()) {
                $active = $booking->pickupParties()[$booking->activePickupIndex()] ?? null;
                $activeNumbers = [$this->normalise($active['phone'] ?? null)];
                if (($active['stop'] ?? null) === null) {
                    // The lead party — accept all of its aliases too.
                    $activeNumbers = array_merge($activeNumbers, [
                        $this->normalise($booking->displayContact()),
                        $this->normalise($booking->calendarField('Contact No')),
                        $this->normalise($booking->customer?->phone),
                    ]);
                }
                $activeNumbers = array_values(array_filter(array_unique($activeNumbers)));
                if (! in_array($from, $activeNumbers, true)) {
                    $outOfWindow ??= ['office' => true, 'reason' => 'not_live', 'booking' => $booking];

                    continue;
                }
            }

            // Inside this job's live window? (pickup − lead … drop-off + grace)
            $duration = (int) ($booking->meta['duration_minutes'] ?? 60);
            $closeAt = $booking->pickup_at->copy()->addMinutes($duration)
                ->addMinutes((int) round($booking->maskingGraceHours() * 60));

            if (! $booking->maskingWindowOpen()) {
                $outOfWindow ??= ['office' => true, 'reason' => 'too_early', 'booking' => $booking];

                continue;
            }
            if (now()->gt($closeAt)) {
                $outOfWindow ??= ['office' => true, 'reason' => 'closed', 'booking' => $booking];

                continue;
            }

            // Live → connect. Customer → driver, driver → customer.
            if ($isCustomer) {
                return ['dial' => $driver, 'caller_id' => $this->driverLine(), 'to' => 'driver', 'booking' => $booking];
            }

            return ['dial' => $customerDial, 'caller_id' => $this->customerLine(), 'to' => 'customer', 'booking' => $booking];
        }

        if ($outOfWindow) {
            return $outOfWindow;
        }

        return null;
    }

    /**
     * How "live" a status is, for choosing between concurrent jobs a caller is on
     * — the higher, the more the driver is actively working it right now.
     */
    private function activeRank(BookingStatus $status): int
    {
        return match ($status) {
            BookingStatus::Collected => 5,
            BookingStatus::Arrived => 4,
            BookingStatus::EnRoute => 3,
            BookingStatus::Accepted => 2,
            BookingStatus::Allocated => 1,
            default => 0,
        };
    }

    /**
     * Back-compat: just the counterpart's number for an inbound caller (voice
     * bridge). Prefer resolve() when the caller-ID line is needed.
     */
    public function counterpartFor(string $fromNumber): ?string
    {
        return $this->resolve($fromNumber)['dial'] ?? null;
    }

    /** TwiML to bridge the call to the counterpart, or a polite failure. */
    public function dialTwiml(array|string|null $resolved, ?string $from = null, ?string $to = null): string
    {
        // Accept either resolve()'s array or a bare number (legacy callers).
        $dial = is_array($resolved) ? ($resolved['dial'] ?? null) : $resolved;
        $callerId = is_array($resolved)
            ? ($resolved['caller_id'] ?? $this->fallbackCallerId())
            : $this->fallbackCallerId();

        if ($dial) {
            $to = htmlspecialchars($dial, ENT_XML1);
            $cid = htmlspecialchars((string) $callerId, ENT_XML1);

            return '<?xml version="1.0" encoding="UTF-8"?>'
                ."<Response><Dial callerId=\"{$cid}\">{$to}</Dial></Response>";
        }

        $say = htmlspecialchars($this->officeMessage(is_array($resolved) ? ($resolved['reason'] ?? null) : null), ENT_XML1);

        // Never a dead end (29 Nov 2026: an arriving passenger rang six times from a
        // phone that wasn't on the booking and only ever heard "could not connect").
        // Put the caller through to the office line, showing THEIR number so the
        // office can see who it is and call back.
        // The AI agent (when on) answers instantly, finds the booking and connects the
        // caller to the driver: better than an office phone nobody may pick up.
        if (config('cet.ai_voice.enabled') && config('cet.ai_voice.masked_handover', true) && filled(config('cet.webhook_secret'))) {
            $line = $this->normalise((string) $this->driverLine()) === $this->normalise((string) $to) ? 'masked-driver' : 'masked-customer';

            return '<?xml version="1.0" encoding="UTF-8"?><Response><Redirect method="POST">'
                .htmlspecialchars(route('webhooks.ai-voice', ['secret' => config('cet.webhook_secret'), 'via' => $line]), ENT_XML1)
                .'</Redirect></Response>';
        }

        $office = $this->normalise((string) config('cet.office_call_number'));
        if ($office) {
            $cid = $this->normalise((string) $from) ?: (string) $callerId;
            $lead = match (is_array($resolved) ? ($resolved['reason'] ?? null) : null) {
                'too_early' => 'Your driver isn\'t reachable on this line yet. It opens closer to your pickup time.',
                'closed' => 'This journey\'s line has now closed.',
                'not_live' => 'Your driver is with another pickup on this shared journey right now.',
                default => '',
            };
            $say = htmlspecialchars(trim('Thanks for calling Central Executive Transfers. '.$lead.' Putting you through to the office now.'), ENT_XML1);

            return '<?xml version="1.0" encoding="UTF-8"?>'
                .'<Response><Say>'.$say.'</Say><Dial callerId="'.htmlspecialchars($cid, ENT_XML1).'">'
                .htmlspecialchars($office, ENT_XML1).'</Dial></Response>';
        }

        return '<?xml version="1.0" encoding="UTF-8"?>'
            ."<Response><Say>{$say}</Say></Response>";
    }

    /**
     * The spoken/texted CET message when a call/text can't connect — tailored to
     * WHY: too early (before the line goes live), all done (after the job), or the
     * generic fallback for an unknown caller.
     */
    public function officeMessage(?string $reason = null): string
    {
        return match ($reason) {
            'too_early' => 'Thanks for calling Central Executive Transfers. Your driver isn\'t reachable on this line just yet — it opens closer to your pickup time. For anything urgent please call the office.',
            'closed' => 'Thanks for calling Central Executive Transfers. This journey\'s line has now closed. For anything further please call the office.',
            'no_driver_number', 'no_customer_number' => 'Thanks for calling Central Executive Transfers. We can\'t connect this call right now. Please call the office and we\'ll put you through.',
            'not_live' => 'Thanks for calling Central Executive Transfers. Your driver is with another pickup on this shared journey right now. For anything urgent please call the office.',
            default => 'Sorry, we could not connect your call. Please contact Central Executive Transfers directly.',
        };
    }

    /**
     * Forward an inbound SMS to the job's counterpart, from the counterpart's CET
     * line so a reply routes straight back. Returns false if the caller isn't on
     * a current job (the webhook then replies with a polite "contact the office").
     */
    /** Why the last forwardSms() failed on a matched job: 'foreign' / 'failed' / null. */
    public ?string $lastSmsFailure = null;

    public function forwardSms(string $fromNumber, string $body): bool
    {
        $this->lastSmsFailure = null;
        $resolved = $this->resolve($fromNumber);
        // Not on a job, or on a job that's outside its live window → don't bridge.
        if (! $resolved || empty($resolved['dial'])) {
            return false;
        }

        $sent = $this->sendSms($resolved['caller_id'], $resolved['dial'], $body);

        // Ping the directors that the driver and customer are texting on the masked
        // line — body-free (we never store or send the content; they open the
        // booking's transcript to read it). Best-effort: must never block the relay.
        if (! $sent && ! empty($resolved['booking'])) {
            // Matched to a live job but the text FAILED to send (e.g. to a non-UK number
            // the account can't text): say so plainly, tied to the booking (17 Dec 2026:
            // Zee's text to a US passenger showed only "not linked to a live job").
            $this->lastSmsFailure = \App\Support\Phone::isForeign($resolved['dial']) ? 'foreign' : 'failed';
            try {
                $b = $resolved['booking'];
                $ref = $b->external_reference ?: $b->reference;
                $to = ($resolved['to'] ?? '') === 'driver' ? 'the driver' : 'the passenger';
                app(\App\Services\Watchdog\AdminAlerts::class)->notifyDirectors('masked_message',
                    '📵 Text NOT delivered: '.$ref,
                    'A text on the masked line for '.$ref.' could not be sent to '.$to.(\App\Support\Phone::isForeign($resolved['dial']) ? ' (a non-UK number, which the line may not be able to text)' : '').'. Call them instead.',
                    'warning', $b, '#masked-messages');
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('masked-message notify failed', ['error' => $e->getMessage()]);
            }
        } elseif (! $sent || empty($resolved['booking'])) {
            // A text that couldn't be matched to a live job still gets a ping (no content).
            try {
                \App\Services\Telephony\MaskedActivity::notify(null, 'message');
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('masked-message notify failed', ['error' => $e->getMessage()]);
            }
        }
        if ($sent && ! empty($resolved['booking'])) {
            try {
                // $resolved['to'] is who the text is going TO; the SENDER is the other party.
                $sender = ($resolved['to'] ?? '') === 'driver' ? 'customer' : 'driver';
                $this->notifyDirectorsOfMessage($resolved['booking'], $sender);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('masked-message notify failed', ['error' => $e->getMessage()]);
            }
        }

        return $sent;
    }

    /**
     * Tell the directors a text passed over the masked line for this booking.
     * Body-free, deduped so a burst of texts doesn't spam (one ping per 20s).
     */
    private function notifyDirectorsOfMessage(Booking $booking, string $sender): void
    {
        $recent = \App\Models\WatchdogEvent::where('booking_id', $booking->id)
            ->where('event_type', 'masked_message')
            ->where('occurred_at', '>=', now()->subSeconds(20))
            ->exists();
        if ($recent) {
            return;
        }

        $ref = $booking->external_reference ?: $booking->reference;
        app(\App\Services\Watchdog\AdminAlerts::class)->notifyDirectors(
            'masked_message',
            '💬 Message on the masked line — '.$ref,
            'The '.$sender.' texted on '.$ref.'. Tap to read the conversation.',
            'info',
            $booking,
            '#masked-messages',
        );
    }

    /** An internal text TO a driver from the CET driver line (never to a customer). */
    public function textDriver(string $to, string $body): bool
    {
        return $this->sendSms($this->driverLine(), $to, $body);
    }

    private function sendSms(?string $from, string $to, string $body): bool
    {
        $sid = config('services.twilio.sid');
        if (blank($from) || blank($sid) || blank($body)) {
            return false;
        }

        try {
            Http::asForm()
                ->withBasicAuth((string) $sid, (string) config('services.twilio.token'))
                ->timeout(12)
                ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", [
                    'From' => $from,
                    'To' => $this->normalise($to),
                    'Body' => Str::limit($body, 1500, ''),
                ])->throw();

            return true;
        } catch (\Throwable $e) {
            Log::warning('Masking SMS forward failed', ['error' => $e->getMessage()]);

            return false;
        }
    }

    private function fallbackCallerId(): ?string
    {
        return $this->customerLine() ?? config('services.twilio_masking.proxy_number');
    }

    /**
     * Normalise any UK number to E.164 (+44…) so a stored number and the caller
     * ID Twilio presents compare equal AND the number is dialable. Handles the
     * real-world spread we see in imported/typed data: 07…, +44…, 44… (no plus),
     * 0044…, a stray trunk 0 after the country code (+44 (0)7…), and a bare
     * 10-digit mobile with the leading 0 dropped. A number we can't confidently
     * place is returned digits-only with a leading + rather than silently broken.
     */
    private function normalise(?string $number): ?string
    {
        if (blank($number)) {
            return null;
        }

        $n = preg_replace('/[^0-9+]/', '', $number);
        // Strip any '+' (even mid-string from bad formatting); rebuild cleanly.
        $hadPlus = Str::startsWith($n, '+');
        $digits = str_replace('+', '', $n);
        if ($digits === '') {
            return null;
        }

        // 00 international prefix → country code.
        if (Str::startsWith($digits, '00')) {
            $digits = substr($digits, 2);
            $hadPlus = true;
        }

        // Already carries the UK country code (with or without the +).
        if ($hadPlus || Str::startsWith($digits, '44')) {
            if (Str::startsWith($digits, '44')) {
                // Drop a trunk 0 written after the country code: 44(0)7… → 447…
                if (Str::startsWith($digits, '440')) {
                    $digits = '44'.substr($digits, 3);
                }

                return '+'.$digits;
            }

            return '+'.$digits; // some other +CC number (kept as given)
        }

        // UK local: 07… → +447…
        if (Str::startsWith($digits, '0')) {
            return '+44'.substr($digits, 1);
        }

        // Bare ten digits are read exactly as the rest of the system reads them
        // (Phone::wa): a US/Canada number without its +1 (2125550123 → +1…), never a
        // UK number (directors, 16 Dec 2026). One that can't be placed connects
        // nobody (null) rather than ringing a stranger.
        if (strlen($digits) === 10) {
            return \App\Support\Phone::storedE164($digits);
        }

        return '+'.$digits;
    }
}
