<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\DriverProfile;
use App\Models\Message;
use App\Models\User;
use App\Models\VehicleType;
use App\Models\WatchdogEvent;
use App\Services\Messaging\BookingNotifier;
use Database\Seeders\VehicleTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Directors, 17 Dec 2026 (CET-01949A, Steve Webster booked for Bob Feeser): driver
 * details go to the PASSENGER being met, not the booker; and a masked text that
 * can't be sent (Zee → Bob's US number, Twilio 21612) is reported as such.
 */
class PassengerDriverMessagesTest extends TestCase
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

    private function job(): Booking
    {
        $steve = Customer::factory()->create(['name' => 'Steve Webster', 'phone' => '+447800799157']);
        $zee = User::factory()->driver()->create(['name' => 'Zee', 'phone' => '07403117222']);
        DriverProfile::create(['user_id' => $zee->id, 'is_third_party' => true]);

        return Booking::factory()->forVehicleType(VehicleType::where('slug', 'executive')->first())->create([
            'customer_id' => $steve->id, 'driver_id' => $zee->id,
            'status' => BookingStatus::EnRoute->value, 'pickup_at' => now()->addHour(),
            'meta' => ['lead_name' => 'Bob Feeser', 'lead_phone' => '+12032740294', 'booker_name' => 'Steve Webster'],
        ]);
    }

    public function test_driver_details_go_to_the_passenger_and_confirmations_stay_with_the_booker(): void
    {
        $b = $this->job();

        $this->assertSame('+12032740294', $b->driverMessageNumber());
        $msg = app(BookingNotifier::class)->sendDriverDetails($b->fresh(['customer', 'driver']));
        $this->assertNotNull($msg);
        $this->assertSame('12032740294', $msg->intlPhone(), 'driver details → Bob');
        $this->assertStringContainsString('(passenger)', (string) $msg->recipientLabel());

        // An already-queued driver-details message follows the passenger too.
        $old = Message::create(['booking_id' => $b->id, 'channel' => 'whatsapp', 'direction' => 'outbound',
            'type' => 'driver_details', 'to_address' => '+447800799157', 'body' => 'x', 'status' => 'queued']);
        $this->assertSame('12032740294', $old->fresh()->intlPhone());

        // Anything else (a confirmation) still goes to the booker.
        $conf = Message::create(['booking_id' => $b->id, 'channel' => 'whatsapp', 'direction' => 'outbound',
            'type' => 'confirmation', 'to_address' => '+447800799157', 'body' => 'x', 'status' => 'queued']);
        $this->assertSame('447800799157', $conf->fresh()->intlPhone());
    }

    public function test_without_a_passenger_number_driver_details_go_to_the_customer_as_before(): void
    {
        $b = $this->job();
        $b->forceFill(['meta' => ['lead_name' => 'Bob Feeser']])->save();
        $this->assertSame('447800799157', \App\Support\Phone::wa($b->fresh()->driverMessageNumber()));
    }

    public function test_a_masked_text_that_cannot_be_sent_tells_the_driver_why_and_the_office(): void
    {
        $this->job();
        Http::fake(['api.twilio.com/*' => Http::response(['code' => 21612, 'message' => 'not reachable via SMS'], 400)]);

        $this->post(route('webhooks.sms'), ['secret' => 'test-secret', 'From' => '07403117222', 'Body' => 'Good morning, Bob!'])
            ->assertOk()
            ->assertSee('non-UK number', false)
            ->assertSee('Ring them on this same number', false);

        $e = WatchdogEvent::where('event_type', 'masked_message')->latest('id')->first();
        $this->assertNotNull($e);
        $this->assertStringContainsString('Text NOT delivered', $e->title);
        $this->assertNotNull($e->booking_id);
    }

    public function test_driver_details_to_a_foreign_passenger_come_from_the_office_with_one_number_to_ring(): void
    {
        $b = $this->job();
        $body = (string) app(BookingNotifier::class)->driverDetailsBody($b->fresh(['customer', 'driver']));

        $this->assertStringContainsString('This is the Central Executive Transfers office', $body);
        $this->assertStringContainsString('please *call* +441140000001', $body);
        $this->assertStringContainsString('Texts can\'t reach your number', $body);
    }

    public function test_driver_details_to_a_uk_passenger_are_unchanged(): void
    {
        $b = $this->job();
        $b->forceFill(['meta' => ['lead_name' => 'Bob Feeser', 'lead_phone' => '07700900123']])->save();
        $body = (string) app(BookingNotifier::class)->driverDetailsBody($b->fresh(['customer', 'driver']));

        $this->assertStringNotContainsString('This is the Central Executive Transfers office', $body);
        $this->assertStringNotContainsString('Texts can\'t reach', $body);
    }

    public function test_the_masked_transcript_offers_the_office_a_whatsapp_relay_for_a_foreign_passenger(): void
    {
        $b = $this->job();
        $super = User::factory()->admin()->create(['is_super_admin' => true]);
        Http::fake(['api.twilio.com/*' => Http::response(['messages' => [], 'calls' => []], 200)]);

        $r = $this->actingAs($super)->getJson(route('bookings.messages', $b))->assertOk();
        $relay = $r->json('relay');
        $this->assertNotNull($relay, 'a US passenger gets the relay');
        $this->assertStringStartsWith('https://wa.me/12032740294?text=', $relay['wa']);
        $this->assertStringContainsString('via the Central Executive Transfers office', $relay['prefix']);
        $this->assertStringContainsString('call +441140000001', $relay['suffix']);
    }

    public function test_no_relay_for_a_uk_passenger(): void
    {
        $b = $this->job();
        $b->forceFill(['meta' => ['lead_name' => 'Bob Feeser', 'lead_phone' => '07700900123']])->save();
        $super = User::factory()->admin()->create(['is_super_admin' => true]);
        Http::fake(['api.twilio.com/*' => Http::response(['messages' => [], 'calls' => []], 200)]);

        $this->assertNull($this->actingAs($super)->getJson(route('bookings.messages', $b))->assertOk()->json('relay'));
    }

    public function test_arrival_note_goes_by_the_passengers_number_not_the_bookers(): void
    {
        $b = $this->job();
        $b->forceFill(['pickup_address' => 'Manchester Airport (MAN), Terminal 2', 'flight_number' => 'DL5980'])->save();
        $n = app(BookingNotifier::class);
        $r = new \ReflectionMethod($n, 'airportArrivalBlock');
        $r->setAccessible(true);
        $block = (string) $r->invoke($n, $b->fresh(['customer', 'driver']));
        $this->assertStringContainsString('drop us a message here once you', $block, 'Bob (US) is told to message the office');
        $this->assertStringNotContainsString('message your driver directly', $block);
    }
}
