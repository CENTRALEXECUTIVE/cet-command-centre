<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\User;
use App\Models\VehicleType;
use Database\Seeders\VehicleTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Directors, 2 Dec 2026: "Thank you for letting us know" made no sense to a customer
 * WE let down. The office picks the tone, and a cancellation kept as account credit
 * says so instead of promising a refund.
 */
class CancellationEmailToneTest extends TestCase
{
    use RefreshDatabase;

    private function booking(): Booking
    {
        $this->seed(VehicleTypeSeeder::class);
        $customer = Customer::create(['name' => 'Denise Test', 'phone' => '07700900901', 'email' => 'd@example.com']);
        $b = Booking::factory()->create([
            'reference' => 'CET-TONE1', 'customer_id' => $customer->id,
            'vehicle_type_id' => VehicleType::where('slug', 'executive')->value('id'),
            'status' => 'pending', 'payment_method' => 'card', 'payment_status' => 'paid', 'quoted_price' => 160,
            'pickup_at' => now()->addDays(3), 'pickup_address' => 'Manchester Airport', 'destination_address' => 'Sheffield S1 4LR',
        ]);
        $b->payments()->create(['method' => 'card', 'amount' => 160, 'status' => 'paid', 'paid_at' => now(), 'meta' => ['name' => 'Fare']]);

        return $b->fresh();
    }

    public function test_customer_cancel_keeps_thanks_and_shows_refund(): void
    {
        $b = $this->booking();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('bookings.cancel', $b), ['cancellation_reason' => 'Changed plans', 'cancelled_by' => 'customer']);

        $html = $this->get(route('bookings.cancellation-email.preview', $b))->assertOk()->getContent();
        $this->assertStringContainsString('Thank you for letting us know', $html);
        $this->assertStringContainsString('Refund of £160.00', $html);
    }

    public function test_our_fault_apologises_and_never_thanks(): void
    {
        $b = $this->booking();
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('bookings.cancel', $b), ['cancellation_reason' => 'Driver missed them', 'cancelled_by' => 'us']);
        $this->assertSame('us', $b->fresh()->meta['cancelled_by']);

        $html = $this->get(route('bookings.cancellation-email.preview', $b))->getContent();
        $this->assertStringNotContainsString('Thank you for letting us know', $html);
        $this->assertStringContainsString('very sorry that we let you down', $html);
        $this->assertStringContainsString('Refund of £160.00', $html);

        // Already cancelled bookings: the tone can be picked at preview time.
        $html = $this->get(route('bookings.cancellation-email.preview', $b).'?tone=customer')->getContent();
        $this->assertStringContainsString('Thank you for letting us know', $html);
    }

    public function test_kept_as_credit_says_credit_not_refund(): void
    {
        $b = $this->booking();
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('bookings.cancel', $b), ['cancellation_reason' => 'Rebooking later', 'keep_as_credit' => 1]);

        $html = $this->get(route('bookings.cancellation-email.preview', $b))->getContent();
        $this->assertStringContainsString('£160.00 kept as credit on your account', $html);
        $this->assertStringNotContainsString('Refund of', $html);
    }

    public function test_a_booking_for_someone_else_greets_the_booker_and_names_the_passenger(): void
    {
        $b = $this->booking();
        $b->customer->update(['name' => 'Claire Green']);
        $b->forceFill(['meta' => array_merge($b->meta ?? [], ['lead_name' => 'Bill Christensen', 'booked_by' => 'Claire Green'])])->save();
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('bookings.cancel', $b), ['cancellation_reason' => 'Trip off']);

        $html = $this->get(route('bookings.cancellation-email.preview', $b))->getContent();
        $this->assertStringContainsString('Dear Claire Green,', $html);
        $this->assertStringContainsString('the journey below for Bill Christensen has been cancelled', $html);
        $this->assertStringNotContainsString('Dear Bill', $html);
    }
}
