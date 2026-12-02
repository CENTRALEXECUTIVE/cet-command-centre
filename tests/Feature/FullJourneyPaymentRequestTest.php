<?php

namespace Tests\Feature;

use App\Mail\BookingConfirmationMail;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Directors, 2 Dec 2026 (Matt Carr): see and request the FULL journey amount in one go. */
class FullJourneyPaymentRequestTest extends TestCase
{
    use RefreshDatabase;

    private function trip(): array
    {
        $c = Customer::factory()->create(['name' => 'Matt Carr', 'email' => 'matt@example.com', 'phone' => '+447700900777']);
        $o = Booking::factory()->create(['customer_id' => $c->id, 'quoted_price' => 105, 'final_price' => null, 'payment_method' => 'card', 'payment_status' => 'pending', 'status' => 'pending', 'pickup_at' => now()->addDays(4)]);
        $r = Booking::factory()->create(['customer_id' => $c->id, 'quoted_price' => 115, 'final_price' => null, 'payment_method' => 'card', 'payment_status' => 'pending', 'status' => 'pending', 'pickup_at' => now()->addDays(8), 'is_return_leg' => true, 'linked_booking_id' => $o->id]);
        $o->forceFill(['linked_booking_id' => $r->id])->save();

        return [$o->fresh(), $r->fresh()];
    }

    public function test_the_booking_page_shows_the_full_journey_amount(): void
    {
        [$o] = $this->trip();
        $this->assertSame(220.0, $o->tripAmountDue()['total']);

        $this->actingAs(User::factory()->admin()->create())->get(route('bookings.show', $o))->assertOk()
            ->assertSee('Full journey — £220.00 due')
            ->assertSee('Email payment request — £220.00')
            ->assertSee('WhatsApp full amount');
    }

    public function test_emailing_the_request_sends_one_link_for_the_whole_trip(): void
    {
        Mail::fake();
        [$o] = $this->trip();

        $this->actingAs(User::factory()->admin()->create())->post(route('bookings.email-payment-request', $o))->assertRedirect();

        Mail::assertSent(BookingConfirmationMail::class, fn ($m) => $m->payUrl !== null && $m->hasTo('matt@example.com'));
    }

    public function test_a_paid_return_leaves_only_the_outbound_and_hides_the_box(): void
    {
        [$o, $r] = $this->trip();
        $r->payments()->create(['method' => 'card', 'amount' => 115, 'status' => 'paid', 'paid_at' => now()]);
        $r->forceFill(['payment_status' => 'paid'])->save();

        $this->assertSame(105.0, $o->fresh()->tripAmountDue()['total']);
        $this->actingAs(User::factory()->admin()->create())->get(route('bookings.show', $o))->assertDontSee('Full journey — ');
    }
}
