<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\CorporateAccount;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use App\Models\VehicleType;
use App\Models\WatchdogEvent;
use Database\Seeders\VehicleTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Directors, 18 Dec 2026: mark account invoices paid, see what's overdue, remind the office. */
class AccountInvoicePaidOverdueTest extends TestCase
{
    use RefreshDatabase;

    private CorporateAccount $acc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(VehicleTypeSeeder::class);
        $this->acc = CorporateAccount::create(['name' => 'Accent Wire Ltd', 'slug' => 'accent', 'account_code' => 'MP11111', 'billing_address' => 'x', 'payment_terms_days' => 30, 'is_active' => true]);
    }

    private function invoice(array $o = []): Invoice
    {
        static $n = 0;
        $n++;

        return Invoice::create($o + ['invoice_number' => 'INV-T'.$n, 'corporate_account_id' => $this->acc->id,
            'subtotal' => 100, 'vat_amount' => 20, 'total' => 120, 'status' => 'issued',
            'issued_at' => '2026-11-01', 'due_at' => '2026-12-01']);
    }

    public function test_mark_paid_then_undo_and_its_jobs_follow_without_emailing(): void
    {
        Mail::fake();
        $this->travelTo(Carbon::parse('2026-12-18 10:00'));
        $admin = User::factory()->admin()->create();
        $cust = Customer::create(['name' => 'Steve', 'email' => 's@example.com']);
        $b = Booking::create(['reference' => 'CET-T1', 'customer_id' => $cust->id, 'corporate_account_id' => $this->acc->id,
            'vehicle_type_id' => VehicleType::first()->id, 'pickup_address' => 'A', 'destination_address' => 'B',
            'pickup_at' => '2026-11-10 09:00', 'passengers' => 1, 'status' => 'complete', 'payment_method' => 'account',
            'payment_status' => 'invoiced', 'quoted_price' => 100]);
        $inv = $this->invoice();
        $inv->items()->create(['booking_id' => $b->id, 'description' => 'Job', 'amount' => 100]);

        $this->actingAs($admin)->get(route('invoices.index', ['show' => 'overdue']))->assertOk()->assertSee('INV-T')->assertSee('Mark paid');
        $this->actingAs($admin)->post(route('invoices.mark-paid', $inv), ['paid_on' => '2026-12-17'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $inv->fresh()->status);
        $this->assertSame('2026-12-17', $inv->fresh()->paid_at->toDateString());
        $this->assertSame('paid', $b->fresh()->payment_status);
        Mail::assertNothingSent();

        $this->actingAs($admin)->post(route('invoices.mark-unpaid', $inv));
        $this->assertSame('overdue', $inv->fresh()->status);
        $this->assertSame('invoiced', $b->fresh()->payment_status);
    }

    public function test_overdue_command_flags_once_and_reminds_on_mondays_office_only(): void
    {
        Mail::fake();
        $this->travelTo(Carbon::parse('2026-12-17 09:10')); // Thursday
        $late = $this->invoice();
        $notDue = $this->invoice(['due_at' => '2026-12-31']);
        $paid = $this->invoice(['status' => 'paid', 'paid_at' => '2026-11-20']);

        $this->artisan('cet:invoices-overdue')->assertSuccessful();
        $this->assertSame('overdue', $late->fresh()->status);
        $this->assertSame('issued', $notDue->fresh()->status);
        $this->assertSame('paid', $paid->fresh()->status);
        $this->assertSame(1, WatchdogEvent::where('event_type', 'invoice_overdue')->count());

        $this->artisan('cet:invoices-overdue'); // same week, not Monday: no repeat
        $this->assertSame(1, WatchdogEvent::where('event_type', 'invoice_overdue')->count());

        $this->travelTo(Carbon::parse('2026-12-21 09:10')); // Monday reminder
        $this->artisan('cet:invoices-overdue');
        $this->assertSame(2, WatchdogEvent::where('event_type', 'invoice_overdue')->count());
        $this->assertStringContainsString('still overdue', WatchdogEvent::latest('id')->first()->title);
        Mail::assertNothingSent();
    }

    public function test_clients_cannot_mark_paid(): void
    {
        $client = User::factory()->create(['role' => \App\Enums\UserRole::CorporateClient]);
        $inv = $this->invoice();
        $this->actingAs($client)->post(route('invoices.mark-paid', $inv))->assertForbidden();
        $this->assertSame('issued', $inv->fresh()->status);
    }

    public function test_make_this_into_an_account_fills_in_what_we_know(): void
    {
        $admin = User::factory()->admin()->create();
        $cust = Customer::create(['name' => 'Steve Webster', 'email' => 'swebster@example.com', 'phone' => '+447800000001']);
        Booking::create(['reference' => 'CET-T2', 'customer_id' => $cust->id, 'vehicle_type_id' => VehicleType::first()->id,
            'pickup_address' => 'Manchester Airport (MAN), Terminal 2', 'destination_address' => 'Accent Wire Ltd, Sheffield Road, Oxspring, Sheffield, UK',
            'pickup_at' => '2026-12-17 09:40', 'passengers' => 1, 'status' => 'complete', 'payment_method' => 'card', 'quoted_price' => 198]);

        $this->actingAs($admin)->get(route('customers.show', $cust))->assertSee('Make this into an account');
        $this->actingAs($admin)->get(route('accounts.create', ['customer' => $cust->id]))->assertOk()
            ->assertSee('value="Accent Wire Ltd"', false)->assertSee('Sheffield Road')
            ->assertSee('value="Steve Webster"', false)->assertSee('value="swebster@example.com"', false);
    }

    public function test_office_form_hides_account_payment_until_an_account_is_chosen(): void
    {
        $admin = User::factory()->admin()->create();
        $this->acc->contacts()->create(['name' => 'Steve', 'email' => 'Steve@Example.com']);
        $this->actingAs($admin)->get(route('bookings.create'))->assertOk()
            ->assertSee('pm-account-hint', false)->assertSee('data-emails="steve@example.com"', false);
    }

    public function test_the_monthly_invoice_takes_every_journey_except_cancelled_and_never_bills_twice(): void
    {
        Mail::fake();
        $this->travelTo(Carbon::parse('2026-12-01 06:00'));
        $cust = Customer::create(['name' => 'Steve', 'email' => 's2@example.com']);
        $mk = fn (string $ref, string $status) => Booking::create(['reference' => $ref, 'customer_id' => $cust->id,
            'corporate_account_id' => $this->acc->id, 'vehicle_type_id' => VehicleType::first()->id, 'pickup_address' => 'A',
            'destination_address' => 'B', 'pickup_at' => '2026-11-15 09:00', 'passengers' => 1, 'status' => $status,
            'payment_method' => 'account', 'payment_status' => 'pending', 'quoted_price' => 100]);
        $done = $mk('CET-I1', 'complete');
        $leftOpen = $mk('CET-I2', 'accepted');
        $noShow = $mk('CET-I3', 'no_show');
        $cancelled = $mk('CET-I4', 'cancelled');

        $svc = app(\App\Services\Payments\InvoiceService::class);
        $inv = $svc->generateForAccount($this->acc, Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30 23:59:59'));
        $ids = $inv->items()->pluck('booking_id')->all();
        $this->assertEqualsCanonicalizing([$done->id, $leftOpen->id, $noShow->id], $ids);
        $this->assertNotContains($cancelled->id, $ids);

        // Paid, then the month is run again: nothing is billed twice.
        $this->actingAs(User::factory()->admin()->create())->post(route('invoices.mark-paid', $inv));
        $this->assertNull($svc->generateForAccount($this->acc, Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30 23:59:59')));
    }
}
