<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\DriverProfile;
use App\Models\User;
use App\Models\VehicleType;
use Database\Seeders\AirportSeeder;
use Database\Seeders\DirectorSeeder;
use Database\Seeders\VehicleTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DriverAppTest extends TestCase
{
    use RefreshDatabase;

    private User $driver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([VehicleTypeSeeder::class, DirectorSeeder::class, AirportSeeder::class]);

        $this->driver = User::factory()->driver()->create(['name' => 'Test Driver']);
        DriverProfile::create(['user_id' => $this->driver->id, 'is_third_party' => true, 'is_available' => true]);
    }

    private function jobFor(User $driver, array $overrides = []): Booking
    {
        return Booking::factory()
            ->forVehicleType(VehicleType::where('slug', 'executive')->first())
            ->create(array_merge(['driver_id' => $driver->id], $overrides));
    }

    public function test_driver_sees_only_their_jobs_for_today(): void
    {
        $mine = $this->jobFor($this->driver, ['pickup_at' => today()->addHours(3), 'status' => BookingStatus::Allocated]);
        $someoneElse = $this->jobFor(User::factory()->driver()->create(), ['pickup_at' => today()->addHours(3)]);

        $this->actingAs($this->driver)->get(route('driver.jobs', ['filter' => 'today']))
            ->assertOk()
            ->assertSee($mine->reference)
            ->assertDontSee($someoneElse->reference);
    }

    public function test_an_unfinished_job_from_last_night_stays_on_today_after_midnight(): void
    {
        \Illuminate\Support\Carbon::setTestNow('2026-10-31 00:40:00');

        $lateRun = $this->jobFor($this->driver, ['pickup_at' => '2026-10-30 23:15:00', 'status' => BookingStatus::EnRoute]);
        $finished = $this->jobFor($this->driver, ['pickup_at' => '2026-10-30 21:00:00', 'status' => BookingStatus::Complete]);
        $older = $this->jobFor($this->driver, ['pickup_at' => '2026-10-29 22:00:00', 'status' => BookingStatus::Allocated]);

        $this->actingAs($this->driver)->get(route('driver.jobs', ['filter' => 'today']))
            ->assertOk()
            ->assertSee($lateRun->reference)
            ->assertDontSee($finished->reference)
            ->assertDontSee($older->reference);

        $this->actingAs($this->driver)->get(route('driver.jobs', ['filter' => 'tomorrow']))
            ->assertDontSee($lateRun->reference);
    }

    public function test_driver_can_accept_and_go_en_route_capturing_gps(): void
    {
        $customer = Customer::factory()->create(['phone' => '07700900999']);
        $job = $this->jobFor($this->driver, [
            'customer_id' => $customer->id,
            'status' => BookingStatus::Accepted,
            'pickup_at' => now()->addHours(2),
        ]);

        $this->actingAs($this->driver)
            ->post(route('driver.job.status', $job), ['status' => 'en_route', 'lat' => 53.3811, 'lng' => -1.4701])
            ->assertRedirect();

        $job->refresh();
        $this->assertEquals(BookingStatus::EnRoute, $job->status);

        // GPS captured in the audit trail.
        $this->assertDatabaseHas('booking_status_histories', [
            'booking_id' => $job->id, 'to_status' => 'en_route',
        ]);
        $history = $job->statusHistory()->where('to_status', 'en_route')->first();
        $this->assertEquals('53.3811000', $history->gps_latitude);

        // En Route side effects: tracking link + customer message.
        $this->assertNotNull($job->trackingLink);
        $this->assertDatabaseHas('messages', ['booking_id' => $job->id, 'type' => 'tracking_link']);

        // The office gets a "driver has set off" ping in the alerts feed.
        $this->assertDatabaseHas('watchdog_events', ['booking_id' => $job->id, 'event_type' => 'driver_set_off']);
    }

    public function test_office_is_pinged_on_arrived_pob_and_complete(): void
    {
        $admin = User::factory()->admin()->create();
        $job = $this->jobFor($this->driver, ['status' => BookingStatus::EnRoute, 'pickup_at' => now()->addMinutes(10)]);
        $svc = app(\App\Services\BookingStatusService::class);

        $svc->forceTransition($job, BookingStatus::Arrived, $admin);
        $svc->forceTransition($job->fresh(), BookingStatus::Collected, $admin);
        $svc->forceTransition($job->fresh(), BookingStatus::Complete, $admin);

        foreach (['driver_arrived', 'driver_on_board', 'driver_complete'] as $event) {
            $this->assertDatabaseHas('watchdog_events', ['booking_id' => $job->id, 'event_type' => $event]);
        }
    }

    public function test_a_past_job_marked_up_later_does_not_ping_the_office(): void
    {
        // Admin retroactively marks up a job from two days ago — not live, so it
        // must NOT buzz the office (only today's + future jobs do).
        $admin = User::factory()->admin()->create();
        $job = $this->jobFor($this->driver, ['status' => BookingStatus::EnRoute, 'pickup_at' => now()->subDays(2)]);
        $svc = app(\App\Services\BookingStatusService::class);

        $svc->forceTransition($job, BookingStatus::Arrived, $admin);
        $svc->forceTransition($job->fresh(), BookingStatus::Collected, $admin);
        $svc->forceTransition($job->fresh(), BookingStatus::Complete, $admin);

        foreach (['driver_arrived', 'driver_on_board', 'driver_complete'] as $event) {
            $this->assertDatabaseMissing('watchdog_events', ['booking_id' => $job->id, 'event_type' => $event]);
        }
    }

    public function test_driver_cannot_update_another_drivers_job(): void
    {
        $job = $this->jobFor(User::factory()->driver()->create(), ['status' => BookingStatus::Accepted]);

        $this->actingAs($this->driver)
            ->post(route('driver.job.status', $job), ['status' => 'en_route'])
            ->assertForbidden();
    }

    public function test_a_via_stop_shows_on_the_job_and_guides_the_driver_through_it(): void
    {
        $customer = Customer::factory()->create(['phone' => '07700900222']);
        $job = $this->jobFor($this->driver, [
            'customer_id' => $customer->id,
            'status' => BookingStatus::Collected, // passenger already on board at pickup
            'pickup_at' => now()->addHours(1),
            'destination_address' => 'Manchester Airport (MAN)',
        ]);
        \App\Models\BookingStop::create(['booking_id' => $job->id, 'sequence' => 1, 'address' => '10 Ecclesall Road, Sheffield']);

        // The job screen shows the stop and offers "I've arrived at stop 1" —
        // Complete is NOT offered yet.
        $this->actingAs($this->driver)->get(route('driver.job', $job))
            ->assertOk()
            ->assertSee('10 Ecclesall Road, Sheffield')
            ->assertSee('Stop 1 of 1')
            ->assertSee('I’ve arrived at stop 1')
            ->assertDontSee('Passenger On Board')       // never implies collecting them again
            ->assertDontSee('Completed (final drop-off)');

        // Tap ARRIVED → the waiting clock starts; still not reached, now offers pick-up.
        $this->actingAs($this->driver)->post(route('driver.job.reach-stop', $job), ['event' => 'arrived'])->assertRedirect();
        $job->refresh();
        $this->assertNotNull($job->stopArrivedAt(0));
        $this->assertNull($job->stopPickedUpAt(0));
        $this->assertEquals(0, $job->stopsReached());

        $this->actingAs($this->driver)->get(route('driver.job', $job))
            ->assertOk()
            ->assertDontSee('Waiting at stop') // no counter for the driver (6 Dec 2026); the office sees it
            ->assertSee('Arrived at this stop')
            ->assertSee('Picked up — leave stop 1')
            ->assertDontSee('Completed (final drop-off)');

        // Tap PICKED UP → counter advances, waiting time is recorded, Complete offered.
        $this->actingAs($this->driver)->post(route('driver.job.reach-stop', $job), ['event' => 'picked_up'])->assertRedirect();
        $job->refresh();
        $this->assertEquals(1, $job->stopsReached());
        $this->assertNotNull($job->stopPickedUpAt(0));
        $this->assertNotNull($job->stopWaitSeconds(0));

        $this->actingAs($this->driver)->get(route('driver.job', $job))
            ->assertOk()
            ->assertSee('Completed (final drop-off)')
            ->assertSee('Waze to drop-off') // now shown — heading to drop-off
            ->assertDontSee('Stop 1 of 1');

        // And Complete still works from there (location required for every step).
        $this->actingAs($this->driver)->post(route('driver.job.status', $job), ['status' => 'complete', 'lat' => 53.3811, 'lng' => -1.4701])->assertRedirect();
        $this->assertEquals(BookingStatus::Complete, $job->fresh()->status);
    }

    public function test_via_stops_come_from_eto_via_when_there_is_no_stop_row(): void
    {
        $job = $this->jobFor($this->driver, [
            'status' => BookingStatus::Collected,
            'pickup_at' => now()->addHours(1),
            'meta' => ['eto_via' => 'Sheffield Train Station'],
        ]);

        $this->assertSame(['Sheffield Train Station'], $job->viaStops());
        $this->actingAs($this->driver)->get(route('driver.job', $job))
            ->assertOk()->assertSee('Sheffield Train Station');
    }

    public function test_via_stops_come_from_meta_stops_list_intake(): void
    {
        // Pin the clock to mid-morning so "pickup in 1h" is unambiguously still
        // today (a late-in-the-day wall clock would roll it into tomorrow and
        // drop it off the 'today' filter).
        \Illuminate\Support\Carbon::setTestNow('2026-08-17 10:00:00');

        // Bookings from the Outlook / ETO-email intake (and paste-a-booking) store
        // stops as a plain list in meta['stops'] — these must show too.
        $job = $this->jobFor($this->driver, [
            'status' => BookingStatus::Allocated,
            'pickup_at' => now()->addHours(1),
            'meta' => ['stops' => ['15 Middlewood Road, Sheffield']],
        ]);

        $this->assertSame(['15 Middlewood Road, Sheffield'], $job->viaStops());
        $this->actingAs($this->driver)->get(route('driver.job', $job))
            ->assertOk()->assertSee('15 Middlewood Road, Sheffield');
        // And it's flagged on the jobs list card.
        $this->actingAs($this->driver)->get(route('driver.jobs', ['filter' => 'today']))
            ->assertOk()->assertSee('stop en route');

        \Illuminate\Support\Carbon::setTestNow();
    }

    public function test_arrived_at_stop_is_blocked_when_gps_is_far_from_the_stop(): void
    {
        $customer = Customer::factory()->create(['phone' => '07700900666']);
        $job = $this->jobFor($this->driver, [
            'customer_id' => $customer->id,
            'status' => BookingStatus::Collected,
            'pickup_at' => now()->addHour(),
            'meta' => [
                'stops' => ['28 Batworth Drive, Sheffield S5 8XX'],
                // Pre-seed the stop's coords so no live geocode is needed.
                'geo' => ['stops' => [[53.4200, -1.4600]]],
            ],
        ]);

        // Driver is still ~2km away (at the pickup) → arrival is rejected.
        $this->actingAs($this->driver)->post(route('driver.job.reach-stop', $job), [
            'event' => 'arrived', 'lat' => 53.4000, 'lng' => -1.4900,
        ])->assertRedirect()->assertSessionHas('stopError');

        $this->assertNull($job->fresh()->stopArrivedAt(0));
    }

    public function test_arrived_at_stop_records_when_gps_confirms_arrival(): void
    {
        $customer = Customer::factory()->create(['phone' => '07700900777']);
        $job = $this->jobFor($this->driver, [
            'customer_id' => $customer->id,
            'status' => BookingStatus::Collected,
            'pickup_at' => now()->addHour(),
            'meta' => [
                'stops' => ['28 Batworth Drive, Sheffield S5 8XX'],
                'geo' => ['stops' => [[53.4200, -1.4600]]],
            ],
        ]);

        // Driver is right at the stop → arrival records, GPS-verified.
        $this->actingAs($this->driver)->post(route('driver.job.reach-stop', $job), [
            'event' => 'arrived', 'lat' => 53.4201, 'lng' => -1.4601, 'accuracy' => 12,
        ])->assertRedirect()->assertSessionMissing('stopError');

        $job->refresh();
        $this->assertNotNull($job->stopArrivedAt(0));
        $this->assertTrue($job->stopArrivalGpsVerified(0));
    }

    public function test_arrived_at_stop_falls_back_to_manual_when_no_gps_is_shared(): void
    {
        $customer = Customer::factory()->create(['phone' => '07700900888']);
        $job = $this->jobFor($this->driver, [
            'customer_id' => $customer->id,
            'status' => BookingStatus::Collected,
            'pickup_at' => now()->addHour(),
            'meta' => ['stops' => ['28 Batworth Drive, Sheffield S5 8XX'], 'geo' => ['stops' => [[53.42, -1.46]]]],
        ]);

        // No lat/lng in the request (location off) → recorded, but not GPS-verified.
        $this->actingAs($this->driver)->post(route('driver.job.reach-stop', $job), ['event' => 'arrived'])
            ->assertRedirect()->assertSessionMissing('stopError');

        $job->refresh();
        $this->assertNotNull($job->stopArrivedAt(0));
        $this->assertFalse($job->stopArrivalGpsVerified(0));
    }

    public function test_a_return_leg_stop_reads_dropped_off_not_picked_up(): void
    {
        $customer = Customer::factory()->create(['phone' => '07700900555']);
        $job = $this->jobFor($this->driver, [
            'customer_id' => $customer->id,
            'status' => BookingStatus::Collected,
            'is_return_leg' => true,
            'pickup_at' => now()->addHour(),
            'meta' => ['stops' => ['5 Division St, Sheffield']],
        ]);

        $this->actingAs($this->driver)->post(route('driver.job.reach-stop', $job), ['event' => 'arrived']);

        $this->actingAs($this->driver)->get(route('driver.job', $job))
            ->assertOk()
            ->assertSee('Dropped off — leave stop 1')   // return leg → drop-off wording
            ->assertDontSee('Picked up — leave stop 1');
    }

    public function test_shareable_link_runs_the_two_step_stop_flow(): void
    {
        $customer = Customer::factory()->create(['phone' => '07700900444']);
        $job = $this->jobFor($this->driver, [
            'customer_id' => $customer->id,
            'status' => BookingStatus::Collected,
            'pickup_at' => now()->addHour(),
            'meta' => ['stops' => ['22 Fitzwilliam St, Sheffield']],
        ]);
        $token = $job->driverLinkToken();

        // Arrive (starts the wait), then pick up (advances) — no login needed.
        $this->post(route('driver.link.reach-stop', $token), ['event' => 'arrived'])->assertRedirect();
        $this->assertNotNull($job->fresh()->stopArrivedAt(0));
        $this->assertEquals(0, $job->fresh()->stopsReached());

        $this->post(route('driver.link.reach-stop', $token), ['event' => 'picked_up'])->assertRedirect();
        $this->assertEquals(1, $job->fresh()->stopsReached());
        $this->assertNotNull($job->fresh()->stopPickedUpAt(0));
    }

    public function test_public_tracking_page_renders_via_token(): void
    {
        $customer = Customer::factory()->create(['phone' => '07700900111']);
        $job = $this->jobFor($this->driver, [
            'customer_id' => $customer->id,
            'status' => BookingStatus::Accepted,
            'pickup_at' => now()->addHours(2),
        ]);
        $this->actingAs($this->driver)->post(route('driver.job.status', $job), ['status' => 'en_route', 'lat' => 53.3811, 'lng' => -1.4701]);

        $token = $job->fresh()->trackingLink->token;

        $this->get(route('track', $token))->assertOk()->assertSee('on the way');
    }
}
