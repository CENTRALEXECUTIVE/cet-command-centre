<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use App\Models\VehicleType;
use Database\Seeders\VehicleTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Edit saves the whole trip, and a shared field only changes on the return when
 * the office actually changed it. The form shows phone numbers laid out
 * ("07700 900999") while they're stored international ("+447700900999"), so an
 * untouched number must not count as "changed" and overwrite the return leg's
 * own lead passenger / contact number (QA 16 Dec 2026).
 */
class ReturnLegKeepsItsOwnNumbersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(VehicleTypeSeeder::class);
        Mail::fake();
    }

    private function payload(array $o = []): array
    {
        return array_merge([
            'customer_name' => 'Jane Booker', 'customer_phone' => '07700900123', 'customer_email' => 'jane@example.com',
            'lead_name' => 'Bob Traveller', 'lead_phone' => '07700900999',
            'vehicle_type_id' => VehicleType::where('slug', 'executive')->value('id'),
            'journey_type' => 'return',
            'pickup_at' => now()->addDays(5)->format('Y-m-d\TH:i'),
            'return_pickup_at' => now()->addDays(9)->format('Y-m-d\TH:i'),
            'pickup_address' => '41 Westbourne Road, Sheffield S10 2QT',
            'destination_address' => 'Manchester Airport, Manchester, UK',
            'passengers' => 2, 'suitcases' => 2, 'hand_luggage' => 1,
            'return_passengers' => 2, 'return_suitcases' => 2, 'return_hand_luggage' => 1, 'return_vehicle_type_id' => '',
            'payment_method' => 'card', 'quoted_price' => 220.00,
            'leg_price_out' => 105.00, 'leg_price_return' => 115.00,
            'privacy_consent' => '1',
        ], $o);
    }

    public function test_an_untouched_lead_number_on_the_outbound_does_not_overwrite_the_returns(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('bookings.store'), $this->payload())->assertRedirect();
        $out = Booking::where('is_return_leg', false)->firstOrFail();
        $ret = Booking::where('is_return_leg', true)->firstOrFail();
        $this->assertSame('+447700900999', $out->leadPhone());

        // The way back is someone else's mobile (set on the return's own page).
        $ret->forceFill(['meta' => array_merge($ret->meta ?? [], ['lead_phone' => '+447700900555'])])->save();

        // Edit the outbound, re-saving the number exactly as the form shows it.
        $this->actingAs($admin)->put(route('bookings.update', $out), $this->payload([
            'lead_phone' => '07700 900999', 'customer_phone' => '07700 900123',
        ]))->assertRedirect();

        $this->assertSame('+447700900999', $out->fresh()->leadPhone());
        $this->assertSame('+447700900555', $ret->fresh()->leadPhone(), 'the return keeps its own lead passenger number');
    }

    public function test_a_changed_lead_number_still_follows_to_the_return(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('bookings.store'), $this->payload())->assertRedirect();
        $out = Booking::where('is_return_leg', false)->firstOrFail();
        $ret = Booking::where('is_return_leg', true)->firstOrFail();

        $this->actingAs($admin)->put(route('bookings.update', $out), $this->payload([
            'lead_phone' => '07700 900777',
        ]))->assertRedirect();

        $this->assertSame('+447700900777', $out->fresh()->leadPhone());
        $this->assertSame('+447700900777', $ret->fresh()->leadPhone());
    }
}
