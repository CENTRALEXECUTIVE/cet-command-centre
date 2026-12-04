<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Http\Controllers\Webhooks\TraccarController;
use App\Models\Booking;
use App\Models\DriverLocation;
use App\Models\User;
use App\Models\VehicleType;
use Database\Seeders\VehicleTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** 4 Dec 2026: background GPS (Traccar Client) + "about 12 minutes away" on the tracking page. */
class BackgroundGpsAndEtaTest extends TestCase
{
    use RefreshDatabase;

    private function job(User $driver, BookingStatus $status): Booking
    {
        $this->seed(VehicleTypeSeeder::class);

        return Booking::factory()->forVehicleType(VehicleType::where('slug', 'executive')->first())->create([
            'driver_id' => $driver->id, 'status' => $status, 'pickup_at' => now()->addHour(),
            'meta' => ['geo' => ['pickup' => [53.3811, -1.4701], 'dropoff' => [53.3588, -2.2727]]],
        ]);
    }

    public function test_traccar_pings_are_kept_only_on_a_live_job_and_need_the_signed_id(): void
    {
        $driver = User::factory()->driver()->create();
        $id = TraccarController::deviceIdFor($driver);
        $job = $this->job($driver, BookingStatus::Allocated);

        // Not set off yet: dropped, but still 200 so the app doesn't retry.
        $this->get(route('webhooks.traccar', ['id' => $id, 'lat' => 53.4, 'lon' => -1.5]))->assertOk();
        $this->assertSame(0, DriverLocation::count());

        $job->forceFill(['status' => BookingStatus::EnRoute])->save();
        // Classic query format (speed in knots).
        $this->post(route('webhooks.traccar').'?'.http_build_query(['id' => $id, 'lat' => 53.40, 'lon' => -1.50, 'speed' => 20, 'bearing' => 90]))->assertOk();
        // Newer JSON format.
        $this->postJson(route('webhooks.traccar'), ['device_id' => $id, 'location' => ['coords' => ['latitude' => 53.41, 'longitude' => -1.49, 'speed' => 12.5, 'heading' => 80, 'accuracy' => 8]]])->assertOk();
        $this->assertSame(2, DriverLocation::where('booking_id', $job->id)->count());

        // A guessed / unsigned id is ignored.
        $this->get(route('webhooks.traccar', ['id' => 'cet-'.$driver->id.'-0000000000', 'lat' => 53.4, 'lon' => -1.5]))->assertOk();
        $this->assertSame(2, DriverLocation::count());
    }

    public function test_tracking_feed_gives_minutes_away_and_last_seen_place_when_stale(): void
    {
        Http::fake(['api.postcodes.io/*' => Http::response(['result' => [['parish' => 'Glossop', 'admin_ward' => 'Old Glossop']]])]);
        $driver = User::factory()->driver()->create();
        $job = $this->job($driver, BookingStatus::EnRoute);
        $link = $job->trackingLink()->create(['token' => 'tok-eta', 'expires_at' => now()->addHours(3)]);
        // ~5 miles from the pickup, pinged just now.
        DriverLocation::create(['driver_id' => $driver->id, 'booking_id' => $job->id, 'latitude' => 53.4300, 'longitude' => -1.4100, 'captured_at' => now()]);

        $eta = $this->getJson(route('track.location', $link->token))->assertOk()->json('eta');
        $this->assertFalse($eta['stale']);
        $this->assertGreaterThanOrEqual(5, $eta['eta_minutes']);
        $this->assertLessThanOrEqual(20, $eta['eta_minutes']);

        // Signal lost for 10 minutes: no guess, "last seen near Glossop".
        DriverLocation::query()->update(['captured_at' => now()->subMinutes(10)]);
        $eta = $this->getJson(route('track.location', $link->token))->json('eta');
        $this->assertTrue($eta['stale']);
        $this->assertNull($eta['eta_minutes']);
        $this->assertSame('Glossop', $eta['near']);
    }

    public function test_driver_page_shows_the_one_time_setup_with_their_own_id(): void
    {
        $driver = User::factory()->driver()->create();
        $this->actingAs($driver)->get(route('driver.jobs'))->assertOk()
            ->assertSee('Traccar Client')->assertSee(TraccarController::deviceIdFor($driver))->assertSee(route('webhooks.traccar'));
    }
}
