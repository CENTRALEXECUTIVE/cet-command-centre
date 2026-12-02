<?php

namespace Tests\Feature;

use App\Http\Controllers\ClaudeOfficeController;
use App\Http\Controllers\ClaudeReportController;
use App\Models\Booking;
use App\Models\BookingAttempt;
use App\Models\Customer;
use App\Models\Setting;
use App\Models\User;
use App\Models\VehicleType;
use App\Services\Accounts\CustomerAccount;
use Database\Seeders\VehicleTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Directors, 2 Dec 2026: Claude checks with the office and books when told to. */
class ClaudeOfficeAccessTest extends TestCase
{
    use RefreshDatabase;

    private string $key = 'cet_test_key_123456789';

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(VehicleTypeSeeder::class);
        Setting::set(ClaudeReportController::HASH_KEY, hash('sha256', $this->key), 'string', 'security');
        $this->director = User::factory()->admin()->create(['is_super_admin' => true, 'name' => 'Abdi']);
    }

    private function api(): self
    {
        return $this->withHeader('Authorization', 'Bearer '.$this->key);
    }

    private function payload(): array
    {
        return [
            'customer_name' => 'Claire Green', 'customer_phone' => '07700900123', 'customer_email' => 'claire@example.com',
            'vehicle_type_id' => VehicleType::where('slug', 'executive')->value('id'), 'journey_type' => 'one_way',
            'pickup_at' => now()->addDays(6)->format('Y-m-d\TH:i'),
            'pickup_address' => 'Manchester Airport (MAN) Terminal 2', 'destination_address' => 'Sheffield S9 1DZ',
            'flight_number' => 'U24629', 'passengers' => 1, 'payment_method' => 'card', 'quoted_price' => '105', 'privacy_consent' => '1',
        ];
    }

    public function test_no_key_no_access(): void
    {
        $this->getJson(route('claude.office.booking-log'))->assertNotFound();
        $this->withHeader('Authorization', 'Bearer wrong')->getJson(route('claude.office.bookings'))->assertNotFound();
    }

    public function test_reads_the_booking_log_customers_and_bookings(): void
    {
        BookingAttempt::create(['form' => 'widget', 'outcome' => 'refused', 'customer_name' => 'Claire Green', 'contact' => 'claire@example.com', 'details' => ['error' => 'Please choose Yes or No'], 'created_at' => now()]);
        $c = Customer::create(['name' => 'Claire Green', 'email' => 'claire@example.com']);
        app(CustomerAccount::class)->add($c, 264, 'Credit from cancelled X');
        Booking::factory()->create(['customer_id' => $c->id, 'pickup_at' => now()->addDays(2)]);

        $this->api()->getJson(route('claude.office.booking-log', ['q' => 'Claire']))->assertOk()
            ->assertJsonPath('0.outcome', 'refused')->assertJsonPath('0.error', 'Please choose Yes or No');
        $this->api()->getJson(route('claude.office.customers', ['q' => 'Claire']))->assertOk()
            ->assertJsonPath('0.account_balance', 264)->assertJsonCount(1, '0.bookings');
        $this->api()->getJson(route('claude.office.bookings', ['q' => 'Claire']))->assertOk()->assertJsonCount(1);
        // An email search never lists everyone (phone digits only when there are digits).
        Customer::create(['name' => 'Someone Else', 'phone' => '07700900999']);
        $this->api()->getJson(route('claude.office.customers', ['q' => 'claire@example']))->assertOk()->assertJsonCount(1);
    }

    public function test_booking_is_refused_until_a_director_switches_it_on(): void
    {
        $this->api()->postJson(route('claude.office.store'), $this->payload())->assertForbidden();
        $this->assertSame(0, Booking::count());
    }

    public function test_when_switched_on_it_books_like_the_office_and_sends_nothing(): void
    {
        Mail::fake();
        $this->actingAs($this->director)->post(route('claude-access.booking'), ['on' => 1])->assertRedirect();
        auth()->logout();

        $res = $this->api()->postJson(route('claude.office.store'), $this->payload())->assertOk()->assertJsonPath('ok', true);
        $b = Booking::latest('id')->first();
        $this->assertSame('Claire Green', $b->customer->name);
        $this->assertNotEmpty($b->meta['made_by_claude'] ?? null);
        $this->assertSame($b->reference, $res->json('bookings.0.ref'));
        // Nothing to the customer (an office notice to our own inbox is fine).
        Mail::assertNotSent(\App\Mail\BookingConfirmationMail::class);
        $this->assertCount(0, Mail::sent(\Illuminate\Mail\Mailable::class, fn ($m) => $m->hasTo('claire@example.com')));
        $this->assertTrue(\App\Models\WatchdogEvent::where('event_type', 'claude_action')->exists());

        // Bad input comes back as form errors, nothing saved.
        $this->api()->postJson(route('claude.office.store'), ['customer_name' => 'X'])->assertStatus(422)->assertJsonPath('ok', false);
    }

    public function test_use_credit_when_switched_on(): void
    {
        Setting::set(ClaudeOfficeController::CAN_BOOK, '1', 'string', 'security');
        Setting::set(ClaudeOfficeController::BOOK_AS, (string) $this->director->id, 'string', 'security');
        $c = Customer::create(['name' => 'Claire Green', 'email' => 'claire@example.com']);
        app(CustomerAccount::class)->add($c, 264, 'Credit');
        $b = Booking::factory()->create(['customer_id' => $c->id, 'quoted_price' => 220, 'final_price' => null, 'payment_method' => 'card', 'payment_status' => 'pending']);

        $this->api()->postJson(route('claude.office.use-credit', $b->reference))->assertOk()->assertJsonPath('ok', true);
        $this->assertEqualsWithDelta(264 - (float) $b->amountPayable(), $c->accountBalance(), 0.01);
    }
}
