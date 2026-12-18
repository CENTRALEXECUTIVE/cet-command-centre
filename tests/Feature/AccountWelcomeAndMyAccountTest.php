<?php

namespace Tests\Feature;

use App\Mail\AccountWelcomeMail;
use App\Models\Booking;
use App\Models\CorporateAccount;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use App\Models\VehicleType;
use Database\Seeders\VehicleTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Directors, 18 Dec 2026: "welcome, here's your account", and My account shows bookings + invoices. */
class AccountWelcomeAndMyAccountTest extends TestCase
{
    use RefreshDatabase;

    private CorporateAccount $acc;

    private Customer $steve;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(VehicleTypeSeeder::class);
        $this->acc = CorporateAccount::create(['name' => 'Accent Wire Ltd', 'slug' => 'accent', 'account_code' => 'MP44444',
            'billing_address' => 'x', 'billing_email' => 'accounts@example.com', 'payment_terms_days' => 30, 'is_active' => true]);
        $this->acc->contacts()->create(['name' => 'Steve Webster', 'email' => 'steve@example.com', 'is_primary' => true]);
        $this->steve = Customer::create(['name' => 'Steve Webster', 'email' => 'steve@example.com', 'corporate_account_id' => $this->acc->id]);
    }

    private function booking(array $o): Booking
    {
        static $n = 0;
        $n++;

        return Booking::create($o + ['reference' => 'CET-W'.$n, 'customer_id' => $this->steve->id, 'vehicle_type_id' => VehicleType::first()->id,
            'pickup_address' => 'Manchester Airport', 'destination_address' => 'Oxspring', 'pickup_at' => now()->subDays(3),
            'passengers' => 1, 'status' => 'complete', 'quoted_price' => 198]);
    }

    public function test_welcome_email_button_sends_the_full_welcome(): void
    {
        Mail::fake();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('accounts.show', $this->acc))->assertSee('Send welcome email');
        $this->actingAs($admin)->post(route('accounts.welcome', $this->acc))->assertSessionHas('status');

        Mail::assertSent(AccountWelcomeMail::class, function (AccountWelcomeMail $m) {
            $html = $m->render();

            return $m->hasTo('steve@example.com')
                && str_contains($html, 'Welcome, Steve')
                && str_contains($html, 'MP44444')
                && str_contains($html, 'within 30 days')
                && str_contains($html, 'get it booked in and send you a confirmation')
                && str_contains($html, 'mailto:')
                && str_contains($html, config('cet.links.terms'))
                && str_contains($html, config('cet.links.cancellation'))
                && ! str_contains(strtolower($html), 'directors');
        });
    }

    public function test_no_welcome_for_a_pending_account(): void
    {
        Mail::fake();
        $this->acc->update(['is_active' => false]);
        $this->actingAs(User::factory()->admin()->create())->post(route('accounts.welcome', $this->acc));
        Mail::assertNothingSent();
    }

    public function test_my_account_shows_the_account_payment_labels_and_invoices(): void
    {
        $this->booking(['payment_method' => 'account', 'payment_status' => 'invoiced']);
        $this->booking(['payment_method' => 'account', 'payment_status' => 'pending', 'pickup_at' => now()->addDays(2), 'status' => 'pending']);
        $inv = Invoice::create(['invoice_number' => 'INV-W1', 'corporate_account_id' => $this->acc->id, 'subtotal' => 100, 'vat_amount' => 20,
            'total' => 120, 'status' => 'issued', 'issued_at' => now()->subDays(5), 'due_at' => now()->addDays(25), 'period_start' => now()->subMonth()->startOfMonth()]);

        $this->withSession(['widget_customer_id' => $this->steve->id])->get(route('widget.account'))->assertOk()
            ->assertSee('Accent Wire Ltd')->assertSee('MP44444')
            ->assertSee('On account · invoiced')->assertSee('On account · on next month')
            ->assertSee('INV-W1')->assertSee('Unpaid invoices: £120.00')
            ->assertSee(config('cet.links.terms'));

        $this->withSession(['widget_customer_id' => $this->steve->id])->get(route('widget.account.invoice', $inv))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_an_invoice_is_never_shown_to_someone_off_the_account(): void
    {
        $inv = Invoice::create(['invoice_number' => 'INV-W2', 'corporate_account_id' => $this->acc->id, 'total' => 50, 'status' => 'issued']);
        $stranger = Customer::create(['name' => 'Someone', 'email' => 'other@example.com']);

        $this->withSession(['widget_customer_id' => $stranger->id])->get(route('widget.account.invoice', $inv))->assertNotFound();
        $this->get(route('widget.account.invoice', $inv))->assertNotFound();
        $this->withSession(['widget_customer_id' => $stranger->id])->get(route('widget.account'))->assertDontSee('INV-W2');
    }

    public function test_preview_shows_the_email_and_sends_nothing(): void
    {
        Mail::fake();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('accounts.welcome-preview', $this->acc))->assertOk()->assertSee('Welcome, Steve')->assertSee('MP44444');
        $this->actingAs($admin)->get(route('accounts.welcome-preview.new', ['name' => 'Acme Ltd', 'contact_name' => 'Pat Jones', 'payment_terms_days' => 14]))
            ->assertOk()->assertSee('Welcome, Pat')->assertSee('Acme Ltd')->assertSee('within 14 days');
        $this->actingAs($admin)->get(route('accounts.create'))->assertSee('Preview email');
        Mail::assertNothingSent();
        $this->actingAs(User::factory()->create(['role' => 'driver']))->get(route('accounts.welcome-preview', $this->acc))->assertForbidden();
    }
}
