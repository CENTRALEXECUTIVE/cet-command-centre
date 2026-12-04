<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\JobNudge;
use App\Models\User;
use App\Models\WatchdogEvent;
use App\Services\CustomerRequests;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CustomerRequestAlertsTest extends TestCase
{
    use RefreshDatabase;

    private function booking(): Booking
    {
        $c = Customer::create(['name' => 'Claire Green', 'email' => 'claire@example.com']);

        return Booking::factory()->create(['customer_id' => $c->id, 'pickup_at' => now()->addDays(3)]);
    }

    public function test_my_account_request_is_critical_shown_and_repeats_until_handled(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true,
            'notification_preferences' => ['critical_only' => true, 'web_booking' => false]]);
        $b = $this->booking();

        $this->withSession([\App\Http\Controllers\Widget\CustomerAccountController::SESSION_KEY => $b->customer_id])
            ->post(route('widget.account.request', $b), ['type' => 'change', 'message' => 'Add a stop at the Radisson'])
            ->assertRedirect();

        $b->refresh();
        $this->assertCount(1, app(CustomerRequests::class)->open($b));
        $this->assertTrue(WatchdogEvent::where('event_type', 'customer_request')->where('severity', 'critical')->exists());
        Mail::assertSent(\App\Mail\CustomerRequestMail::class);

        $this->actingAs($admin)->get(route('bookings.show', $b))
            ->assertSee('CUSTOMER REQUEST: NOT HANDLED YET')->assertSee('Add a stop at the Radisson');

        // Not again within 10 minutes, then again after.
        $svc = app(CustomerRequests::class);
        $this->assertSame(0, $svc->remindOpen());
        $this->travel(11)->minutes();
        $this->assertSame(1, $svc->remindOpen());
        $this->assertSame(2, JobNudge::where('booking_id', $b->id)->where('nudge_type', 'customer_request')->count());

        $this->actingAs($admin)->post(route('bookings.customer-requests.handled', $b))->assertRedirect();
        $b->refresh();
        $this->assertCount(0, $svc->open($b));
        $this->travel(30)->minutes();
        $this->assertSame(0, $svc->remindOpen());
        $this->actingAs($admin)->get(route('bookings.show', $b))->assertDontSee('NOT HANDLED YET');
    }
}
