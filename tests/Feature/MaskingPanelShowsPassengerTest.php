<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Models\VehicleType;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Directors, 17 Dec 2026 (CET-01949A): the masking panel labelled the BOOKER's number
 * "Customer" though the driver's masked line connects to the PASSENGER. It now shows
 * the passenger (and where their number is from) and the booker, separately.
 */
class MaskingPanelShowsPassengerTest extends TestCase
{
    use RefreshDatabase;

    public function test_booked_for_someone_else_shows_the_passenger_as_who_the_driver_reaches(): void
    {
        $vt = VehicleType::first() ?? VehicleType::create(['name' => 'Executive', 'slug' => 'executive', 'passenger_capacity' => 4, 'affects_rotation' => true]);
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $b = app(BookingService::class)->createFromForm([
            'customer_name' => 'Steve Webster', 'lead_name' => 'Bob Feeser',
            'customer_phone' => '07800799157', 'customer_email' => 'steve@example.com', 'lead_phone' => '+1 203 274 0294',
            'pickup_address' => 'Manchester Airport T2, M90 1QX', 'destination_address' => 'Oxspring S36 8YW',
            'pickup_at' => now()->addDays(1)->format('Y-m-d H:i'), 'vehicle_type_id' => $vt->id,
            'passengers' => 1, 'journey_type' => 'one_way', 'payment_method' => 'card', 'quoted_price' => 165,
        ], $admin)->fresh();
        $b->forceFill(['driver_id' => User::factory()->driver()->create()->id])->save();

        $this->assertSame('+12032740294', $b->fresh()->currentCustomerContactNumber(), 'the masked line dials the passenger');

        $this->actingAs($admin)->get(route('bookings.show', $b))->assertOk()
            ->assertSee('Passenger · Bob Feeser')
            ->assertSee('masked line connects to this number')
            ->assertSee('Connecticut, United States')
            ->assertSee('Not a UK number')
            ->assertSee('Booker · Steve Webster')
            ->assertSee('Call passenger from office line');
    }
}
