<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 10 Dec 2026: creating the return of CET-65F12A crashed (500) because the copy kept the
 * outbound's UNIQUE driver_link_token. Production has these columns (their migrations
 * skip the test database), so add them here exactly as live has them.
 */
class ReturnLegUniqueTokensTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['driver_link_token', 'tip_token'] as $col) {
            if (! Schema::hasColumn('bookings', $col)) {
                Schema::table('bookings', fn (Blueprint $t) => $t->string($col, 64)->nullable()->unique());
            }
        }
    }

    public function test_a_return_of_a_job_with_a_driver_link_saves(): void
    {
        $admin = User::factory()->admin()->create();
        $out = Booking::factory()->create(['status' => BookingStatus::Complete, 'journey_type' => 'one_way',
            'pickup_at' => now()->subDays(2), 'pickup_address' => 'Bessemer Park, Sheffield', 'destination_address' => 'Manchester Airport']);
        $out->forceFill(['driver_link_token' => 'TSYvPZgHdIPK5ocbX7ojHN4UQIvry44ipTkzyk4U', 'tip_token' => 'tiptok123'])->save();

        // Quick "create return" path
        $this->actingAs($admin)->post(route('bookings.return-leg', $out), ['return_pickup_at' => now()->addDays(3)->format('Y-m-d\TH:i')])
            ->assertRedirect()->assertSessionHasNoErrors();
        $ret = Booking::find($out->fresh()->linked_booking_id);
        $this->assertNotNull($ret);
        $this->assertNull($ret->driver_link_token);
        $this->assertNull($ret->tip_token);
    }

    public function test_full_form_return_of_a_job_with_a_driver_link_saves(): void
    {
        $admin = User::factory()->admin()->create();
        $out = Booking::factory()->create(['status' => BookingStatus::Complete, 'journey_type' => 'one_way', 'quoted_price' => 105, 'payment_status' => 'paid',
            'pickup_at' => now()->subDays(2), 'pickup_address' => 'Bessemer Park, Sheffield S9 1DZ', 'destination_address' => 'Manchester Airport T2']);
        $out->forceFill(['driver_link_token' => 'TSYvPZgHdIPK5ocbX7ojHN4UQIvry44ipTkzyk4U'])->save();

        $this->actingAs($admin)->put(route('bookings.update', $out), [
            'customer_name' => $out->customer->name, 'customer_email' => 'k@example.com', 'vehicle_type_id' => $out->vehicle_type_id,
            'journey_type' => 'return', 'pickup_at' => $out->pickup_at->format('Y-m-d\TH:i'),
            'pickup_address' => $out->pickup_address, 'destination_address' => $out->destination_address, 'passengers' => 1,
            'return_pickup_at' => now()->addDays(4)->format('Y-m-d\TH:i'), 'payment_method' => 'card',
            'quoted_price' => '220', 'leg_price_out' => '105', 'leg_price_return' => '115', 'payment_status' => 'paid',
        ])->assertRedirect();
        $ret = Booking::find($out->fresh()->linked_booking_id);
        $this->assertNotNull($ret, 'the return was saved');
        $this->assertNull($ret->driver_link_token);
        $this->assertSame(105.0, (float) $out->fresh()->fareAmount());
        $this->assertSame(115.0, (float) $ret->fareAmount());
        $this->assertSame('pending', $ret->payment_status, 'a new return is never marked paid');
        $this->assertSame('paid', $out->fresh()->payment_status);
    }
}
