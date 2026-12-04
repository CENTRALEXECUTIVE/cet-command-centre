<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\PhoneCall;
use App\Models\User;
use App\Models\WatchdogEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Directors, 4 Dec 2026: Sophie answers questions about a caller's OWN booking and
 * passes change/cancel requests to the office. She never changes anything.
 */
class SophieExistingBookingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cet.webhook_secret' => 'sek']);
        User::factory()->create(['role' => UserRole::Admin, 'is_super_admin' => true]);
    }

    private function booking(): Booking
    {
        $c = Customer::create(['name' => 'Jane Smith', 'phone' => '+447700900222', 'email' => 'jane@example.com']);

        return Booking::factory()->create(['customer_id' => $c->id, 'reference' => 'CET-SOPH01', 'status' => 'pending',
            'pickup_at' => now()->addDays(5)->setTime(6, 30), 'pickup_address' => '12 Ecclesall Road, Sheffield S11 8PE, UK',
            'destination_address' => 'Manchester Airport (MAN), Terminal 2', 'quoted_price' => 105, 'final_price' => null,
            'payment_method' => 'card', 'payment_status' => 'pending']);
    }

    public function test_finds_the_callers_booking_by_their_number_and_answers_safely(): void
    {
        $b = $this->booking();
        $r = $this->postJson(route('webhooks.voice-tools.my-booking', ['secret' => 'sek']), ['caller_id' => '+447700900222', 'conversation_id' => 'c1'])
            ->assertOk()->assertJsonPath('found', true);

        $row = $r->json('bookings.0');
        $this->assertSame('CET-SOPH01', $row['reference']);
        $this->assertSame('06:30', $row['pickup_time']);
        $this->assertNull($row['driver_first_name'], 'driver only close to the day');
        $this->assertStringContainsString('105.00', $row['payment']);
        $this->assertStringNotContainsString('7700900222', json_encode($r->json()), 'never returns phone numbers');
    }

    public function test_a_stranger_needs_reference_and_surname(): void
    {
        $this->booking();
        $this->postJson(route('webhooks.voice-tools.my-booking', ['secret' => 'sek']), ['caller_id' => '+447700900999', 'reference' => 'CET-SOPH01', 'conversation_id' => 'c2'])
            ->assertOk()->assertJsonPath('found', false);
        $this->postJson(route('webhooks.voice-tools.my-booking', ['secret' => 'sek']), ['caller_id' => '+447700900999', 'reference' => 'CET-SOPH01', 'surname' => 'Smith', 'conversation_id' => 'c2'])
            ->assertOk()->assertJsonPath('found', true);
    }

    public function test_change_request_goes_to_the_office_and_changes_nothing(): void
    {
        $b = $this->booking();
        $this->postJson(route('webhooks.voice-tools.change-request', ['secret' => 'sek']), [
            'booking_key' => $b->id, 'kind' => 'change', 'details' => 'Pickup at 07:00 instead', 'conversation_id' => 'c3',
        ])->assertOk()->assertJsonPath('saved', false); // not matched on this call yet

        $this->postJson(route('webhooks.voice-tools.my-booking', ['secret' => 'sek']), ['caller_id' => '+447700900222', 'conversation_id' => 'c3'])->assertOk();
        $this->postJson(route('webhooks.voice-tools.change-request', ['secret' => 'sek']), [
            'booking_key' => $b->id, 'kind' => 'change', 'details' => 'Pickup at 07:00 instead', 'conversation_id' => 'c3',
        ])->assertOk()->assertJsonPath('saved', true);

        $call = PhoneCall::where('call_sid', 'el-c3')->first();
        $this->assertTrue($call->needs_action);
        $this->assertStringContainsString('CHANGE request for CET-SOPH01: Pickup at 07:00 instead', $call->message);
        $this->assertSame('06:30', $b->fresh()->pickup_at->format('H:i'), 'nothing changed');
        $this->assertTrue(WatchdogEvent::where('event_type', 'customer_request')->where('severity', 'critical')->exists());
    }

    public function test_the_prompt_and_setup_page_include_the_new_tools(): void
    {
        $agent = app(\App\Services\Voice\PhoneAgent::class);
        $this->assertContains('my_booking', array_column($agent->tools(), 'name'));
        $this->assertContains('request_change', array_column($agent->tools(), 'name'));
        $this->assertStringContainsString('QUESTIONS ABOUT AN EXISTING BOOKING', $agent->system(null, 'elevenlabs'));

        $this->actingAs(User::where('is_super_admin', true)->first())->get(route('phone-calls.setup'))->assertOk()
            ->assertSee('my_booking')->assertSee('request_change');
    }
}
