<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Directors, 17 Dec 2026: on a US/Canada passenger number the driver is told to ring only. */
class RingOnlyForUsPassengerTest extends TestCase
{
    use RefreshDatabase;

    private function job(?string $leadPhone): Booking
    {
        $steve = Customer::factory()->create(['phone' => '+447800799157']);

        return Booking::factory()->create([
            'customer_id' => $steve->id, 'driver_id' => User::factory()->driver()->create()->id,
            'status' => BookingStatus::Accepted->value, 'pickup_at' => now()->addHours(2),
            'meta' => array_filter(['lead_name' => 'Bob Feeser', 'lead_phone' => $leadPhone]),
        ]);
    }

    public function test_a_us_passenger_gets_the_ring_only_note(): void
    {
        $b = $this->job('+12032740294');
        $this->assertTrue($b->passengerTextsDontDeliver());
        $this->get(route('driver.link', $b->driverLinkToken()))->assertOk()->assertSee('Ring the customer only')->assertDontSee('US/Canada');
    }

    public function test_a_uk_passenger_does_not(): void
    {
        $b = $this->job(null);
        $this->assertFalse($b->passengerTextsDontDeliver());
        $this->get(route('driver.link', $b->driverLinkToken()))->assertOk()->assertDontSee('Ring the customer only');
    }
}
