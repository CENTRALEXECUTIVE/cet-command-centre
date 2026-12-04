<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\JobNudge;
use App\Models\User;
use App\Models\WatchdogEvent;
use App\Services\Push\WebPushService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Customer change / cancel requests on a booking already made (My Account or the
 * phone agent). Directors, 4 Dec 2026: "We MUST get notified. Never missed."
 *
 * - Every request is stored on the booking (meta customer_requests) and shown as a
 *   red banner on the booking page until an admin taps "Handled".
 * - It pushes to EVERY active admin, ignoring alert preferences and "hold my alerts",
 *   emails the office, and logs a critical feed row.
 * - While it's open, the watchdog re-pushes every REPEAT_MINUTES until handled.
 * Nothing on the booking is changed automatically.
 */
class CustomerRequests
{
    public const REPEAT_MINUTES = 10;

    public function __construct(private readonly WebPushService $push) {}

    /** @return array<string, mixed> the stored request */
    public function record(Booking $booking, string $type, ?string $message, string $via, ?string $contact = null): array
    {
        $type = $type === 'cancel' ? 'cancel' : 'change';
        $request = array_filter([
            'id' => (string) Str::uuid(),
            'type' => $type,
            'message' => filled($message) ? mb_substr(trim($message), 0, 1000) : null,
            'via' => $via,
            'contact' => $contact,
            'at' => now()->toIso8601String(),
        ], fn ($v) => $v !== null);

        $meta = $booking->meta ?? [];
        $meta['customer_requests'] = array_merge($meta['customer_requests'] ?? [], [$request]);
        $booking->forceFill(['meta' => $meta])->save();

        [$title, $body] = $this->wording($booking, $request, false);
        WatchdogEvent::log('customer_request', $title, 'critical', $booking, null, $body);
        $this->pushAll($booking, $title, $body);
        $this->stamp($booking);

        if ($ops = config('cet.ops_email')) {
            try {
                Mail::to($ops)->send(new \App\Mail\CustomerRequestMail($booking, $type, $request['message'] ?? null));
            } catch (\Throwable $e) {
                Log::warning('[CustomerRequest] office email failed: '.$e->getMessage());
            }
        }

        return $request;
    }

    /**
     * The customer reopened their booking and changed it (My Account → Edit). Nothing
     * changes on the booking: the proposal waits for the office ("Review & apply" opens
     * the office Edit form with these values filled in).
     *
     * @param  array<string, mixed>  $values  office-form field => new value (changed fields only)
     * @param  array<int, array{label:string, from:string, to:string}>  $diff
     */
    public function proposeEdit(Booking $booking, array $values, array $diff, ?string $note, ?float $estimate, ?float $was): array
    {
        $meta = $booking->meta ?? [];
        $meta['proposed_change'] = array_filter([
            'values' => $values,
            'diff' => $diff,
            'note' => filled($note) ? mb_substr(trim($note), 0, 1000) : null,
            'estimate' => $estimate,
            'was' => $was,
            'at' => now()->toIso8601String(),
        ], fn ($v) => $v !== null);
        $booking->forceFill(['meta' => $meta])->save();

        $summary = collect($diff)->map(fn ($d) => $d['label'].': '.$d['from'].' → '.$d['to'])->implode('; ');
        if ($estimate !== null) {
            $summary .= '; price estimate £'.number_format($estimate, 2).($was !== null ? ' (was £'.number_format($was, 2).')' : '');
        }
        if (filled($note)) {
            $summary .= '. Note: '.trim($note);
        }

        return $this->record($booking->fresh(), 'change', 'Edited the booking: '.$summary, 'account-edit');
    }

    /** The customer's proposed edit waiting for the office, if any. */
    public function proposal(Booking $booking): ?array
    {
        return ! empty($booking->meta['proposed_change']) && $this->open($booking) ? $booking->meta['proposed_change'] : null;
    }

    /** Requests nobody has marked handled yet. */
    public function open(Booking $booking): array
    {
        return array_values(array_filter($booking->meta['customer_requests'] ?? [],
            fn ($r) => empty($r['handled_at'])));
    }

    public function markHandled(Booking $booking, User $by): int
    {
        $meta = $booking->meta ?? [];
        $n = 0;
        foreach ($meta['customer_requests'] ?? [] as $i => $r) {
            if (empty($r['handled_at'])) {
                $meta['customer_requests'][$i]['handled_at'] = now()->toIso8601String();
                $meta['customer_requests'][$i]['handled_by'] = $by->name;
                $n++;
            }
        }
        if ($n || isset($meta['proposed_change'])) {
            unset($meta['proposed_change']);
            $booking->forceFill(['meta' => $meta])->save();
            WatchdogEvent::where('booking_id', $booking->id)->where('event_type', 'customer_request')
                ->whereNull('acknowledged_at')->update(['acknowledged_at' => now()]);
        }

        return $n;
    }

    /** Watchdog: re-push every open request every REPEAT_MINUTES until handled. */
    public function remindOpen(): int
    {
        $sent = 0;
        Booking::where('meta', 'like', '%customer_requests%')
            ->where('pickup_at', '>=', now()->subHours(12))
            ->get()
            ->each(function (Booking $b) use (&$sent) {
                $open = $this->open($b);
                if (! $open) {
                    return;
                }
                // A cancel request on a booking that's now cancelled is done.
                if ($b->status === BookingStatus::Cancelled && collect($open)->every(fn ($r) => $r['type'] === 'cancel')) {
                    return;
                }
                $last = JobNudge::where('booking_id', $b->id)->where('nudge_type', 'customer_request')
                    ->where('recipient_type', 'admin')->max('sent_at');
                if ($last && \Illuminate\Support\Carbon::parse($last)->gt(now()->subMinutes(self::REPEAT_MINUTES))) {
                    return;
                }
                [$title, $body] = $this->wording($b, end($open), true);
                $this->pushAll($b, $title, $body);
                $this->stamp($b);
                $sent++;
            });

        return $sent;
    }

    private function wording(Booking $b, array $r, bool $reminder): array
    {
        $what = $r['type'] === 'cancel' ? 'CANCELLATION' : 'CHANGE';
        $ref = $b->external_reference ?: $b->reference;
        $when = $b->pickup_at?->copy()->timezone(config('app.timezone'))->format('D j M H:i');
        $who = $b->customer?->name ?? 'A customer';
        $via = ($r['via'] ?? '') === 'phone' ? ' by phone' : '';
        $title = ($r['via'] ?? '') === 'account-edit'
            ? ($reminder ? '⏰ Still open — ' : '✏️ ').'Customer EDITED their booking: '.$ref
            : ($reminder ? '⏰ Still open — ' : '✏️ ').'Customer '.$what.' request'.$via.': '.$ref;
        $body = $who.' ('.$when.')'.(filled($r['message'] ?? null) ? ': "'.$r['message'].'"' : '')
            .($reminder ? ' — tap Handled (or Apply) on the booking to stop these.' : '. Nothing has changed yet: open the booking.');

        return [$title, $body];
    }

    /** Every active admin, regardless of preferences or a manual hold. */
    private function pushAll(Booking $b, string $title, string $body): void
    {
        $url = route('bookings.show', $b).'#customer-requests';
        User::where('role', UserRole::Admin->value)->where('is_active', true)->get()
            ->each(function (User $admin) use ($title, $body, $url, $b) {
                try {
                    $this->push->sendToUser($admin, $title, $body, ['url' => $url, 'tag' => 'customer-request-'.$b->id]);
                } catch (\Throwable $e) {
                    Log::warning('[CustomerRequest] push failed: '.$e->getMessage());
                }
            });
    }

    private function stamp(Booking $b): void
    {
        JobNudge::create(['booking_id' => $b->id, 'nudge_type' => 'customer_request', 'recipient_type' => 'admin',
            'sent_at' => now(), 'channel' => 'push']);
    }
}
