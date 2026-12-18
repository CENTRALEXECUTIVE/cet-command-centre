<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\CorporateAccount;
use App\Models\CorporateContact;
use App\Models\Customer;
use App\Models\User;
use App\Models\VehicleType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\VehicleTypeSeeder;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Directors, 18 Dec 2026: the office can create business accounts, and "Account" always bills one. */
class OfficeCreatesBusinessAccountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(VehicleTypeSeeder::class);
    }

    private function account(array $o = []): array
    {
        return array_merge([
            'name' => 'Accent Wire Ltd', 'billing_address' => "Sheffield Road\nOxspring", 'payment_terms_days' => 30,
            'contact_name' => 'Steve Webster', 'contact_email' => 'Steve@Example.com', 'contact_phone' => '07700900111',
        ], $o);
    }

    private function booking(array $o = []): array
    {
        return array_merge([
            'customer_name' => 'Steve Webster', 'customer_phone' => '07700900111', 'customer_email' => 'steve@example.com',
            'vehicle_type_id' => VehicleType::where('slug', 'executive')->value('id'),
            'journey_type' => 'one_way', 'pickup_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'pickup_address' => '12 Fargate, Sheffield S1 2HE', 'destination_address' => 'Leeds LS1 4DY',
            'passengers' => 1, 'luggage' => 1, 'payment_method' => 'account', 'quoted_price' => 90, 'privacy_consent' => '1',
        ], $o);
    }

    public function test_office_creates_and_approves_an_account_without_emailing_anyone(): void
    {
        Mail::fake();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('accounts.index'))->assertSee('New business account');
        $this->actingAs($admin)->get(route('accounts.create'))->assertOk();

        $this->actingAs($admin)->post(route('accounts.store'), $this->account(['approve_now' => '1']))->assertSessionHasNoErrors();

        $acc = CorporateAccount::firstWhere('name', 'Accent Wire Ltd');
        $this->assertTrue($acc->is_active);
        $this->assertMatchesRegularExpression('/^ACC\d{5}$/', $acc->account_code);
        $this->assertSame('steve@example.com', $acc->billing_email, 'invoices go to the contact when no billing email is given');
        $this->assertSame('steve@example.com', $acc->contacts()->first()->email);
        $this->assertTrue($acc->contacts()->first()->is_primary);
        $this->assertSame($acc->id, Customer::firstWhere('email', 'steve@example.com')->corporate_account_id);
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_the_contact_is_emailed_only_when_ticked_and_pending_stays_off(): void
    {
        Mail::fake();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('accounts.store'), $this->account(['approve_now' => '1', 'email_contact' => '1']));
        Mail::assertSent(\App\Mail\AccountWelcomeMail::class, 1);

        $this->actingAs($admin)->post(route('accounts.store'), $this->account(['name' => 'Pending Co', 'contact_email' => 'p@example.com', 'approve_now' => '0']));
        $this->assertFalse(CorporateAccount::firstWhere('name', 'Pending Co')->is_active);
    }

    public function test_office_edits_details_and_adds_and_removes_bookers(): void
    {
        $admin = User::factory()->admin()->create();
        $acc = CorporateAccount::create(['name' => 'Acme', 'slug' => 'acme', 'account_code' => 'MP12345', 'billing_address' => 'x', 'payment_terms_days' => 30, 'is_active' => true]);

        $this->actingAs($admin)->put(route('accounts.update', $acc), ['name' => 'Acme Ltd', 'billing_address' => 'Unit 1', 'payment_terms_days' => 14, 'vat_number' => 'GB123'])->assertSessionHasNoErrors();
        $this->assertSame(14, $acc->fresh()->payment_terms_days);
        $this->actingAs($admin)->get(route('accounts.show', $acc))->assertOk()->assertSee('Edit details')->assertSee('Add a booker');
        $this->assertSame('GB123', $acc->fresh()->vat_number);

        $this->actingAs($admin)->post(route('accounts.contacts.store', $acc), ['name' => 'Pat PA', 'email' => 'pat@example.com'])->assertSessionHasNoErrors();
        $c = CorporateContact::firstWhere('email', 'pat@example.com');
        $this->assertSame($acc->id, Customer::firstWhere('email', 'pat@example.com')->corporate_account_id);

        $this->actingAs($admin)->delete(route('accounts.contacts.destroy', [$acc, $c]));
        $this->assertNull(CorporateContact::find($c->id));
        $this->assertNull(Customer::firstWhere('email', 'pat@example.com')->corporate_account_id);
    }

    public function test_account_payment_uses_the_customers_account_when_the_box_is_left_blank(): void
    {
        $admin = User::factory()->admin()->create();
        $acc = CorporateAccount::create(['name' => 'Accent', 'slug' => 'accent', 'account_code' => 'MP22222', 'billing_address' => 'x', 'payment_terms_days' => 30, 'is_active' => true]);
        CorporateContact::create(['corporate_account_id' => $acc->id, 'name' => 'Steve', 'email' => 'steve@example.com', 'is_primary' => true]);

        $this->actingAs($admin)->post(route('bookings.store'), $this->booking())->assertSessionHasNoErrors();
        $this->assertSame($acc->id, Booking::latest('id')->first()->corporate_account_id, 'so it lands on the monthly invoice');
    }

    public function test_account_payment_with_no_account_is_refused_so_it_is_never_left_unbilled(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('bookings.store'), $this->booking(['customer_email' => 'nobody@example.com']))
            ->assertSessionHasErrors('payment_method');
        $this->assertSame(0, Booking::count());

        // A pending (not approved) account doesn't count either.
        $acc = CorporateAccount::create(['name' => 'Pending', 'slug' => 'p', 'account_code' => 'MP33333', 'billing_address' => 'x', 'payment_terms_days' => 30, 'is_active' => false]);
        CorporateContact::create(['corporate_account_id' => $acc->id, 'name' => 'P', 'email' => 'nobody@example.com']);
        $this->actingAs($admin)->post(route('bookings.store'), $this->booking(['customer_email' => 'nobody@example.com']))
            ->assertSessionHasErrors('payment_method');
    }

    public function test_drivers_and_clients_cannot_create_accounts(): void
    {
        $driver = User::factory()->create(['role' => \App\Enums\UserRole::Driver]);
        $this->actingAs($driver)->post(route('accounts.store'), $this->account())->assertForbidden();
        $this->assertSame(0, CorporateAccount::count());
    }

    public function test_the_number_shown_on_the_form_and_preview_is_the_one_the_account_gets(): void
    {
        $admin = User::factory()->admin()->create();
        $page = $this->actingAs($admin)->get(route('accounts.create'))->assertOk()->getContent();
        preg_match('/name="account_code" value="(ACC\d{5})"/', $page, $m);
        $this->assertNotEmpty($m, 'the form reserves an ACC number');
        $this->actingAs($admin)->get(route('accounts.welcome-preview.new', ['name' => 'Accent Wire Ltd', 'account_code' => $m[1]]))->assertSee($m[1]);

        $this->actingAs($admin)->post(route('accounts.store'), $this->account(['account_code' => $m[1], 'approve_now' => '1']))->assertSessionHasNoErrors();
        $this->assertSame($m[1], CorporateAccount::firstWhere('name', 'Accent Wire Ltd')->account_code);

        // A taken or odd number is never reused: a fresh one is made.
        $this->actingAs($admin)->post(route('accounts.store'), $this->account(['name' => 'Second Co', 'contact_email' => 'x@example.com', 'account_code' => $m[1]]));
        $this->assertNotSame($m[1], CorporateAccount::firstWhere('name', 'Second Co')->account_code);
    }

    public function test_new_accounts_default_to_7_day_terms_and_ltd_is_written_properly(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('accounts.create'))->assertSee('name="payment_terms_days" type="number" min="0" max="120" required value="7"', false);
        $this->actingAs($admin)->post(route('accounts.store'), $this->account(['name' => 'Accent wire ltd', 'payment_terms_days' => 7]));
        $acc = CorporateAccount::firstWhere('name', 'Accent wire Ltd');
        $this->assertNotNull($acc);
        $this->assertSame(7, $acc->payment_terms_days);
        $this->assertSame('Smith PLC', \App\Http\Controllers\Admin\CorporateAccountController::tidyCompanyName('Smith plc'));
        $this->assertSame('Wiltshire Cars', \App\Http\Controllers\Admin\CorporateAccountController::tidyCompanyName('Wiltshire Cars'));
    }
}
