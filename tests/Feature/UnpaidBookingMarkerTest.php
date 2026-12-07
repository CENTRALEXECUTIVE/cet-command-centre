<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Directors, 4 Dec 2026 (Matt Carr): an unpaid card job carries a big marker everywhere. */
class UnpaidBookingMarkerTest extends TestCase
{
    use RefreshDatabase;

    private function job(array $o = []): Booking
    {
        $c = Customer::create(['name' => 'Matt Carr', 'email' => 'matt@example.com']);

        return Booking::factory()->create($o + ['customer_id' => $c->id, 'status' => 'pending', 'quoted_price' => 105,
            'final_price' => null, 'payment_method' => 'card', 'payment_status' => 'pending', 'pickup_at' => now()->addDays(2)]);
    }

    public function test_an_unpaid_card_job_shows_the_marker_on_page_list_and_board(): void
    {
        // Midday, so "2 hours from now" is still today on the dispatch board (it failed after 22:00).
        $this->travelTo(now()->setTime(12, 0));
        $b = $this->job();
        $this->assertSame(105.0, $b->unpaidCardAmount());
        $admin = User::factory()->admin()->create();

        $page = $this->actingAs($admin)->get(route('bookings.show', $b))->assertOk()
            ->assertSee('NOT PAID: £105.00 owed')->assertSee("Don't carry out this job until it's paid", false)->getContent();
        if ($d = getenv('CET_SHOT_DIR')) {
            file_put_contents($d.'/unpaid.html', $page);
        }
        $this->get(route('bookings.index'))->assertOk()->assertSee('UNPAID £105');
        // The dispatch board lists today's jobs.
        $b->forceFill(['pickup_at' => now()->addHours(2)])->save();
        $this->get(route('despatch.board'))->assertOk()->assertSee('UNPAID £105');
    }

    public function test_no_marker_when_paid_cash_account_or_finished(): void
    {
        $paid = $this->job(['payment_status' => 'paid']);
        $paid->payments()->create(['method' => 'card', 'amount' => 105, 'status' => 'paid', 'paid_at' => now()]);
        $this->assertNull($paid->fresh()->unpaidCardAmount());
        $this->assertNull($this->job(['payment_method' => 'cash'])->unpaidCardAmount());
        $this->assertNull($this->job(['payment_method' => 'account'])->unpaidCardAmount());
        $this->assertNull($this->job(['status' => 'complete'])->unpaidCardAmount());
        $this->assertNull($this->job(['quoted_price' => null])->unpaidCardAmount());
    }

    public function test_a_paid_job_whose_price_went_up_shows_the_balance_not_not_paid(): void
    {
        // Claire, 4 Dec 2026: paid £105, then a £10 stop was added.
        $b = $this->job(['payment_status' => 'paid']);
        $b->payments()->create(['method' => 'card', 'amount' => 105, 'status' => 'paid', 'paid_at' => now()]);
        $b->forceFill(['quoted_price' => 115])->save();
        $b = $b->fresh();
        $this->assertEqualsWithDelta(10.0, (float) $b->unpaidCardAmount(), 0.01);

        $this->actingAs(User::factory()->admin()->create())->get(route('bookings.show', $b))->assertOk()
            ->assertSee('Balance owed £10.00')->assertSee('Paid £105.00 of £115.00')
            ->assertSee('#email-payment-request', false)->assertDontSee('NOT PAID:');
    }

    public function test_a_cover_job_is_never_marked_not_paid(): void
    {
        // Silverline, 5 Dec 2026: the passenger paid the other company, which owes us.
        $b = $this->job(['meta' => ['cover_for' => ['name' => 'Silverline Ltd', 'amount' => 60]]]);
        $this->assertNull($b->unpaidCardAmount());
        $this->actingAs(User::factory()->admin()->create())->get(route('bookings.show', $b))->assertOk()
            ->assertDontSee('NOT PAID:')->assertDontSee('Balance owed £');
    }

    public function test_waiting_on_a_cover_job_goes_on_the_operators_invoice(): void
    {
        $b = $this->job(['status' => 'complete', 'meta' => ['cover_for' => ['name' => 'Silverline Ltd', 'amount' => 60],
            'waiting' => ['billable_minutes' => 30, 'grace_minutes' => 0, 'recorded_at' => now()->toIso8601String()]]]);
        $wait = $b->waitingCharge();
        $this->assertGreaterThan(0, $wait);
        $this->assertEqualsWithDelta(60 + $wait, (float) $b->coverForAmount(), 0.01);
        // No waiting: just the agreed £60.
        $this->assertEqualsWithDelta(60.0, (float) $this->job(['meta' => ['cover_for' => ['name' => 'Silverline Ltd', 'amount' => 60]]])->coverForAmount(), 0.01);
    }
}
