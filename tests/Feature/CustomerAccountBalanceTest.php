<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\User;
use App\Services\Accounts\CustomerAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Directors, 2 Dec 2026: hold money as credit; record money owed; use it on the next booking. */
class CustomerAccountBalanceTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create(['is_super_admin' => true]);
    }

    public function test_office_adds_credit_and_money_owed_on_the_customer_page(): void
    {
        $admin = $this->admin();
        $milton = Customer::factory()->create(['name' => 'Milton Stewart']);
        $andrea = Customer::factory()->create(['name' => 'Andrea Llamazares']);

        $this->actingAs($admin)->post(route('customers.account.store', $milton), ['type' => 'credit', 'amount' => 220, 'reason' => 'Paid to hold May holiday price'])->assertRedirect();
        $this->actingAs($admin)->post(route('customers.account.store', $andrea), ['type' => 'owes', 'amount' => 150, 'reason' => 'Soiling charge'])->assertRedirect();

        $this->assertSame(220.0, $milton->accountBalance());
        $this->assertSame(-150.0, $andrea->accountBalance());
        $this->actingAs($admin)->get(route('customers.show', $milton))->assertSee('£220.00 in credit');
        $this->actingAs($admin)->get(route('customers.show', $andrea))->assertSee('owes £150.00');
    }

    public function test_credit_is_used_on_a_card_booking_and_comes_off_the_balance(): void
    {
        $admin = $this->admin();
        $c = Customer::factory()->create(['name' => 'Milton Stewart']);
        app(CustomerAccount::class)->add($c, 220, 'Paid ahead');
        $b = Booking::factory()->create(['customer_id' => $c->id, 'quoted_price' => 200, 'final_price' => null, 'payment_method' => 'card', 'payment_status' => 'pending']);

        $this->actingAs($admin)->get(route('bookings.show', $b))->assertSee('£220.00 credit on account')->assertSee('Use £200.00 on this booking');
        $this->actingAs($admin)->post(route('bookings.use-credit', $b))->assertRedirect();

        $b->refresh()->load('payments');
        $this->assertSame('paid', $b->payment_status);
        $this->assertSame(20.0, $c->accountBalance(), 'only what was due came off');
        $this->assertTrue($b->payments->contains(fn ($p) => ($p->meta['credit'] ?? false) && (float) $p->amount === 200.0));
    }

    public function test_credit_on_a_cash_job_lowers_what_the_driver_collects(): void
    {
        $c = Customer::factory()->create();
        app(CustomerAccount::class)->add($c, 50, 'Credit');
        $b = Booking::factory()->create(['customer_id' => $c->id, 'quoted_price' => 120, 'final_price' => null, 'payment_method' => 'cash', 'payment_status' => 'pending']);

        app(CustomerAccount::class)->useCredit($b->load('payments'));

        $this->assertSame(70.0, (float) $b->fresh()->cashDueToDriver(), 'driver collects £120 − £50 credit');
    }

    public function test_money_owed_shows_a_warning_and_can_go_on_the_bill(): void
    {
        $admin = $this->admin();
        $c = Customer::factory()->create(['name' => 'Andrea Llamazares']);
        app(CustomerAccount::class)->add($c, -150, 'Soiling charge');
        $b = Booking::factory()->create(['customer_id' => $c->id, 'quoted_price' => 60, 'final_price' => null, 'payment_method' => 'card']);

        $this->actingAs($admin)->get(route('bookings.show', $b))->assertSee('owes £150.00')->assertSee("Don't carry out this job until it's paid", false);
        $this->actingAs($admin)->post(route('bookings.charge-owed', $b))->assertRedirect();

        $this->assertSame(0.0, $c->accountBalance());
        $b->refresh()->load('payments');
        $this->assertSame(210.0, (float) $b->transactionsAmountDue(), '£60 fare + £150 owed');
    }

    public function test_cancelling_with_keep_as_credit_moves_what_was_paid_onto_the_account(): void
    {
        $admin = $this->admin();
        $c = Customer::factory()->create(['name' => 'Claire Green']);
        $b = Booking::factory()->create(['customer_id' => $c->id, 'quoted_price' => 132, 'final_price' => null, 'payment_method' => 'card', 'status' => BookingStatus::Pending->value]);
        $b->payments()->create(['method' => 'card', 'amount' => 132, 'status' => 'paid', 'paid_at' => now()]);

        $this->actingAs($admin)->post(route('bookings.cancel', $b), ['cancellation_reason' => 'Customer cancelled', 'keep_as_credit' => 1])
            ->assertRedirect()->assertSessionHas('status', fn ($m) => str_contains($m, '£132.00 kept as account credit'));

        $this->assertSame(132.0, $c->accountBalance());
    }

    public function test_cancelling_two_legs_one_at_a_time_credits_the_trip_once(): void
    {
        $admin = $this->admin();
        $c = Customer::factory()->create(['name' => 'Claire Green']);
        $out = Booking::factory()->create(['customer_id' => $c->id, 'quoted_price' => 132, 'final_price' => null, 'payment_method' => 'card', 'status' => BookingStatus::Pending->value, 'pickup_at' => now()->addDays(5)]);
        $ret = Booking::factory()->create(['customer_id' => $c->id, 'quoted_price' => 132, 'final_price' => null, 'payment_method' => 'card', 'status' => BookingStatus::Pending->value, 'pickup_at' => now()->addDays(8), 'is_return_leg' => true, 'linked_booking_id' => $out->id]);
        $out->forceFill(['linked_booking_id' => $ret->id])->save();
        $out->payments()->create(['method' => 'card', 'amount' => 264, 'status' => 'paid', 'paid_at' => now()]);

        // Forgot to tick "whole trip": cancels the outbound, then the return separately.
        $this->actingAs($admin)->post(route('bookings.cancel', $out), ['cancellation_reason' => 'Customer cancelled', 'keep_as_credit' => 1]);
        $this->actingAs($admin)->post(route('bookings.cancel', $ret->fresh()), ['cancellation_reason' => 'Customer cancelled', 'keep_as_credit' => 1]);

        $this->assertSame(264.0, $c->accountBalance());

        // Pressing it again never adds more.
        app(CustomerAccount::class)->creditFromCancellation($ret->fresh(), collect([$ret->fresh()]), $admin);
        $this->assertSame(264.0, $c->fresh()->accountBalance());
    }

    public function test_a_return_paid_once_on_the_outbound_is_credited_once(): void
    {
        // Claire, 2 Dec 2026: £264 paid on the outbound, the return just flagged "paid".
        // It credited £402 (264 + the return's £138). Must be £264.
        $admin = $this->admin();
        $c = Customer::factory()->create(['name' => 'Claire Green']);
        $out = Booking::factory()->create(['customer_id' => $c->id, 'quoted_price' => 132, 'final_price' => null, 'payment_method' => 'card', 'payment_status' => 'paid', 'status' => BookingStatus::Pending->value, 'pickup_at' => now()->addDays(5)]);
        $ret = Booking::factory()->create(['customer_id' => $c->id, 'quoted_price' => 138, 'final_price' => null, 'payment_method' => 'card', 'payment_status' => 'paid', 'status' => BookingStatus::Pending->value, 'pickup_at' => now()->addDays(6), 'is_return_leg' => true, 'linked_booking_id' => $out->id]);
        $out->forceFill(['linked_booking_id' => $ret->id])->save();
        $out->payments()->create(['method' => 'card', 'amount' => 264, 'status' => 'paid', 'paid_at' => now()]);

        $this->actingAs($admin)->post(route('bookings.cancel', $out), ['cancellation_reason' => 'Customer cancelled', 'cancel_trip' => 1, 'keep_as_credit' => 1]);
        $this->assertSame(264.0, $c->accountBalance());

        $html = $this->get(route('bookings.cancellation-email.preview', $out))->getContent();
        $this->assertStringContainsString('£264.00 kept as credit', $html);
    }

    public function test_an_over_credited_trip_is_corrected_with_a_visible_line(): void
    {
        $c = Customer::factory()->create(['name' => 'Claire Green']);
        $out = Booking::factory()->create(['customer_id' => $c->id, 'quoted_price' => 132, 'final_price' => null, 'payment_method' => 'card', 'payment_status' => 'paid', 'status' => BookingStatus::Cancelled->value, 'meta' => ['kept_as_credit' => true]]);
        $ret = Booking::factory()->create(['customer_id' => $c->id, 'quoted_price' => 138, 'final_price' => null, 'payment_method' => 'card', 'payment_status' => 'paid', 'status' => BookingStatus::Cancelled->value, 'is_return_leg' => true, 'linked_booking_id' => $out->id, 'meta' => ['kept_as_credit' => true]]);
        $out->forceFill(['linked_booking_id' => $ret->id])->save();
        $out->payments()->create(['method' => 'card', 'amount' => 264, 'status' => 'paid', 'paid_at' => now()]);
        app(CustomerAccount::class)->add($c, 402, 'Credit from cancelled X and Y (no refund)', $out);

        $this->assertSame(138.0, app(CustomerAccount::class)->correctOverCredit($out->fresh()));
        $this->assertSame(264.0, $c->accountBalance());
        // Running it again changes nothing.
        $this->assertSame(0.0, app(CustomerAccount::class)->correctOverCredit($out->fresh()));
    }

    public function test_a_booking_by_someone_who_owes_alerts_the_office(): void
    {
        $this->admin();
        $c = Customer::factory()->create(['name' => 'Andrea Llamazares']);
        app(CustomerAccount::class)->add($c, -150, 'Soiling charge');
        Booking::factory()->create(['customer_id' => $c->id]);

        $this->assertDatabaseHas('watchdog_events', ['event_type' => 'customer_balance', 'severity' => 'critical']);
    }
}
