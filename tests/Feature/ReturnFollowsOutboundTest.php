<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\User;
use App\Models\VehicleType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Directors, 10 Dec 2026: a return (created or matched) follows its outbound: same
 * luggage, passengers, names and vehicle, and the same driver who did / owns the job.
 */
class ReturnFollowsOutboundTest extends TestCase
{
    use RefreshDatabase;

    private function outbound(array $o = []): Booking
    {
        $this->seed(\Database\Seeders\VehicleTypeSeeder::class);
        $exec = VehicleType::where('slug', 'executive')->first();
        $driver = User::factory()->driver()->create(['name' => 'Majid Ali']);

        return Booking::factory()->create(array_merge([
            'vehicle_type_id' => $exec->id, 'driver_id' => $driver->id, 'status' => BookingStatus::Complete,
            'pickup_at' => now()->subDays(3), 'passengers' => 1, 'journey_type' => 'one_way',
            'pickup_address' => 'Manchester Airport T2', 'destination_address' => 'Bessemer Park, Sheffield S9 1DZ',
            'meta' => ['suitcases' => 2, 'hand_luggage' => 1, 'lead_name' => 'Kevin Mullen'],
        ], $o));
    }

    public function test_created_return_gets_the_outbound_driver_and_luggage(): void
    {
        $admin = User::factory()->admin()->create();
        $out = $this->outbound();
        $this->actingAs($admin)->post(route('bookings.return-leg', $out), ['return_pickup_at' => now()->addDays(4)->format('Y-m-d\TH:i')])->assertRedirect();
        $ret = Booking::where('id', '!=', $out->id)->latest('id')->first();

        $this->assertSame($out->driver_id, $ret->driver_id, 'same driver as the job');
        $this->assertSame(2, (int) $ret->meta['suitcases']);
        $this->assertSame(1, (int) $ret->meta['hand_luggage']);
        $this->assertSame('Kevin Mullen', $ret->meta['lead_name']);
    }

    public function test_matched_return_is_brought_in_line_with_the_outbound(): void
    {
        $admin = User::factory()->admin()->create();
        $out = $this->outbound();
        $other = Booking::factory()->create([
            'vehicle_type_id' => $out->vehicle_type_id, 'status' => BookingStatus::Pending, 'driver_id' => null,
            'pickup_at' => now()->addDays(4), 'passengers' => 3, 'customer_id' => $out->customer_id,
            'pickup_address' => 'Bessemer Park, Sheffield S9 1DZ', 'destination_address' => 'Manchester Airport T2',
            'meta' => ['suitcases' => 0, 'hand_luggage' => 0],
        ]);
        $this->actingAs($admin)->post(route('bookings.match-return', $out), ['reference' => $other->reference])->assertRedirect();
        $other->refresh();

        $this->assertTrue((bool) $other->is_return_leg);
        $this->assertSame(1, (int) $other->passengers);
        $this->assertSame(2, (int) $other->meta['suitcases']);
        $this->assertSame($out->driver_id, $other->driver_id);
    }

    public function test_a_return_the_office_already_edited_keeps_its_own_luggage(): void
    {
        $admin = User::factory()->admin()->create();
        $out = $this->outbound();
        $other = Booking::factory()->create([
            'vehicle_type_id' => $out->vehicle_type_id, 'status' => BookingStatus::Pending,
            'pickup_at' => now()->addDays(4), 'customer_id' => $out->customer_id,
            'pickup_address' => 'Bessemer Park, Sheffield S9 1DZ', 'destination_address' => 'Manchester Airport T2',
            'meta' => ['suitcases' => 4, 'hand_luggage' => 0, 'edited_fields' => ['luggage']],
        ]);
        $this->actingAs($admin)->post(route('bookings.match-return', $out), ['reference' => $other->reference])->assertRedirect();
        $this->assertSame(4, (int) $other->fresh()->meta['suitcases']);
    }

    public function test_create_return_opens_the_full_form_and_saving_keeps_the_finished_jobs_price(): void
    {
        $admin = User::factory()->admin()->create();
        $out = $this->outbound(['quoted_price' => 105, 'final_price' => 105, 'payment_status' => 'paid', 'payment_method' => 'card']);

        $this->actingAs($admin)->get(route('bookings.show', $out))->assertOk()->assertSee('add_return=1', false);
        $page = $this->actingAs($admin)->get(route('bookings.edit', $out).'?add_return=1')->assertOk();
        $page->assertSee('value="return" selected', false);
        $page->assertSee('Manchester Airport T2');

        $page->assertSee('Bessemer Park, Sheffield S9 1DZ');
        $page->assertSee('id="keep_out_price" value="105.00"', false);

        $post = [
            'customer_name' => $out->customer->name, 'customer_phone' => '07700900123', 'customer_email' => 'k@example.com',
            'vehicle_type_id' => $out->vehicle_type_id, 'journey_type' => 'return',
            'pickup_at' => $out->pickup_at->format('Y-m-d\TH:i'), 'pickup_address' => $out->pickup_address,
            'destination_address' => $out->destination_address, 'passengers' => 1, 'suitcases' => 2, 'hand_luggage' => 1,
            'return_pickup_at' => now()->addDays(4)->format('Y-m-d\TH:i'),
            'return_pickup_address' => $out->destination_address, 'return_destination_address' => $out->pickup_address,
            'payment_method' => 'card', 'quoted_price' => '220', 'leg_price_out' => '105', 'leg_price_return' => '115',
        ];
        $this->actingAs($admin)->put(route('bookings.update', $out), $post)->assertRedirect();

        $out->refresh();
        $this->assertSame(105.0, (float) $out->fareAmount(), 'the finished job keeps its price');
        $ret = Booking::find($out->linked_booking_id);
        $this->assertNotNull($ret);
        $this->assertSame(115.0, (float) $ret->fareAmount());
        $this->assertSame($out->driver_id, $ret->driver_id);
        $this->assertSame(2, (int) $ret->meta['suitcases']);
        $this->assertSame('Manchester Airport T2', $ret->destination_address);
    }

    public function test_confirmation_for_a_return_on_a_finished_job_shows_only_the_return(): void
    {
        $out = $this->outbound(['quoted_price' => 105, 'final_price' => 105, 'payment_status' => 'paid']);
        $ret = Booking::factory()->create([
            'vehicle_type_id' => $out->vehicle_type_id, 'customer_id' => $out->customer_id, 'status' => BookingStatus::Pending,
            'pickup_at' => now()->addDays(4)->setTime(18, 35), 'quoted_price' => 115, 'is_return_leg' => true,
            'linked_booking_id' => $out->id, 'journey_type' => 'return',
            'pickup_address' => 'Bessemer Park, Sheffield S9 1DZ', 'destination_address' => 'Manchester Airport T2',
        ]);
        $out->forceFill(['linked_booking_id' => $ret->id, 'journey_type' => 'return'])->save();

        $html = (new \App\Mail\BookingConfirmationMail($ret->fresh(), paid: false, payUrl: 'https://pay.example/x'))->render();
        $this->assertStringNotContainsString('Outbound journey', $html);
        $this->assertStringNotContainsString($out->pickup_at->format('D d M'), $html);
        $this->assertStringContainsString('115', $html);
    }
}
