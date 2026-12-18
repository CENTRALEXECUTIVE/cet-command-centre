<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\JobNudge;
use App\Models\User;
use App\Models\WatchdogEvent;
use App\Services\BookingStatusService;
use App\Services\Watchdog\StatusWatchdog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Directors, 18 Dec 2026: one urgent alert for an unpaid web booking, cleared the moment it's paid; every alert taps through. */
class UnpaidAlertsClearOnPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_unpaid_card_booking_gets_no_repeat_urgent_alerts(): void
    {
        Carbon::setTestNow('2026-12-01 14:00:00');
        User::factory()->admin()->create(['is_super_admin' => true]);
        $b = Booking::factory()->create(['source' => 'web', 'status' => BookingStatus::Pending, 'payment_method' => 'card',
            'payment_status' => 'pending', 'pickup_at' => now()->addDays(3), 'created_at' => now()]);
        foreach ([3, 3, 3] as $m) {
            Carbon::setTestNow(now()->addMinutes($m));
            app(StatusWatchdog::class)->run();
        }
        $this->assertSame(0, JobNudge::where('booking_id', $b->id)->where('nudge_type', 'new_booking_repeat')->count());
    }

    public function test_paying_clears_the_red_awaiting_payment_alerts_only(): void
    {
        $b = Booking::factory()->create(['source' => 'web', 'payment_method' => 'card', 'quoted_price' => 105, 'final_price' => 105]);
        $red = WatchdogEvent::log('web_booking', '🔔 New web booking — Sam', 'critical', $b);
        $remind = WatchdogEvent::log('unpaid_24h', '💳 Unpaid booking within 24h — Sam', 'warning', $b);
        $other = WatchdogEvent::log('driver_declined', 'Driver declined', 'critical', $b);

        $b->markFarePaid('cs_new', 105, 'chauffeurs');
        app(BookingStatusService::class)->onFarePaid($b->fresh());

        $this->assertNotNull($red->fresh()->acknowledged_at);
        $this->assertNotNull($remind->fresh()->acknowledged_at);
        $this->assertNull($other->fresh()->acknowledged_at, 'other alerts on the job stay');
    }

    public function test_alerts_without_a_job_link_to_their_page(): void
    {
        $admin = User::factory()->admin()->create();
        WatchdogEvent::log('invoice_overdue', '🧾 Invoice overdue — JELD-WEN', 'warning');
        $json = $this->actingAs($admin)->getJson(route('alerts.feed'))->json('events');
        $this->assertStringContainsString('/invoices?show=overdue', $json[0]['url']);
    }
}
