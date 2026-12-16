<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use App\Models\VehicleType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Directors, 14 Dec 2026: S Class is a vehicle type for the OFFICE only. Customers
 * never see it; the office books it and puts the price in by hand.
 */
class SClassOfficeOnlyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([\Database\Seeders\VehicleTypeSeeder::class, \Database\Seeders\DirectorSeeder::class,
            \Database\Seeders\AirportSeeder::class, \Database\Seeders\RotationSeeder::class]);
    }

    public function test_s_class_is_office_only_quote_only_and_bookable_by_admins(): void
    {
        $s = VehicleType::ensureSClass();
        $this->assertSame($s->id, VehicleType::ensureSClass()->id); // idempotent

        $this->assertSame('backend', $s->fresh()->availability());
        $this->assertTrue($s->isQuoteOnly());
        $this->assertFalse((bool) $s->affects_rotation);
        // Office sees it; corporate clients and customers never do.
        $this->assertTrue(VehicleType::forOffice(true)->whereKey($s->id)->exists());
        $this->assertFalse(VehicleType::forOffice(false)->whereKey($s->id)->exists());
        $this->assertFalse(VehicleType::where('is_active', true)->whereKey($s->id)->exists());

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('bookings.create'))->assertOk()->assertSee('S Class');

        $this->actingAs($admin)->post(route('bookings.store'), [
            'customer_name' => 'Jo Smith', 'customer_phone' => '07700900123', 'customer_email' => 'jo@example.com',
            'vehicle_type_id' => $s->id, 'journey_type' => 'one_way',
            'pickup_at' => now()->addDays(2)->format('Y-m-d\\TH:i'),
            'pickup_address' => '12 Fargate, Sheffield', 'destination_address' => 'Manchester Airport',
            'passengers' => 2, 'luggage' => 2, 'payment_method' => 'card', 'privacy_consent' => '1',
            'quoted_price' => 350,
        ])->assertSessionHasNoErrors();
        $b = Booking::latest('id')->first();
        $this->assertSame($s->id, $b->vehicle_type_id);
        $this->assertEquals(350.0, $b->fareAmount());
    }

    public function test_an_office_switch_in_settings_is_never_overwritten(): void
    {
        VehicleType::ensureSClass();
        $meta = (array) \App\Models\Setting::get('vehicle_meta', []);
        $meta['s-class']['availability'] = 'off';
        \App\Models\Setting::set('vehicle_meta', $meta, 'json', 'fleet');

        $this->assertSame('off', VehicleType::ensureSClass()->fresh()->availability());
    }
}
