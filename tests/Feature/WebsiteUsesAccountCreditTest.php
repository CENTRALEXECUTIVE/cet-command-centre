<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\CorporateAccount;
use App\Models\CorporateContact;
use App\Models\Customer;
use App\Models\User;
use App\Models\VehicleType;
use App\Services\Accounts\CustomerAccount;
use Database\Seeders\VehicleTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Directors, 2 Dec 2026: a customer holding credit (Claire / JELD-WEN, £264 from a
 * cancelled trip) books on the website and the credit comes off automatically.
 */
class WebsiteUsesAccountCreditTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(VehicleTypeSeeder::class);
        $account = CorporateAccount::create(['name' => 'JELD-WEN', 'account_code' => '2001', 'slug' => 'jeld-wen', 'is_active' => true, 'payment_terms_days' => 30]);
        CorporateContact::create(['corporate_account_id' => $account->id, 'name' => 'Claire Green', 'email' => 'claire@example.com', 'is_primary' => true]);
        $this->customer = Customer::create(['name' => 'Claire Green', 'email' => 'claire@example.com', 'phone' => '07700900555', 'corporate_account_id' => $account->id]);
    }

    private function book(array $extra = [], bool $signedIn = true)
    {
        $req = $signedIn ? $this->withSession(['widget_customer_id' => $this->customer->id]) : $this;

        return $req->post(route('widget.book.store'), array_merge([
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',
            'destination_address' => 'Manchester Airport',
            'pickup_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
            'vehicle_type_id' => VehicleType::where('slug', 'executive')->value('id'), 'passengers' => 1,
            'customer_name' => 'Claire Green', 'customer_email' => 'claire@example.com', 'customer_phone' => '07700900555',
            'payment_method' => 'account',
        ], $extra));
    }

    public function test_an_account_booking_uses_the_credit_automatically(): void
    {
        app(CustomerAccount::class)->add($this->customer, 264, 'Credit from cancelled CET-1A and CET-1B (no refund)');

        $res = $this->book()->assertOk();
        $b = Booking::firstWhere('source', 'web');
        $price = (float) $b->amountPayable();
        $this->assertGreaterThan(0, $price);

        $this->assertSame(round($price, 2), CustomerAccount::creditOn($b->fresh('payments')));
        $this->assertSame(round(264 - $price, 2), $this->customer->accountBalance());
        $this->assertEqualsWithDelta(0.0, (float) $b->fresh('payments')->transactionsAmountDue(), 0.01);
        $res->assertSee('credit from your account has been taken off this booking', false);
    }

    public function test_credit_smaller_than_the_fare_only_takes_what_there_is(): void
    {
        app(CustomerAccount::class)->add($this->customer, 20, 'Credit from cancelled X (no refund)');
        $this->book()->assertOk();
        $b = Booking::firstWhere('source', 'web')->fresh('payments');

        $this->assertSame(20.0, CustomerAccount::creditOn($b));
        $this->assertSame(0.0, $this->customer->accountBalance());
        $this->assertEqualsWithDelta((float) $b->amountPayable() - 20, (float) $b->transactionsAmountDue(), 0.01);
    }

    public function test_a_return_uses_credit_on_both_legs_until_it_runs_out(): void
    {
        app(CustomerAccount::class)->add($this->customer, 264, 'Credit from cancelled X (no refund)');
        $this->book([
            'journey_type' => 'return',
            'return_pickup_at' => now()->addDays(3)->addHour()->format('Y-m-d\TH:i'),
            'flight_number' => 'BA1368', 'flight_landing_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
        ])->assertOk();
        $this->assertSame(2, Booking::where('source', 'web')->count());

        $legs = Booking::where('source', 'web')->with('payments')->get();
        $used = round($legs->sum(fn ($b) => CustomerAccount::creditOn($b)), 2);
        $this->assertGreaterThan(0, $used);
        // £264 covers an Executive return to Manchester Airport: both legs use it.
        $this->assertTrue($legs->every(fn ($b) => CustomerAccount::creditOn($b) > 0));
        $this->assertEqualsWithDelta(264 - $used, $this->customer->accountBalance(), 0.01);
        $this->assertGreaterThanOrEqual(0, $this->customer->accountBalance());
    }

    public function test_no_credit_means_nothing_changes(): void
    {
        $this->book()->assertOk()->assertDontSee('credit from your account', false);
        $this->assertSame(0.0, CustomerAccount::creditOn(Booking::firstWhere('source', 'web')->fresh('payments')));
    }

    public function test_a_card_booking_pays_only_what_is_left(): void
    {
        app(CustomerAccount::class)->add($this->customer, 30, 'Credit from cancelled X (no refund)');
        $this->book(['payment_method' => 'card'], signedIn: false)->assertOk();
        $b = Booking::firstWhere('source', 'web')->fresh('payments');

        $this->assertSame(30.0, CustomerAccount::creditOn($b));
        $this->assertEqualsWithDelta((float) $b->amountPayable() - 30, (float) $b->transactionsAmountDue(), 0.01);
    }

    public function test_cancelling_a_booking_paid_with_credit_puts_the_credit_back(): void
    {
        app(CustomerAccount::class)->add($this->customer, 264, 'Credit from cancelled X (no refund)');
        $this->book()->assertOk();
        $b = Booking::firstWhere('source', 'web');

        $this->actingAs(User::factory()->admin()->create())
            ->post(route('bookings.cancel', $b), ['cancellation_reason' => 'Changed plans'])->assertRedirect();

        $this->assertSame(264.0, $this->customer->fresh()->accountBalance());
        $html = $this->get(route('bookings.cancellation-email.preview', $b))->getContent();
        $this->assertStringNotContainsString('Refund of', $html);
        $this->assertStringContainsString('kept as credit on your account', $html);
    }

    public function test_the_monthly_account_invoice_takes_the_credit_off(): void
    {
        app(CustomerAccount::class)->add($this->customer, 60, 'Credit from cancelled X (no refund)');
        $this->book()->assertOk();
        $b = Booking::firstWhere('source', 'web');
        $b->forceFill(['status' => 'complete', 'payment_status' => 'pending'])->save();

        $net = (float) ($b->final_price ?? $b->quoted_price);
        $invoice = app(\App\Services\Payments\InvoiceService::class)
            ->generateForAccount($b->corporateAccount, now()->startOfMonth()->subMonth(), now()->addMonths(2));

        $this->assertNotNull($invoice);
        $this->assertEqualsWithDelta($net - 50, (float) $invoice->subtotal, 0.01); // £60 incl. VAT = £50 net
        $this->assertTrue($invoice->items->contains(fn ($i) => (float) $i->amount < 0));
    }
}
