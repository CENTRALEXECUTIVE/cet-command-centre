<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\DriverProfile;
use App\Models\User;
use App\Models\VehicleType;
use App\Models\WatchdogEvent;
use App\Services\Telephony\MaskingService;
use Database\Seeders\VehicleTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 29 Nov 2026: six calls on a cover job showed only "Call on a masked line" and never connected. */
class MaskedCallNotConnectedTest extends TestCase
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
            'services.twilio.sid' => 'AC_test', 'services.twilio.token' => 'secret',
            'cet.ai_voice.masked_handover' => false, // these test the office-line fallback
        ]);
    }

    private function job(?string $driverPhone): Booking
    {
        $customer = Customer::factory()->create(['phone' => '07700900111']);
        $driver = User::factory()->driver()->create(['phone' => $driverPhone]);
        DriverProfile::create(['user_id' => $driver->id, 'is_third_party' => true]);

        return Booking::factory()->forVehicleType(VehicleType::where('slug', 'executive')->first())->create([
            'customer_id' => $customer->id, 'driver_id' => $driver->id,
            'status' => BookingStatus::EnRoute->value, 'pickup_at' => now()->addHour(),
        ]);
    }

    public function test_customer_call_with_no_driver_number_is_tied_to_the_booking(): void
    {
        $b = $this->job(null);
        $r = app(MaskingService::class)->resolve('07700900111');

        $this->assertSame('no_driver_number', $r['reason']);
        $this->assertTrue($r['booking']->is($b));
        $twiml = app(MaskingService::class)->dialTwiml($r, '+447700900111');
        $this->assertStringContainsString('Putting you through to the office', $twiml);
        $this->assertStringContainsString('callerId="+447700900111"', $twiml, 'the office sees who is calling');
    }

    public function test_the_office_is_told_which_booking_and_why(): void
    {
        $b = $this->job(null);
        User::factory()->admin()->create(['is_super_admin' => true]);
        $this->post(route('webhooks.voice'), ['secret' => 'test-secret', 'From' => '+447700900111', 'CallSid' => 'CA1'])->assertOk();
        $this->assertDatabaseHas('proxy_events', ['booking_id' => $b->id, 'event_type' => 'switchboard_call']);

        $ev = WatchdogEvent::where('event_type', 'masked_call')->latest('id')->first();
        $this->assertNotNull($ev);
        $this->assertStringContainsString('NOT connected', $ev->title);
        $this->assertStringContainsString($b->reference, $ev->title);
    }

    public function test_a_connected_call_still_bridges(): void
    {
        $this->job('07700900222');
        $r = app(MaskingService::class)->resolve('07700900111');
        $this->assertSame('+447700900222', $r['dial']);
    }

    public function test_an_unknown_caller_is_put_through_to_the_office_not_a_dead_end(): void
    {
        $this->job('07700900222');
        $twiml = app(MaskingService::class)->dialTwiml(app(MaskingService::class)->resolve('+251911000000'), '+251911000000');
        $this->assertStringContainsString('<Dial callerId="+251911000000">'.config('cet.office_call_number').'</Dial>', $twiml);
    }
}
