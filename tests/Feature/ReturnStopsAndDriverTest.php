<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\DriverProfile;
use App\Models\User;
use App\Models\VehicleType;
use Database\Seeders\VehicleTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Directors, 4 Dec 2026 (Claire / Guillaume CET-2B85B): add a stop to a RETURN leg from
 * the office form, and the return follows the outbound when the driver is changed.
 */
class ReturnStopsAndDriverTest extends TestCase
{
    use RefreshDatabase;

    private function trip(): array
    {
        $this->seed(VehicleTypeSeeder::class);
        $v = VehicleType::where('slug', 'executive')->first();
        $c = Customer::create(['name' => 'Claire Green', 'email' => 'cgreen@jeldwen.com']);
        $o = Booking::factory()->create(['customer_id' => $c->id, 'vehicle_type_id' => $v->id, 'quoted_price' => 115, 'final_price' => null,
            'pickup_address' => 'Manchester Airport T2', 'destination_address' => 'Unit 3A Bessemer Park, Sheffield S9 1DZ',
            'pickup_at' => '2026-12-08 07:30:00', 'journey_type' => 'return', 'status' => 'pending', 'flight_number' => 'U24629']);
        $r = Booking::factory()->create(['customer_id' => $c->id, 'vehicle_type_id' => $v->id, 'quoted_price' => 105, 'final_price' => null,
            'pickup_address' => 'Unit 3A Bessemer Park, Sheffield S9 1DZ', 'destination_address' => 'Manchester Airport T2',
            'pickup_at' => '2026-12-09 15:30:00', 'journey_type' => 'return', 'is_return_leg' => true, 'linked_booking_id' => $o->id, 'status' => 'pending', 'flight_number' => 'U24630']);
        $o->forceFill(['linked_booking_id' => $r->id])->save();

        return [$v, $o, $r];
    }

    public function test_the_office_can_add_a_stop_to_the_return_only(): void
    {
        [$v, $o, $r] = $this->trip();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('bookings.edit', $o))->assertOk()->assertSee('name="return_via_stops[]"', false);

        $this->actingAs($admin)->put(route('bookings.update', $o), [
            'customer_name' => 'Claire Green', 'lead_name' => 'Guillaume Woringer', 'customer_email' => 'cgreen@jeldwen.com',
            'journey_type' => 'return', 'pickup_address' => 'Manchester Airport T2', 'destination_address' => 'Unit 3A Bessemer Park, Sheffield S9 1DZ',
            'pickup_at' => '2026-12-08T07:30', 'vehicle_type_id' => $v->id, 'passengers' => 1, 'payment_method' => 'card',
            'quoted_price' => '230.00', 'leg_price_out' => '115.00', 'leg_price_return' => '115.00',
            'return_pickup_at' => '2026-12-09T15:30', 'return_pickup_address' => 'Unit 3A Bessemer Park, Sheffield S9 1DZ',
            'return_destination_address' => 'Manchester Airport T2', 'return_flight_number' => 'U24630',
            'return_passengers' => 2, 'return_suitcases' => 0, 'return_hand_luggage' => 4,
            'via_stops' => [''], 'return_via_stops' => ['Radisson Blu Hotel, Manchester Airport'],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(['Radisson Blu Hotel, Manchester Airport'], $r->fresh()->viaStops());
        $this->assertSame([], $o->fresh()->viaStops(), 'the outbound is untouched');
        $this->assertSame(2, (int) $r->fresh()->passengers);
    }

    public function test_changing_the_outbound_driver_moves_the_return_too(): void
    {
        [$v, $o, $r] = $this->trip();
        $abdi = User::factory()->driver()->create(['name' => 'Abdirazak Hassan']);
        $maj = User::factory()->driver()->create(['name' => 'Majid Ali']);
        DriverProfile::create(['user_id' => $abdi->id, 'callsign' => 'ABDI']);
        DriverProfile::create(['user_id' => $maj->id, 'callsign' => 'MAJ']);
        $o->forceFill(['driver_id' => $maj->id, 'status' => 'allocated'])->save();
        $r->forceFill(['driver_id' => $maj->id, 'status' => 'allocated'])->save();

        $this->actingAs(User::factory()->admin()->create())
            ->post(route('despatch.reassign', $o), ['driver_id' => $abdi->id])->assertRedirect();

        $this->assertSame($abdi->id, $o->fresh()->driver_id);
        $this->assertSame($abdi->id, $r->fresh()->driver_id, 'the return follows the outbound');
    }
}
