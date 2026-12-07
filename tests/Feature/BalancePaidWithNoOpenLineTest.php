<?php

namespace Tests\Feature;

use App\Models\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** CET-2B85BB, 7 Dec 2026: £138 paid from account credit, then £12 by card for a stop — page still said £12 owed. */
class BalancePaidWithNoOpenLineTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_card_balance_with_no_open_line_still_counts(): void
    {
        $b = Booking::factory()->create(['payment_method' => 'card', 'quoted_price' => 150, 'final_price' => 150, 'payment_status' => 'pending']);
        $b->payments()->create(['method' => 'account', 'amount' => 138, 'status' => 'paid', 'paid_at' => now()->subDay()]);
        $b = $b->fresh();
        $this->assertEqualsWithDelta(12.0, $b->transactionsAmountDue(), 0.001);

        $b->markFarePaid('sq_balance_12', 12, 'transfers');
        $b = $b->fresh();

        $this->assertEqualsWithDelta(0.0, $b->transactionsAmountDue(), 0.001);
        $this->assertSame('paid', $b->payment_status);
        $this->assertSame(1, $b->payments()->where('method', 'card')->where('status', 'paid')->count());

        // Running it again (page view) never adds a second line.
        $b->reconcileLedgerFromFarePaid();
        $this->assertSame(1, $b->fresh()->payments()->where('method', 'card')->count());
        $this->assertNull($b->fresh()->unpaidCardAmount());
    }

    public function test_opening_a_still_pending_job_with_card_money_settles_it(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $admin = \App\Models\User::factory()->create(['role' => 'admin']);
        // Credit first (as on CET-2B85BB), then the £12 card payment recorded on the booking.
        $b = Booking::factory()->create(['payment_method' => 'card', 'quoted_price' => 138, 'final_price' => 138, 'payment_status' => 'pending']);
        $b->payments()->create(['method' => 'account', 'amount' => 126, 'status' => 'paid', 'paid_at' => now()->subDay()]);
        $b->forceFill(['meta' => array_merge($b->fresh()->meta ?? [], ['square_payment' => ['id' => 'sq12', 'amount' => 12, 'at' => now()->toIso8601String(), 'history' => [['id' => 'sq12', 'amount' => 12]]],
            'paid_email_sent' => now()->toIso8601String(), 'paid_email_for' => 'sq12',
            'office_email_paid_sent' => now()->toIso8601String(), 'office_email_paid_for' => 'sq12', 'payment_alert_for' => 'sq12'])])->save();
        $this->assertEqualsWithDelta(12.0, $b->fresh()->transactionsAmountDue(), 0.001);

        $this->actingAs($admin)->get(route('bookings.show', $b))->assertOk()->assertDontSee('Balance owed £');

        $this->assertEqualsWithDelta(0.0, $b->fresh()->transactionsAmountDue(), 0.001);
        \Illuminate\Support\Facades\Mail::assertNothingSent(); // nothing goes out for an already-handled payment
    }
}
