<?php

namespace App\Services\Watchdog;

use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\JobNudge;
use App\Models\User;
use App\Models\WatchdogEvent;
use App\Services\Push\WebPushService;

/**
 * Pushes watchdog escalations to the office (Abdi & Maj), honouring each
 * admin's notification preferences (per-event-type toggles + a critical-only
 * master switch). Every send is logged to watchdog_events for the alerts
 * feed, and cadence-limited sends are recorded in job_nudges (recipient_type
 * 'admin') so nothing repeats faster than intended.
 */
class AdminAlerts
{
    public function __construct(private readonly WebPushService $push) {}

    /**
     * Push an alert to every admin whose preferences allow it, at most once
     * per $repeatMinutes per (booking, type), stopping after $maxSends when
     * one is given. Returns true when a send happened.
     */
    public function send(
        Booking $booking,
        string $nudgeType,
        string $prefType,
        string $title,
        string $body,
        string $severity = 'warning',
        ?int $maxSends = 1,
        int $repeatMinutes = 30,
    ): bool {
        $previous = JobNudge::where('booking_id', $booking->id)
            ->where('nudge_type', $nudgeType)
            ->where('recipient_type', 'admin')
            ->orderByDesc('sent_at')
            ->get();

        if ($maxSends !== null && $previous->count() >= $maxSends) {
            return false;
        }
        if ($previous->isNotEmpty() && $previous->first()->sent_at->gt(now()->subMinutes($repeatMinutes))) {
            return false;
        }

        $this->broadcast($prefType, $title, $body, $severity, $booking);

        JobNudge::create([
            'booking_id' => $booking->id,
            'nudge_type' => $nudgeType,
            'recipient_type' => 'admin',
            'sent_at' => now(),
            'channel' => 'push',
            'created_at' => now(),
        ]);

        WatchdogEvent::log($nudgeType, $title, $severity, $booking);

        return true;
    }

    /**
     * One-shot alert straight from an event (no cadence bookkeeping) — used by
     * flows that already fire exactly once, e.g. a cancel tap or a calendar
     * import. The caller logs (or has logged) its own feed row.
     */
    public function notify(string $prefType, string $title, string $body, string $severity = 'info', ?Booking $booking = null): void
    {
        $this->broadcast($prefType, $title, $body, $severity, $booking);
    }

    /** As notify(), for an alert about a page rather than a job: tapping the push opens $url. */
    public function notifyLink(string $prefType, string $title, string $body, string $severity, string $url): void
    {
        $this->broadcast($prefType, $title, $body, $severity, null, $url);
    }

    /**
     * Like notify(), but ONLY to the directors (super-admins) — used for things
     * only they may see, e.g. activity on the masked line. Logs one feed row so
     * the alert still appears in the control tower.
     */
    public function notifyDirectors(string $prefType, string $title, string $body, string $severity = 'info', ?Booking $booking = null, ?string $fragment = null): void
    {
        WatchdogEvent::log($prefType, $title, $severity, $booking);

        // A fragment (e.g. #masked-messages) takes the click straight to the right
        // section of the booking page.
        $url = $booking ? route('bookings.show', $booking).($fragment ?? '') : route('dashboard');

        User::where('role', UserRole::Admin->value)->where('is_active', true)
            ->where('is_super_admin', true)->get()
            ->filter(fn (User $admin) => $admin->wantsAlert($prefType, $severity))
            // Held by hand ("hold my alerts") = no push. Otherwise ALWAYS a normal push,
            // even mid-job or with the app open — directors, 17 Nov 2026: both were
            // driving, so a paid web booking reached nobody's phone. Never again.
            ->reject(fn (User $admin) => $admin->alertsHeld())
            ->each(fn (User $admin) => $this->push->sendToUser($admin, $title, $body, [
                'url' => $url,
                'tag' => 'alert-'.$prefType.'-'.($booking?->id ?? 'general'),
            ]));
    }

    private function broadcast(string $prefType, string $title, string $body, string $severity, ?Booking $booking, ?string $url = null): void
    {
        $url = $booking ? route('bookings.show', $booking) : ($url ?? route('dashboard'));

        User::where('role', UserRole::Admin->value)->where('is_active', true)->get()
            ->filter(fn (User $admin) => $admin->wantsAlert($prefType, $severity))
            // Every active admin gets the push as normal, on a job or not (directors'
            // choice, 17 Nov 2026). Only a manual "hold my alerts" mutes it. (The
            // emergency CALL is separate and routes around a busy driver on its own.)
            // Held by hand ("hold my alerts") = no push. Otherwise ALWAYS a normal push,
            // even mid-job or with the app open — directors, 17 Nov 2026: both were
            // driving, so a paid web booking reached nobody's phone. Never again.
            ->reject(fn (User $admin) => $admin->alertsHeld())
            ->each(fn (User $admin) => $this->push->sendToUser($admin, $title, $body, [
                'url' => $url,
                'tag' => 'alert-'.$prefType.'-'.($booking?->id ?? 'general'),
            ]));
    }
}
