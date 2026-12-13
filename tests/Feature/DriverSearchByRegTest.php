<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\CoverDriver;
use App\Models\DriverProfile;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Directors, 13 Dec 2026: "search for drivers and see what jobs they have done —
 * confirm by name, number, reg". The top search finds a driver by any of the three,
 * shows the number + reg to confirm, and opens every job they've done.
 */
class DriverSearchByRegTest extends TestCase
{
    use RefreshDatabase;

    private function searchGroups(User $admin, string $q)
    {
        return collect($this->actingAs($admin)->getJson(route('quick-search', ['q' => $q]))->assertOk()->json('groups'))
            ->keyBy('label');
    }

    public function test_driver_found_by_name_number_and_reg_with_reg_shown(): void
    {
        $admin = User::factory()->admin()->create();
        $vt = \App\Models\VehicleType::first() ?? \App\Models\VehicleType::create(['name' => 'Executive', 'slug' => 'executive', 'passenger_capacity' => 4, 'affects_rotation' => true]);
        $car = Vehicle::create(['vehicle_type_id' => $vt->id, 'registration' => 'BO55 XXN', 'make' => 'Mercedes', 'model' => 'E class', 'colour' => 'Black']);
        $naqash = User::factory()->create(['role' => 'driver', 'name' => 'Naqash Khan', 'phone' => '07510 705884']);
        DriverProfile::create(['user_id' => $naqash->id, 'default_vehicle_id' => $car->id]);

        foreach (['naqash', '07510705884', 'bo55', 'BO55 XXN', 'bo55xxn'] as $q) {
            $drivers = $this->searchGroups($admin, $q)['Drivers'] ?? null;
            $this->assertNotNull($drivers, $q);
            $item = collect($drivers['items'])->firstWhere('title', 'Naqash Khan');
            $this->assertNotNull($item, $q);
            $this->assertStringContainsString('BO55 XXN', $item['sub']);
            $this->assertStringContainsString('07510', $item['sub']);
            $this->assertSame(route('bookings.index', ['driver' => 'Naqash Khan']), $item['url']);
        }

        // The vehicle result names its driver and opens their jobs.
        $vehicle = $this->searchGroups($admin, 'bo55')['Vehicles']['items'][0];
        $this->assertStringContainsString('Driver: Naqash Khan', $vehicle['sub']);
        $this->assertSame(route('bookings.index', ['driver' => 'Naqash Khan']), $vehicle['url']);
    }

    public function test_directory_driver_and_reg_typed_on_a_job_are_found(): void
    {
        $admin = User::factory()->admin()->create();
        CoverDriver::create(['name' => 'Imran Cover', 'phone' => '07700 111222', 'vehicle_reg' => 'YX21 ABC']);
        Booking::factory()->create(['meta' => ['driver_details' => ['name' => 'Tariq Outside', 'phone' => '07700 333444', 'reg' => 'SN19 QQQ']]]);

        $this->assertNotNull(collect($this->searchGroups($admin, 'yx21')['Drivers']['items'])->firstWhere('title', 'Imran Cover'));
        $this->assertNotNull(collect($this->searchGroups($admin, '07700111222')['Drivers']['items'])->firstWhere('title', 'Imran Cover'));
        $hit = collect($this->searchGroups($admin, 'sn19 qqq')['Drivers']['items'])->firstWhere('title', 'Tariq Outside');
        $this->assertNotNull($hit);
        $this->assertStringContainsString('SN19 QQQ', $hit['sub']);
    }

    public function test_their_jobs_list_has_past_completed_and_extra_car_jobs(): void
    {
        $admin = User::factory()->admin()->create();
        $naqash = User::factory()->create(['role' => 'driver', 'name' => 'Naqash Khan', 'phone' => '07510 705884']);
        DriverProfile::create(['user_id' => $naqash->id]);

        $done = Booking::factory()->create(['driver_id' => $naqash->id, 'status' => BookingStatus::Complete, 'pickup_at' => now()->subDays(20), 'reference' => 'CET-DONE01']);
        $extra = Booking::factory()->create(['pickup_at' => now()->subDays(5), 'reference' => 'CET-EXTRA1',
            'meta' => ['extra_drivers' => [['token' => 't1', 'name' => 'Naqash', 'phone' => '+44 7510 705884', 'reg' => 'BO55 XXN']]]]);
        $other = Booking::factory()->create(['pickup_at' => now()->subDays(5), 'reference' => 'CET-OTHER1',
            'meta' => ['extra_drivers' => [['token' => 't2', 'name' => 'Someone Else', 'phone' => '07999 000000']]]]);

        $this->actingAs($admin)->get(route('bookings.index', ['driver' => 'Naqash Khan']))
            ->assertOk()
            ->assertSee('CET-DONE01')
            ->assertSee('CET-EXTRA1')
            ->assertDontSee('CET-OTHER1');
    }
}
