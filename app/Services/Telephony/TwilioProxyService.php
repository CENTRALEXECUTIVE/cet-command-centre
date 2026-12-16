<?php

namespace App\Services\Telephony;

use App\Models\Booking;
use App\Models\ProxyEvent;
use App\Models\ProxySession;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Twilio Proxy number masking. One session per dispatched booking links two
 * participants — the customer and the assigned driver — through temporary
 * masked numbers from a small UK pool. Neither party ever sees the other's
 * real number; the mask dies 4 hours after the expected drop-off (and
 * immediately on complete/cancel/reassign).
 *
 * Uses Twilio's REST API directly via the HTTP client (same pattern as
 * WhatsAppService) — deliberately NO SDK dependency, so a deploy needs no
 * composer step. A silent no-op until TWILIO_PROXY_SERVICE_SID (plus the
 * existing SID/token) is set in .env, so nothing breaks before go-live.
 *
 * IMPORTANT: opening/closing a mask must never block dispatch — every Twilio
 * failure is caught, logged and audited, and the booking flow continues.
 */
class TwilioProxyService
{
    private const BASE = 'https://proxy.twilio.com/v1';

    /** Mask lifetime beyond the expected drop-off. */
    private const GRACE_HOURS = 4;

    /** How long the mask lingers after the passenger is on board (POB). */
    public const POB_GRACE_MINUTES = 30;

    public function configured(): bool
    {
        return filled(config('services.twilio.sid'))
            && filled(config('services.twilio.token'))
            && filled(config('services.twilio.proxy_service_sid'));
    }

    /**
     * Open (or refresh) the masked session for a booking's assigned driver.
     * Reuses an existing open session for the same driver; a session held by
     * a PREVIOUS driver is closed first so they lose contact immediately.
     */
    public function openSession(Booking $booking, User $driver): ?ProxySession
    {
        // An admin who drives their own job (Abdi / Maj) is already allowed to
        // see the customer's real number, so there's nothing to mask — skip the
        // session entirely and save a Twilio credit. Masking is only for
        // non-admin (cover / third-party) drivers. The office can also turn
        // masking off for a specific job (e.g. a return leg where both sides
        // already have each other's number).
        if ($driver->isAdmin() || $booking->maskingDisabled()) {
            return null;
        }

        // The EFFECTIVE customer contact — the office override (e.g. the caller
        // named in the notes) wins over the linked record, so the masked session
        // is opened for the person who will actually call, not a stale number. On
        // a shared/multi-pickup job this is the CURRENT leg's party, so the mask
        // follows the journey (syncCustomerParticipant re-opens it when the leg
        // changes, since Twilio Proxy participants can't be swapped in place).
        $customerPhone = $booking->currentCustomerContactNumber();
        if (! $this->configured() || blank($customerPhone) || blank($driver->phone)) {
            return null;
        }

        $existing = $booking->proxySessions()->open()->latest('opened_at')->first();
        if ($existing) {
            if ($existing->driver_id === $driver->id) {
                return $existing; // already masked for this driver
            }
            $this->closeSession($booking, 'driver reassigned');
        }

        $closesAt = $this->closesAtFor($booking);

        try {
            $session = $this->twilio()->post($this->url('/Sessions'), [
                'UniqueName' => 'CET-'.$booking->reference.'-'.now()->format('YmdHis'),
                'DateExpiry' => $closesAt->copy()->utc()->toIso8601String(),
                'Mode' => 'voice-and-message',
            ])->throw()->json();

            $customer = $this->twilio()->post($this->url("/Sessions/{$session['sid']}/Participants"), [
                'Identifier' => $this->normalise($customerPhone),
                'FriendlyName' => 'Customer',
            ])->throw()->json();

            $driverPart = $this->twilio()->post($this->url("/Sessions/{$session['sid']}/Participants"), [
                'Identifier' => $this->normalise($driver->phone),
                'FriendlyName' => 'Driver',
            ])->throw()->json();
        } catch (\Throwable $e) {
            Log::warning('Twilio Proxy open failed', ['booking' => $booking->reference, 'error' => $e->getMessage()]);
            $this->audit(null, $booking, 'open_failed', ['error' => $e->getMessage()]);

            return null;
        }

        $row = $booking->proxySessions()->create([
            'twilio_session_sid' => $session['sid'],
            'customer_participant_sid' => $customer['sid'] ?? null,
            'driver_participant_sid' => $driverPart['sid'] ?? null,
            'driver_id' => $driver->id,
            // proxy_identifier = the number THAT participant dials/sees.
            'masked_number' => $driverPart['proxy_identifier'] ?? null,
            'customer_masked_number' => $customer['proxy_identifier'] ?? null,
            'status' => 'open',
            'opened_at' => now(),
            'closes_at' => $closesAt,
        ]);

        // Remember which party this mask is pinned to, so a leg change (multi-
        // pickup) knows when it must re-open onto the next customer.
        $booking->forceFill(['meta' => array_merge($booking->meta ?? [], [
            'proxy_active_phone' => $this->normalise($customerPhone),
        ])])->save();

        $this->audit($row, $booking, 'session_opened', [
            'driver' => $driver->name,
            'closes_at' => $closesAt->toDateTimeString(),
        ]);

        return $row;
    }

    /**
     * Re-point an open mask at the CURRENT leg's customer on a shared/multi-pickup
     * job — call it when a pickup is collected so a passenger who's now aboard
     * drops off the line and the next pickup goes live. Twilio Proxy participants
     * can't be swapped in place, so this closes the session and opens a fresh one
     * on the new party (the driver's job screen then shows the new masked number).
     * A no-op when the mask already points at the right party. Best-effort: every
     * failure is caught upstream so it never blocks the driver's status update.
     */
    public function syncCustomerParticipant(Booking $booking): void
    {
        if (! $this->configured()) {
            return;
        }
        $session = $booking->proxySessions()->open()->latest('opened_at')->first();
        if (! $session) {
            return; // nothing open to move
        }

        $driver = $booking->driver;
        if (! $driver) {
            return;
        }

        $want = $this->normalise((string) $booking->currentCustomerContactNumber());
        $have = $this->normalise((string) ($booking->meta['proxy_active_phone'] ?? ''));
        if (blank($want) || $want === $have) {
            return; // already masking the right party
        }

        $this->closeSession($booking, 'pickup collected — moving to next party');
        $this->openSession($booking->fresh(), $driver);
    }

    /** Close the booking's open mask (job done/cancelled/reassigned/expired). */
    public function closeSession(Booking $booking, string $reason = 'closed'): void
    {
        $booking->proxySessions()->open()->get()
            ->each(fn (ProxySession $s) => $this->close($s, $reason));
    }

    /**
     * Bring an open session's expiry forward to a few minutes from now — used
     * at POB, where the passenger is in the car but might still need the line
     * briefly (a bag left behind, a follow-up call). Updates our closes_at so
     * the 5-minute sweep closes it, AND pushes the new DateExpiry to Twilio so
     * the mask still dies on time even if the sweep doesn't run.
     */
    public function closeAfterMinutes(Booking $booking, int $minutes): void
    {
        $at = now()->addMinutes($minutes);

        $booking->proxySessions()->open()->get()->each(function (ProxySession $s) use ($at) {
            // Never push the expiry OUT — only pull it in. If a session is
            // already set to die sooner, leave it.
            if ($s->closes_at && $s->closes_at->lte($at)) {
                return;
            }

            if ($this->configured() && $s->twilio_session_sid) {
                try {
                    $this->twilio()->post($this->url("/Sessions/{$s->twilio_session_sid}"), [
                        'DateExpiry' => $at->copy()->utc()->toIso8601String(),
                    ])->throw();
                } catch (\Throwable $e) {
                    Log::warning('Twilio Proxy re-expiry failed', ['sid' => $s->twilio_session_sid, 'error' => $e->getMessage()]);
                }
            }

            $s->forceFill(['closes_at' => $at])->save();
            $this->audit($s, $s->booking, 'expiry_shortened', ['closes_at' => $at->toDateTimeString()]);
        });
    }

    /** Swap the mask to a new driver — the old driver loses contact now. */
    public function reassignDriver(Booking $booking, User $newDriver): ?ProxySession
    {
        $this->closeSession($booking, 'driver reassigned');

        return $this->openSession($booking, $newDriver);
    }

    /**
     * The customer contact number changed (e.g. the office set it to the caller
     * named in the notes). Reopen any LIVE masked session so the new number
     * becomes the masked party — the old session was tied to the old number.
     * No-op when Proxy isn't configured, there's no open session, or no live
     * login driver (a manual/switchboard job needs nothing — its bridge reads
     * the contact live on every call).
     */
    public function refreshCustomerContact(Booking $booking): void
    {
        if (! $this->configured()) {
            return;
        }
        $open = $booking->proxySessions()->open()->latest('opened_at')->first();
        $driver = $booking->driver;
        if (! $open || ! $driver) {
            return;
        }
        $this->closeSession($booking, 'contact number changed');
        $this->openSession($booking->fresh(), $driver);
    }

    /** Safety net: close every session past its closes_at. Returns count. */
    public function closeExpired(): int
    {
        $due = ProxySession::open()->where('closes_at', '<=', now())->with('booking')->get();

        foreach ($due as $session) {
            $this->close($session, 'expired');
        }

        return $due->count();
    }

    private function close(ProxySession $session, string $reason): void
    {
        if ($this->configured() && $session->twilio_session_sid) {
            try {
                $this->twilio()->post($this->url("/Sessions/{$session->twilio_session_sid}"), [
                    'Status' => 'closed',
                ])->throw();
            } catch (\Throwable $e) {
                // Log but still mark closed locally — the DateExpiry on the
                // Twilio side guarantees the mask dies regardless.
                Log::warning('Twilio Proxy close failed', ['sid' => $session->twilio_session_sid, 'error' => $e->getMessage()]);
            }
        }

        $session->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        $this->audit($session, $session->booking, 'session_closed', ['reason' => $reason]);
    }

    /** Record a Twilio callback (call/message/out-of-session) for the audit trail. */
    public function recordWebhookEvent(array $payload): ProxyEvent
    {
        $sid = $payload['interactionSessionSid'] ?? $payload['sessionSid'] ?? $payload['SessionSid'] ?? null;
        $session = $sid ? ProxySession::where('twilio_session_sid', $sid)->first() : null;

        $event = ProxyEvent::create([
            'proxy_session_id' => $session?->id,
            'booking_id' => $session?->booking_id,
            'event_type' => $payload['interactionType'] ?? $payload['CallStatus'] ?? 'callback',
            'payload' => $this->scrub($payload),
            'occurred_at' => now(),
        ]);

        // Ping the directors that the driver and customer are communicating on the
        // masked line — a text OR a call — WITHOUT the content (bodies/recordings
        // are never stored or sent). Best-effort: a notification hiccup must never
        // fail the webhook.
        try {
            $this->notifyCommunicationActivity($event, $payload);
        } catch (\Throwable $e) {
            Log::warning('masked-comms notify failed', ['error' => $e->getMessage()]);
        }

        return $event;
    }

    /**
     * Tell the directors a text passed over the masked line for this booking.
     * Fires only on a message interaction tied to a booking, deduped so Twilio
     * retries of the same callback don't double-ping. No message body is included.
     */
    private function notifyCommunicationActivity(ProxyEvent $event, array $payload): void
    {
        $type = strtolower((string) ($payload['interactionType'] ?? ''));
        $inbound = strtolower((string) ($payload['inboundResourceType'] ?? ''));
        $isMessage = str_contains($type, 'message') || in_array($inbound, ['sms', 'message'], true);
        $isCall = str_contains($type, 'voice') || str_contains($type, 'call')
            || in_array($inbound, ['voice', 'call'], true)
            || filled($payload['CallStatus'] ?? null);

        if (! $isMessage && ! $isCall) {
            return;
        }
        // Not tied to a booking (e.g. out-of-session contact): still tell the directors.
        if (! $event->booking_id) {
            MaskedActivity::notify(null, $isMessage ? 'message' : 'call');

            return;
        }
        // A text takes priority if an interaction somehow flags both.
        $kind = $isMessage ? 'message' : 'call';

        // Dedup per kind: skip if we already pinged for this booking+kind in the
        // last 20s (guards Twilio re-deliveries of the same interaction).
        $flag = 'masked_'.$kind;
        $recent = \App\Models\WatchdogEvent::where('booking_id', $event->booking_id)
            ->where('event_type', $flag)
            ->where('occurred_at', '>=', now()->subSeconds(20))
            ->exists();
        if ($recent) {
            return;
        }

        $booking = $event->booking ?: Booking::find($event->booking_id);
        if (! $booking) {
            return;
        }

        $ref = $booking->external_reference ?: $booking->reference;
        [$title, $body, $fragment] = $isMessage
            ? ['💬 Message on the masked line — '.$ref, 'The driver and customer are texting on '.$ref.'. Tap to read the conversation.', '#masked-messages']
            : ['📞 Call on the masked line — '.$ref, 'The driver and customer are on a call on '.$ref.'.', '#masked-messages'];

        app(\App\Services\Watchdog\AdminAlerts::class)->notifyDirectors(
            $flag,
            $title,
            $body,
            'info',
            $booking,
            $fragment,
        );
    }

    /** The mask outlives the job by 4h past the expected drop-off. */
    public function closesAtFor(Booking $booking): \Illuminate\Support\Carbon
    {
        $duration = (int) ($booking->meta['duration_minutes'] ?? 60);

        return $booking->pickup_at->copy()->addMinutes($duration)->addMinutes((int) round($booking->maskingGraceHours() * 60));
    }

    /**
     * Safety net: open the masked line for any live allocated/accepted job that
     * somehow has no open session yet (e.g. a Twilio hiccup at allocation). The
     * line is live from allocation, so there's no time gate here — this just
     * heals gaps. Silent no-op when Proxy isn't configured.
     */
    public function openDueSessions(): int
    {
        if (! $this->configured()) {
            return 0;
        }

        $opened = 0;
        Booking::with('driver')
            ->whereNotNull('driver_id')
            ->whereIn('status', [
                \App\Enums\BookingStatus::Allocated->value,
                \App\Enums\BookingStatus::Accepted->value,
            ])
            ->whereBetween('pickup_at', [now()->subHours(6), now()->addHours(48)])
            ->get()
            ->each(function (Booking $booking) use (&$opened) {
                if (! $booking->driver || $booking->proxySessions()->open()->exists()) {
                    return;
                }
                if ($this->openSession($booking, $booking->driver)) {
                    $opened++;
                }
            });

        return $opened;
    }

    private function twilio(): \Illuminate\Http\Client\PendingRequest
    {
        return Http::asForm()
            ->withBasicAuth((string) config('services.twilio.sid'), (string) config('services.twilio.token'))
            ->timeout(12);
    }

    private function url(string $path): string
    {
        return self::BASE.'/Services/'.config('services.twilio.proxy_service_sid').$path;
    }

    private function normalise(string $number): string
    {
        // Read the number exactly as the rest of the system does (E.164, any
        // country): "+44 (0)7…", a bare 7700900123 or 2125550123 all reach the
        // same person the booking page shows.
        if ($e164 = \App\Support\Phone::storedE164($number)) {
            return $e164;
        }
        $n = preg_replace('/[^\d+]/', '', $number);

        return str_starts_with($n, '0') ? '+44'.substr($n, 1) : $n;
    }

    private function audit(?ProxySession $session, ?Booking $booking, string $type, array $payload = []): void
    {
        try {
            ProxyEvent::create([
                'proxy_session_id' => $session?->id,
                'booking_id' => $booking?->id,
                'event_type' => $type,
                'payload' => $payload,
                'occurred_at' => now(),
            ]);
        } catch (\Throwable) {
            // Audit must never break the booking flow (e.g. pre-migration).
        }
    }

    /** Keep message bodies out of the audit log — metadata only (GDPR). */
    private function scrub(array $payload): array
    {
        unset($payload['Body'], $payload['body'], $payload['interactionData']);

        return $payload;
    }
}
