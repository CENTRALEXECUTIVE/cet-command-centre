<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\User;
use App\Models\WatchdogEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Directors, 17 Dec 2026: "How do I know if Zee declined it or already had it off?"
 * The driver's screen reports what the phone says about location; the office sees
 * it on the booking page and dispatch board and is alerted when it's declined/off.
 */
class DriverLocationStateTest extends TestCase
{
    use RefreshDatabase;

    private function job(?User $driver = null): Booking
    {
        $driver ??= User::factory()->driver()->create(['name' => 'Zee']);

        return Booking::factory()->create([
            'driver_id' => $driver->id, 'status' => BookingStatus::Accepted->value, 'pickup_at' => now()->addHours(3),
        ]);
    }

    public function test_the_link_reports_declined_and_the_office_is_told_it_cant_be_re_asked(): void
    {
        $b = $this->job();

        $this->postJson(route('driver.link.loc-state', $b->driverLinkToken()), ['state' => 'denied'])->assertOk();

        $this->assertSame('denied', $b->fresh()->meta['loc_state']['state']);
        $e = WatchdogEvent::where('booking_id', $b->id)->where('event_type', 'location_blocked')->first();
        $this->assertNotNull($e);
        $this->assertStringContainsString('Zee has declined location', $e->title);
        $this->assertStringContainsString("can't ask again", $b->fresh()->locationStateLabel());
    }

    public function test_phone_location_off_is_told_apart_from_declined(): void
    {
        $b = $this->job();
        $this->postJson(route('driver.link.loc-state', $b->driverLinkToken()), ['state' => 'off'])->assertOk();

        $this->assertStringContainsString('switched off', (string) WatchdogEvent::where('booking_id', $b->id)->value('title'));
        $this->assertStringContainsString('Phone location is switched off', $b->fresh()->locationStateLabel());
    }

    public function test_the_same_state_again_alerts_only_once_and_allowed_never_alerts(): void
    {
        $b = $this->job();
        $url = route('driver.link.loc-state', $b->driverLinkToken());
        $this->postJson($url, ['state' => 'denied']);
        $this->postJson($url, ['state' => 'denied']);
        $this->postJson($url, ['state' => 'granted']);

        $this->assertSame(1, WatchdogEvent::where('booking_id', $b->id)->count());
        $this->assertStringContainsString('Location allowed', $b->fresh()->locationStateLabel());
    }

    public function test_the_driver_app_reports_too_and_only_for_their_own_job(): void
    {
        $zee = User::factory()->driver()->create(['name' => 'Zee']);
        $b = $this->job($zee);

        $this->actingAs($zee)->postJson(route('driver.job.loc-state', $b), ['state' => 'prompt'])->assertOk();
        $this->assertSame('prompt', $b->fresh()->meta['loc_state']['state']);

        $other = User::factory()->driver()->create();
        $this->actingAs($other)->postJson(route('driver.job.loc-state', $b), ['state' => 'denied'])->assertForbidden();
    }

    public function test_junk_states_are_refused(): void
    {
        $b = $this->job();
        $this->postJson(route('driver.link.loc-state', $b->driverLinkToken()), ['state' => 'hacked'])->assertStatus(422);
    }

    public function test_the_office_sees_it_on_the_booking_page_and_the_driver_screen_reports_it(): void
    {
        $b = $this->job();
        $b->recordLocationState('off');
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('bookings.show', $b))->assertOk()->assertSee('Phone location is switched off');
        $this->get(route('driver.link', $b->driverLinkToken()))->assertOk()
            ->assertSee('CETreportLoc', false)
            ->assertSee(json_encode(route('driver.link.loc-state', $b->driverLinkToken())), false);
    }

    public function test_no_declined_alert_when_the_phone_has_just_sent_a_gps_fix(): void
    {
        // Directors, 18 Dec 2026: Tayyab set off, then got 'declined location'.
        $b = $this->job();
        $b->forceFill(['status' => BookingStatus::EnRoute->value])->save();
        \App\Models\DriverLocation::create(['driver_id' => $b->driver_id, 'booking_id' => $b->id,
            'latitude' => 53.38, 'longitude' => -1.47, 'captured_at' => now()->subMinutes(2)]);

        $this->postJson(route('driver.link.loc-state', $b->driverLinkToken()), ['state' => 'denied'])->assertOk();
        $this->assertSame(0, WatchdogEvent::where('booking_id', $b->id)->where('event_type', 'location_blocked')->count());

        // Phone location switched off is still reported.
        $this->postJson(route('driver.link.loc-state', $b->driverLinkToken()), ['state' => 'off'])->assertOk();
        $this->assertSame(1, WatchdogEvent::where('booking_id', $b->id)->where('event_type', 'location_blocked')->count());
    }

    public function test_the_tracker_only_reports_a_decline_the_phone_confirms_and_reports_allowed_on_a_fix(): void
    {
        $js = file_get_contents(public_path('js/cet-track.js'));
        $this->assertStringContainsString("!document.hidden", $js);
        $this->assertStringContainsString("p.state === 'denied'", $js);
        $this->assertStringContainsString("window.CETreportLoc('granted')", $js);
    }
}
