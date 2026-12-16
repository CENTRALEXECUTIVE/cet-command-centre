<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** 6 Dec 2026: admin sees the waiting on every job, charged or not, from the driver's taps. */
class WaitingLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_arrival_on_board_and_stop_waits(): void
    {
        $day = Carbon::parse('2026-12-05 20:30', 'Europe/London');
        $b = Booking::factory()->create(['status' => 'complete', 'pickup_at' => $day,
            'meta' => ['stops' => ['9 Celandine Gardens S17 4JJ'],
                'stop_events' => [0 => ['arrived_at' => $day->copy()->addMinutes(70)->toIso8601String(), 'picked_up_at' => $day->copy()->addMinutes(82)->toIso8601String()]]]]);
        $b->statusHistory()->create(['to_status' => 'arrived', 'created_at' => $day->copy()->addMinutes(6)]);   // 20:36
        $b->statusHistory()->create(['to_status' => 'collected', 'created_at' => $day->copy()->addMinutes(38)]); // 21:08

        $log = $b->fresh()->waitingLog();
        $this->assertSame(['Pickup', '20:36', '21:08', 32], [$log[0]['where'], $log[0]['from'], $log[0]['to'], $log[0]['minutes']]);

        $this->actingAs(User::factory()->admin()->create())->get(route('bookings.show', $b))->assertOk()
            ->assertSee('Pickup: 20:36 → 21:08 · 32 min waited')
            ->assertSee('Stop 1: 9 Celandine Gardens S17 4JJ: 21:40 → 21:52 · 12 min waited');
    }

    public function test_airport_pickups_get_an_hour_free_others_fifteen_minutes(): void
    {
        $air = Booking::factory()->create(['pickup_address' => 'Manchester Airport Terminal 2, M90 1QX', 'airport_id' => null]);
        $home = Booking::factory()->create(['pickup_address' => '10 Cardoness Drive, Sheffield S10 5RW', 'airport_id' => null]);
        $this->assertSame(60, $air->waitingGraceMinutes());
        $this->assertSame(15, $home->waitingGraceMinutes());
    }
}
