<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\VehicleType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Directors, 9 Dec 2026: a linked pair stays in the FIRST leg's rotation group. */
class LinkedLegRotationGroupTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_heathrow_return_of_a_local_job_counts_in_free_roam(): void
    {
        $this->seed(\Database\Seeders\VehicleTypeSeeder::class);
        $exec = VehicleType::where('slug', 'executive')->first();
        $out = Booking::factory()->create(['vehicle_type_id' => $exec->id, 'pickup_at' => now()->addDays(2), 'airport_id' => null,
            'pickup_address' => 'Darley Dale, Matlock DE4 2HX', 'destination_address' => 'Radisson Blu Hotel, Sheffield S1 2HN']);
        $ret = Booking::factory()->create(['vehicle_type_id' => $exec->id, 'pickup_at' => now()->addDays(5), 'airport_id' => null,
            'pickup_address' => 'Radisson Blu Hotel, Sheffield S1 2HN', 'destination_address' => 'Heathrow Airport (LHR), Terminal 3',
            'is_return_leg' => true, 'linked_booking_id' => $out->id]);
        $lhr = Booking::factory()->create(['vehicle_type_id' => $exec->id, 'pickup_at' => now()->addDays(3), 'airport_id' => null,
            'pickup_address' => 'Sheffield S10 5RW', 'destination_address' => 'Heathrow Airport (LHR), Terminal 5']);

        $this->assertSame('LHR', $ret->routeGroupKey());
        $this->assertSame('FREEROAM', $ret->fresh()->rotationGroupKey());
        $this->assertSame('FREEROAM', $out->fresh()->rotationGroupKey());

        $lhrOrder = $lhr->fresh()->rotationOrder()->map(fn ($r) => $r['booking']->id ?? null)->all();
        $this->assertNotContains($ret->id, $lhrOrder, 'the linked return is not in the Heathrow order');
        $freeOrder = $out->fresh()->rotationOrder()->map(fn ($r) => $r['booking']->id ?? null)->all();
        $this->assertContains($ret->id, $freeOrder, 'it shows in free roam with its outbound');
        $this->assertContains($out->id, $freeOrder);
    }
}
