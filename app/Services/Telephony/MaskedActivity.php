<?php

namespace App\Services\Telephony;

use App\Models\Booking;
use App\Models\WatchdogEvent;
use App\Services\Watchdog\AdminAlerts;

/**
 * One place that tells the directors a call or text happened on a masked line
 * (directors, 24 Nov 2026: "notify me if there's a call or message"). Never carries
 * the content. Deduped per booking + kind for 20 seconds so retries don't spam.
 */
class MaskedActivity
{
    public static function notify(?Booking $booking, string $kind, ?string $reason = null, ?string $from = null): void
    {
        // A recognised call that could NOT connect: tell the office which booking and
        // why, so they ring the caller back (29 Nov 2026: six unconnected calls showed
        // only "Call on a masked line").
        $why = [
            'no_driver_number' => 'the driver on this job has no phone number saved',
            'no_customer_number' => 'the customer has no phone number on this job',
            'too_early' => 'the line isn\'t open yet for this pickup',
            'closed' => 'this job\'s line has closed',
            'not_live' => 'another pickup on this shared job is live',
        ][$reason ?? ''] ?? null;
        $flag = $kind === 'message' ? 'masked_message' : 'masked_call';
        $recent = WatchdogEvent::where('event_type', $flag)
            ->where('booking_id', $booking?->id)
            ->where('occurred_at', '>=', now()->subSeconds(20))
            ->exists();
        if ($recent) {
            return;
        }
        $tail = $from ? substr(preg_replace('/\D/', '', $from), -3) : '';
        if ($booking && $why && $kind !== 'message') {
            $ref = $booking->external_reference ?: $booking->reference;
            app(AdminAlerts::class)->notifyDirectors($flag, '📵 Call NOT connected: '.$ref,
                'A call on '.$ref.' couldn\'t reach the driver/customer: '.$why.'. It was put through to the office line instead. If it was missed, call them back.',
                'warning', $booking, '#masked-messages');

            return;
        }
        if ($booking) {
            $ref = $booking->external_reference ?: $booking->reference;
            [$title, $body] = $kind === 'message'
                ? ['💬 Message on the masked line — '.$ref, 'A text on '.$ref.'. Tap to read the conversation.']
                : ['📞 Call on the masked line — '.$ref, 'A call on '.$ref.'.'];
        } else {
            [$title, $body] = $kind === 'message'
                ? ['💬 Text on a masked line', 'Someone texted a masked number but it isn’t linked to a live job right now.']
                : ['📞 Call on a masked line (not connected)', 'Someone rang a masked number'.($tail !== '' ? ' from a number ending '.$tail : '').' that isn’t on any live job (often a passenger ringing from their own phone), so it was put through to the office line. If it was missed, call them back.'];
        }
        app(AdminAlerts::class)->notifyDirectors($flag, $title, $body, 'info', $booking, $booking ? '#masked-messages' : null);
    }
}
