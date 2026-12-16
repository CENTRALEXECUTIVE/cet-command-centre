<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\DriverProfile;
use App\Models\User;
use App\Models\VehicleType;
use App\Services\Telephony\MaskingService;
use App\Support\Phone;
use Database\Seeders\VehicleTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The driver's masked line must read a stored number the same way the rest of the
 * system does. A website customer's UK landline typed without its 0 (1143998242)
 * is accepted as UK (no warning, not "foreign", so it goes on the masked line),
 * but the line dialled +1143998242 — a number that isn't theirs (QA 16 Dec 2026).
 */
class MaskingReadsNumbersLikePhoneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(VehicleTypeSeeder::class);
        config([
            'cet.webhook_secret' => 'test-secret',
            'services.twilio_masking.customer_line' => '+441140000001',
            'services.twilio_masking.driver_line' => '+441140000002',
            'services.twilio.sid' => 'AC_test',
            'services.twilio.token' => 'secret',
            'cet.ai_voice.masked_handover' => false,
        ]);
    }

    private function jobFor(string $customerPhone): Booking
    {
        $customer = Customer::factory()->create(['phone' => $customerPhone]);
        $driver = User::factory()->driver()->create(['phone' => '07700900222']);
        DriverProfile::create(['user_id' => $driver->id, 'is_third_party' => true]);

        return Booking::factory()->forVehicleType(VehicleType::where('slug', 'executive')->first())->create([
            'customer_id' => $customer->id,
            'driver_id' => $driver->id,
            'status' => BookingStatus::EnRoute->value,
            'pickup_at' => now()->addHour(),
        ]);
    }

    public function test_a_landline_stored_without_its_0_is_never_dialled_as_a_guess(): void
    {
        // 1143998242 could be Sheffield missing its 0 — the system won't guess (it used
        // to dial +1143998242). The office corrects the number; nobody wrong is rung.
        $this->jobFor('1143998242');
        $this->assertFalse(Phone::isForeign('1143998242'));

        $masking = app(MaskingService::class);
        $this->assertNull($masking->counterpartFor('07700900222'));
    }

    public function test_a_us_number_without_its_plus_1_is_dialled_as_us(): void
    {
        $this->jobFor('2125550123');
        $this->assertSame('+12125550123', app(MaskingService::class)->counterpartFor('07700900222'));
    }
}
