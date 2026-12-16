<?php

namespace Tests\Feature;

use App\Models\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "I've arrived at stop" uses the same buffer as pickup/drop-off (1.5 mi; airports
 * 2.5 mi). It was 200 m, which blocked a driver at a Manchester Airport car-park
 * stop (9 Dec 2026). A driver still back at the pickup is still blocked.
 */
class ViaStopArrivalBufferTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\VehicleTypeSeeder::class);
    }

    private function booking(string $stop, array $coords): Booking
    {
        $b = Booking::factory()->create([
            'pickup_at' => now()->addHour(),
            'pickup_address' => 'Bessemer Park, Sheffield S9 1DZ',
            'destination_address' => 'Radisson Blu Hotel, Manchester Airport',
        ]);
        $b->stops()->create(['sequence' => 1, 'address' => $stop]);
        $b->forceFill(['meta' => ['geo' => ['stops' => [0 => $coords]], 'edited_fields' => ['via_stops']]])->save();

        return $b->fresh(['stops']);
    }

    public function test_airport_stop_allows_a_car_park_a_mile_away(): void
    {
        // Stop geocodes to 53.3588,-2.2727; driver ~1.6 km away in a car park.
        $b = $this->booking('Manchester Airport T2 West Multi Storey - P3, Melbourne Ave, Manchester', [53.3588, -2.2727]);
        $this->assertSame('ok', $b->checkDriverAtStop(0, 53.3655, -2.2900, 20));
    }

    public function test_ordinary_stop_allows_about_a_mile(): void
    {
        $b = $this->booking('Meadowhall, Sheffield S9 1EP', [53.4140, -1.4120]);
        // ~1.3 km away
        $this->assertSame('ok', $b->checkDriverAtStop(0, 53.4250, -1.4060, 15));
    }

    public function test_driver_still_at_the_pickup_is_blocked(): void
    {
        $b = $this->booking('Manchester Airport T2, Manchester', [53.3588, -2.2727]);
        // Driver in Sheffield (Tinsley), ~50 km away
        $this->assertSame('far', $b->checkDriverAtStop(0, 53.4080, -1.4020, 10));
    }
}
