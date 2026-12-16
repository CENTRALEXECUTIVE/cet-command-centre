<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** "Call from office line": rings the admin first; the customer sees the landline (29 Nov 2026). */
class OfficeCallTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.twilio.sid' => 'AC_test', 'services.twilio.token' => 'tok', 'cet.office_caller_id' => '+441143998242']);
    }

    private function booking(): Booking
    {
        $c = Customer::factory()->create(['phone' => '07896 582970']);

        return Booking::factory()->create(['customer_id' => $c->id]);
    }

    public function test_it_rings_the_admin_first_and_shows_the_landline_to_the_customer(): void
    {
        Http::fake(['*' => Http::response(['sid' => 'CA1'], 201)]);
        $admin = User::factory()->admin()->create(['phone' => '07405 172435']);
        $b = $this->booking();

        $this->actingAs($admin)->from(route('bookings.show', $b))->post(route('bookings.office-call', $b))
            ->assertRedirect()->assertSessionHas('status');

        Http::assertSent(function ($r) {
            $d = $r->data();

            return str_contains($r->url(), 'Calls.json')
                && $d['To'] === '+447405172435'                       // admin's mobile rings first
                && $d['From'] === '+441143998242'
                && str_contains($d['Twiml'], 'callerId="+441143998242"') // customer sees the landline
                && str_contains($d['Twiml'], '+447896582970');
        });
        $this->assertDatabaseHas('proxy_events', ['booking_id' => $b->id, 'event_type' => 'office_call']);
    }

    public function test_unverified_landline_gives_a_clear_instruction(): void
    {
        Http::fake(['*' => Http::response(['code' => 21210, 'message' => 'not verified'], 400)]);
        $admin = User::factory()->admin()->create(['phone' => '07405 172435']);
        $b = $this->booking();

        $this->actingAs($admin)->post(route('bookings.office-call', $b))->assertSessionHas('error', fn ($m) => str_contains($m, 'Verified Caller IDs'));
        $this->assertDatabaseMissing('proxy_events', ['event_type' => 'office_call']);
    }

    public function test_admin_without_a_mobile_is_told_to_add_one(): void
    {
        Http::fake();
        $admin = User::factory()->admin()->create(['phone' => null]);
        $this->actingAs($admin)->post(route('bookings.office-call', $this->booking()))->assertSessionHas('error', fn ($m) => str_contains($m, 'mobile'));
        Http::assertNothingSent();
    }

    public function test_drivers_cannot_use_it(): void
    {
        $this->actingAs(User::factory()->driver()->create(['phone' => '07700900222']))
            ->post(route('bookings.office-call', $this->booking()))->assertForbidden();
    }

    public function test_the_button_shows_on_the_booking_page(): void
    {
        $admin = User::factory()->admin()->create(['phone' => '07405 172435']);
        $this->actingAs($admin)->get(route('bookings.show', $this->booking()))->assertOk()->assertSee('Call from office line');
    }
}
