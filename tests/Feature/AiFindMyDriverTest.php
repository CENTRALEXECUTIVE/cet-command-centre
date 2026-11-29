<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\DriverProfile;
use App\Models\PhoneCall;
use App\Models\User;
use App\Models\VehicleType;
use App\Models\WatchdogEvent;
use App\Services\Voice\PhoneAgent;
use Database\Seeders\VehicleTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** 29 Nov 2026: a passenger rang the masked line from a phone not on the booking and never reached the driver. */
class AiFindMyDriverTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(VehicleTypeSeeder::class);
        config([
            'cet.webhook_secret' => 'sek',
            'services.twilio_masking.customer_line' => '+447575583899',
            'services.twilio_masking.driver_line' => '+447576574083',
            'services.twilio.sid' => 'AC_test', 'services.twilio.token' => 'secret',
            'cet.ai_voice.enabled' => true,
        ]);
        Http::fake();
    }

    private function denise(): Booking
    {
        $c = Customer::factory()->create(['name' => 'Denise Glover', 'phone' => '+447896582970']);
        $d = User::factory()->driver()->create(['name' => 'Ansar', 'phone' => '+447711857575']);
        DriverProfile::create(['user_id' => $d->id, 'is_third_party' => true]);

        return Booking::factory()->forVehicleType(VehicleType::where('slug', 'executive')->first())->create([
            'customer_id' => $c->id, 'driver_id' => $d->id, 'status' => BookingStatus::Allocated->value,
            'pickup_at' => now()->addMinutes(10), 'pickup_address' => 'Manchester Airport T2, M90 1QX',
            'flight_number' => 'ET 728', 'reference' => 'CET-4E07C0',
        ]);
    }

    public function test_an_unknown_caller_on_the_passenger_line_goes_to_the_ai_agent(): void
    {
        $this->denise();
        $xml = $this->post(route('webhooks.voice'), ['secret' => 'sek', 'From' => '+447853162124', 'To' => '+447575583899', 'CallSid' => 'CA1'])
            ->assertOk()->getContent();
        $this->assertStringContainsString('<Redirect', $xml);
        $this->assertStringContainsString('via=masked-customer', $xml);

        $hello = $this->post(route('webhooks.ai-voice', ['secret' => 'sek', 'via' => 'masked-customer']), ['From' => '+447853162124', 'CallSid' => 'CA1'])->getContent();
        $this->assertStringContainsString('help you reach your driver', $hello);
        $this->assertStringContainsString('[via:masked-customer]', json_encode(PhoneCall::first()->transcript));
    }

    public function test_the_driver_line_hands_over_as_a_driver_call(): void
    {
        $xml = $this->post(route('webhooks.voice'), ['secret' => 'sek', 'From' => '+447526599841', 'To' => '+447576574083'])->getContent();
        $this->assertStringContainsString('via=masked-driver', $xml);
    }

    public function test_finding_the_booking_needs_a_name_plus_one_more_detail(): void
    {
        $b = $this->denise();
        $agent = app(PhoneAgent::class);
        $call = PhoneCall::create(['call_sid' => 'CA2', 'from_number' => '+447853162124', 'status' => 'active']);

        [$r] = $agent->runTool($call, 'find_my_booking', ['name' => 'Glover']);
        $this->assertFalse($r['found'], 'a name alone is not enough');

        [$r] = $agent->runTool($call, 'find_my_booking', ['name' => 'Glover', 'flight_number' => 'ET728']);
        $this->assertTrue($r['found']);
        $this->assertSame('Ansar', $r['driver_first_name']);
        $this->assertTrue($r['can_connect_to_driver']);
        $this->assertStringNotContainsString('7711857575', json_encode($r), 'never a phone number');
        $this->assertSame($b->id, $call->booking_id);

        [$r2, $action] = $agent->runTool($call, 'connect_to_driver', ['booking_key' => $b->id]);
        $this->assertSame('dial_driver', $action);
    }

    public function test_the_callers_own_number_matches_straight_away(): void
    {
        $this->denise();
        $call = PhoneCall::create(['call_sid' => 'CA3', 'from_number' => '07896 582970', 'status' => 'active']);
        [$r] = app(PhoneAgent::class)->runTool($call, 'find_my_booking', []);
        $this->assertTrue($r['found']);
    }

    public function test_it_cannot_connect_to_a_booking_it_did_not_match(): void
    {
        $b = $this->denise();
        $call = PhoneCall::create(['call_sid' => 'CA4', 'from_number' => '+447000000000', 'status' => 'active']);
        [$r, $action] = app(PhoneAgent::class)->runTool($call, 'connect_to_driver', ['booking_key' => $b->id]);
        $this->assertSame('continue', $action);
        $this->assertFalse($r['connected']);
    }

    public function test_driver_not_answering_texts_the_driver_and_alerts_the_office(): void
    {
        $b = $this->denise();
        User::factory()->admin()->create(['is_super_admin' => true]);
        PhoneCall::create(['call_sid' => 'CA5', 'from_number' => '+447853162124', 'status' => 'active', 'booking_id' => $b->id]);

        $xml = $this->post(route('webhooks.ai-voice.dial-driver-done', ['secret' => 'sek']), ['CallSid' => 'CA5', 'DialCallStatus' => 'no-answer'])->getContent();

        $this->assertStringContainsString('urgent message', $xml);
        $this->assertStringContainsString('<Gather', $xml, 'keeps helping the caller');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'Messages.json') && str_contains((string) $r->body(), '7711857575'));
        $this->assertTrue(WatchdogEvent::where('event_type', 'ai_call')->where('severity', 'critical')->exists());
        $this->assertTrue((bool) PhoneCall::where('call_sid', 'CA5')->first()->needs_action);
    }

    public function test_surname_and_rough_pickup_time_is_enough_without_a_flight_number(): void
    {
        $b = $this->denise();
        $call = PhoneCall::create(['call_sid' => 'CA6', 'from_number' => '+447000000001', 'status' => 'active']);
        $when = $b->pickup_at->copy()->timezone(config('app.timezone'))->addMinutes(15)->format('H:i');
        [$r] = app(PhoneAgent::class)->runTool($call, 'find_my_booking', ['name' => 'Glover', 'pickup_time' => $when]);
        $this->assertTrue($r['found']);

        $far = $b->pickup_at->copy()->timezone(config('app.timezone'))->addHours(3)->format('H:i');
        [$r] = app(PhoneAgent::class)->runTool($call, 'find_my_booking', ['name' => 'Glover', 'pickup_time' => $far]);
        $this->assertFalse($r['found'], 'hours out is not a match');
    }
}
