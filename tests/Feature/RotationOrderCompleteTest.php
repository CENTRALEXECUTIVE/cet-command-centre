<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\DriverProfile;
use App\Models\User;
use App\Models\VehicleType;
use Database\Seeders\VehicleTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Directors, 4 Dec 2026: the booking page's rotation order missed jobs (only addresses
 * with "(MAN)" counted, and it stopped at 12). It must list every MAN job, outbound and
 * return, with who did it and whose turn it was meant to be.
 */
class RotationOrderCompleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_man_job_is_listed_with_did_it_and_turn(): void
    {
        $this->seed(VehicleTypeSeeder::class);
        $exec = VehicleType::where('slug', 'executive')->first();
        $abdi = User::factory()->driver()->create(['name' => 'Abdirazak Hassan']);
        $maj = User::factory()->driver()->create(['name' => 'Majid Ali']);
        DriverProfile::create(['user_id' => $abdi->id, 'callsign' => 'ABDI']);
        DriverProfile::create(['user_id' => $maj->id, 'callsign' => 'MAJ']);

        $mk = fn ($driver, $mins, $addr, $extra = []) => Booking::factory()->forVehicleType($exec)->create($extra + [
            'driver_id' => $driver->id, 'status' => 'pending', 'created_at' => now()->subMinutes($mins),
            'pickup_at' => now()->addDays(3), 'pickup_address' => $addr, 'destination_address' => 'Sheffield S9 1DZ',
        ]);

        // 14 outbound jobs alternating Abdi/Maj, some without "(MAN)" in the address.
        $jobs = [];
        for ($i = 0; $i < 14; $i++) {
            $jobs[] = $mk($i % 2 ? $maj : $abdi, 500 - $i * 10,
                $i % 3 ? 'Manchester Airport T2 West Multi Storey - P3, Melbourne Ave, Manchester' : 'Manchester Airport (MAN), Terminal 1');
        }
        // A return leg for the last outbound (same driver).
        $out = end($jobs);
        $ret = $mk($maj, 100, 'Manchester Airport (MAN), Terminal 2', ['is_return_leg' => true, 'linked_booking_id' => $out->id]);
        // An out-of-turn job: should have been Abdi's turn, Maj did it.
        $wrong = $mk($maj, 50, 'Manchester Airport T2, Manchester');

        $order = $wrong->rotationOrder();
        $refs = $order->map(fn ($r) => $r['booking']->reference);

        $this->assertCount(16, $order, 'all 14 outbound + the return + this job');
        $this->assertContains($jobs[1]->reference, $refs, 'an address without "(MAN)" is included');
        $this->assertContains($ret->reference, $refs, 'return legs are included');
        $this->assertSame($wrong->reference, $order->first()['booking']->reference, 'newest first');

        $retRow = $order->first(fn ($r) => $r['booking']->id === $ret->id);
        $this->assertTrue($retRow['ok']);
        $wrongRow = $order->first();
        $this->assertSame($abdi->id, $wrongRow['turn']->id, 'it was Abdi\'s turn');
        $this->assertFalse($wrongRow['ok']);

        $html = $this->actingAs(User::factory()->admin()->create())->get(route('bookings.show', $wrong))->assertOk()->getContent();
        $this->assertStringNotContainsString('out of turn', $html, 'directors: no turn markers');
        if ($d = getenv('CET_SHOT_DIR')) { file_put_contents($d.'/rot.html', $html); }
        $this->assertStringContainsString($jobs[0]->reference, $html);
    }
}
