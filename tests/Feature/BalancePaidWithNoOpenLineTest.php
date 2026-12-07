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
}
