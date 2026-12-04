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
}
