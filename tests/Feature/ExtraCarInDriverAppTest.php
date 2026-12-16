<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\User;
use App\Models\VehicleType;
use Database\Seeders\VehicleTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A driver added as an EXTRA car sees that job in their own app (9 Dec 2026). */
class ExtraCarInDriverAppTest extends TestCase
{
    use RefreshDatabase;

    public function test_extra_car_shows_in_the_matching_drivers_jobs_list_only(): void
    {
        \Illuminate\Support\Carbon::setTestNow('2026-12-09 10:00:00');
        $this->seed(VehicleTypeSeeder::class);
        $maj = User::factory()->driver()->create(['name' => 'Majid', 'phone' => '07730437557']);
        $other = User::factory()->driver()->create(['name' => 'Majid Two', 'phone' => '07700900999']);

        $b = Booking::factory()->forVehicleType(VehicleType::first())->create([
            'customer_id' => Customer::factory()->create(['name' => 'Guillaume Woringer'])->id,
            'pickup_at' => '2026-12-09 15:30', 'status' => BookingStatus::Allocated->value,
        ]);
        $token = $b->addExtraDriver(['name' => 'Majid', 'phone' => '+44 7730 437557', 'reg' => 'RV20 URK']);

        $this->actingAs($maj)->get(route('driver.jobs', ['filter' => 'today']))->assertOk()
            ->assertSee('Guillaume Woringer')->assertSee('Car 2', false)
            ->assertSee(route('driver.car', $token), false);

        $this->actingAs($other)->get(route('driver.jobs', ['filter' => 'today']))->assertOk()
            ->assertDontSee('Guillaume Woringer');

        \Illuminate\Support\Carbon::setTestNow();
    }
}
