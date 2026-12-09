<?php

namespace Tests\Feature;

use App\Models\CorporateAccount;
use App\Models\CorporateContact;
use App\Models\VehicleType;
use Database\Seeders\VehicleTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The public, embeddable mini web-booking widget (ETO-style): a customer checks a
 * price with no login, using the existing CET fixed-price/free-roam engine.
 */
class BookingWidgetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(VehicleTypeSeeder::class);
    }

    public function test_the_mini_widget_page_is_public_and_embeddable(): void
    {
        $res = $this->get(route('widget.mini'))->assertOk()
            ->assertSee('Get my price')
            ->assertSee('CENTRAL');

        // It must allow embedding on the marketing site (frame-ancestors set,
        // and no blanket X-Frame-Options DENY).
        $csp = $res->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('frame-ancestors', (string) $csp);
        $this->assertStringContainsString('centralexecutivetransfers.co.uk', (string) $csp);
        $this->assertNotSame('DENY', $res->headers->get('X-Frame-Options'));
    }

    public function test_it_returns_a_fixed_price_for_a_known_route(): void
    {
        $executive = VehicleType::where('slug', 'executive')->first();

        $this->postJson(route('widget.price'), [
            'pickup' => 'Sheffield S1 2HH',
            'destination' => 'Manchester Airport',
            'vehicle_type_id' => $executive->id,
        ])->assertOk()
            ->assertJson(['fixed' => true, 'vehicle' => $executive->name])
            ->assertJsonPath('price', 105)
            ->assertJsonPath('formatted', '£105');
    }

    public function test_it_validates_the_inputs(): void
    {
        $this->postJson(route('widget.price'), ['pickup' => 'Sheffield'])
            ->assertStatus(422);
    }

    public function test_the_full_booking_page_is_public(): void
    {
        $this->get(route('widget.book'))->assertOk()
            ->assertSee('Book now')
            ->assertSee('Payment method');
    }

    public function test_a_web_booking_saves_how_the_customer_heard_about_us(): void
    {
        $executive = VehicleType::where('slug', 'executive')->first();

        $this->post(route('widget.book.store'), [
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',
            'destination_address' => 'Manchester Airport',
            'pickup_at' => now()->addDay()->format('Y-m-d\\TH:i'),
            'vehicle_type_id' => $executive->id, 'passengers' => 1,
            'customer_name' => 'Jo Smith', 'customer_email' => 'guest@example.com', 'customer_phone' => '07700900123',
            'heard_about' => 'tiktok',
        ])->assertOk();

        $this->assertSame('tiktok', \App\Models\Booking::latest('id')->first()->meta['heard_about'] ?? null);
    }

    public function test_a_web_booking_lands_as_a_pending_request_and_alerts_the_office(): void
    {
        $executive = VehicleType::where('slug', 'executive')->first();

        $res = $this->post(route('widget.book.store'), [
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',
            'destination_address' => 'Manchester Airport',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $executive->id,
            'passengers' => 2,
            'suitcases' => 1, 'hand_luggage' => 2,
            'customer_name' => 'Lloyd Oyefuwa', 'customer_email' => 'guest@example.com',
            'customer_phone' => '07464905385',
            'notes' => 'Please call on arrival',
        ])->assertOk();

        $res->assertSee('Booking request received');

        $booking = \App\Models\Booking::firstWhere('source', 'web');
        $this->assertNotNull($booking);
        $this->assertSame(\App\Enums\BookingStatus::Pending, $booking->status);
        $this->assertSame('Manchester Airport', $booking->destination_address);
        $this->assertSame(2, (int) $booking->passengers);
        $this->assertSame('Lloyd Oyefuwa', $booking->customer->name);
        // Nothing auto-sent, calendar untouched — but the office is alerted.
        $this->assertDatabaseHas('watchdog_events', [
            'booking_id' => $booking->id, 'event_type' => 'web_booking',
        ]);
    }

    public function test_the_google_ads_click_id_is_captured_and_stored_on_the_booking(): void
    {
        $executive = VehicleType::where('slug', 'executive')->first();

        // The embed forwards ?gclid=... into the widget; the form carries it through.
        $res = $this->post(route('widget.book.store'), [
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',
            'destination_address' => 'Manchester Airport',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $executive->id,
            'passengers' => 2,
            'customer_name' => 'Ada Clicker', 'customer_email' => 'guest@example.com', 'customer_phone' => '07700900321',
            'gclid' => 'TeSt-GCLID-123', 'utm_source' => 'google', 'utm_campaign' => 'airports',
        ])->assertOk();

        // The parent-site conversion tag reads this postMessage.
        $res->assertSee('cetBooking', false);

        $booking = \App\Models\Booking::firstWhere('source', 'web');
        $this->assertSame('TeSt-GCLID-123', $booking->meta['marketing']['gclid'] ?? null);
        $this->assertSame('google', $booking->meta['marketing']['utm_source'] ?? null);
        $this->assertSame('airports', $booking->meta['marketing']['utm_campaign'] ?? null);
    }

    public function test_the_conversion_fires_with_the_real_fare_value_and_booking_event(): void
    {
        $executive = VehicleType::where('slug', 'executive')->first();

        $res = $this->post(route('widget.book.store'), [
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',
            'destination_address' => 'Manchester Airport',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $executive->id,
            'passengers' => 2,
            'customer_name' => 'Val Yoo', 'customer_email' => 'guest@example.com', 'customer_phone' => '07700900111',
        ])->assertOk();

        $booking = \App\Models\Booking::firstWhere('source', 'web');
        // Google must see a real job value (£105 fixed route), not £0, and the
        // "booking_request" event — so bidding learns from real bookings.
        $res->assertSee('event: "booking_request"', false);
        $res->assertSee('value: '.(float) $booking->quoted_price, false);
        $this->assertEqualsWithDelta(105.0, (float) $booking->quoted_price, 0.01);
    }

    public function test_a_return_conversion_reports_both_legs_combined(): void
    {
        $executive = VehicleType::where('slug', 'executive')->first();

        $res = $this->post(route('widget.book.store'), [
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',
            'destination_address' => 'Manchester Airport',
            'journey_type' => 'return',
            'pickup_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
            'return_pickup_at' => now()->addDays(3)->addHour()->format('Y-m-d\TH:i'),
            'flight_number' => 'BA1368',
            'flight_landing_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $executive->id,
            'passengers' => 2,
            'customer_name' => 'Ray Turn', 'customer_email' => 'guest@example.com', 'customer_phone' => '07700900222',
        ])->assertOk();

        $out = \App\Models\Booking::where('source', 'web')->where('is_return_leg', false)->first();
        $ret = \App\Models\Booking::where('is_return_leg', true)->first();
        $combined = (float) $out->quoted_price + (float) $ret->quoted_price;
        // The whole trip's value (both legs), never just the outbound leg.
        $res->assertSee('value: '.$combined, false);
        $this->assertGreaterThan((float) $out->quoted_price, $combined);
    }

    public function test_a_quote_request_fires_its_own_event_at_zero_value(): void
    {
        // A "price on request" vehicle (Rolls Royce POA) has no fixed fare — it must
        // report as a quote_request at £0, so it never inflates the real booking
        // conversion that bidding learns from.
        $rolls = VehicleType::where('slug', 'rolls-royce-ghost')->first();
        $res = $this->post(route('widget.book.store'), [
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',
            'destination_address' => 'Chatsworth House',
            'pickup_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $rolls->id, 'passengers' => 2,
            'customer_name' => 'Posey Ay', 'customer_phone' => '07700900333',
            'customer_email' => 'quote@example.com',
        ])->assertOk();

        $res->assertSee('event: "quote_request"', false);
        $res->assertSee('value: 0', false);
        $this->assertNull(\App\Models\Booking::firstWhere('source', 'web')->quoted_price);
    }

    public function test_a_priced_card_booking_goes_straight_to_payment_even_when_not_a_fixed_route(): void
    {
        // A local, distance-priced run (fixed:false) is still a REAL shown price. If
        // the customer chose card, the screen must take them to payment — not drop to
        // "office will confirm" while the email offers a pay button. (This was the bug:
        // the screen required a fixed-matrix route; the email only required a balance.)
        config(['services.stripe.secret_key' => 'sk_test_123']); // a card provider is live
        $executive = VehicleType::where('slug', 'executive')->first();

        $res = $this->post(route('widget.book.store'), [
            'pickup_address' => 'Ecclesall Road, Sheffield S11 8PG',
            'destination_address' => 'Rotherham Town Centre S60 1AA',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $executive->id,
            'passengers' => 2,
            'customer_name' => 'Payna Howe', 'customer_email' => 'guest@example.com', 'customer_phone' => '07700900444',
            'payment_method' => 'card',
        ])->assertOk();

        $booking = \App\Models\Booking::firstWhere('source', 'web');
        $this->assertNotNull($booking->quoted_price, 'a distance route should still produce a real price');
        $this->assertFalse((bool) ($booking->meta['quote_request'] ?? false), 'this is a priced booking, not a quote');
        // The screen offers payment and auto-sends to checkout, not the no-payment path.
        $res->assertSee('Taking you to secure payment', false);
        $res->assertDontSee('No payment has been taken', false);
    }

    public function test_the_landing_url_ad_params_are_rendered_as_hidden_fields(): void
    {
        $this->get(route('widget.book', ['gclid' => 'ABC123', 'utm_source' => 'google']))
            ->assertOk()
            ->assertSee('name="gclid" value="ABC123"', false)
            ->assertSee('name="utm_source" value="google"', false);
    }

    public function test_via_stops_added_on_the_form_are_stored_on_the_booking(): void
    {
        $executive = VehicleType::where('slug', 'executive')->first();

        $this->post(route('widget.book.store'), [
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',
            'destination_address' => 'Manchester Airport',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $executive->id, 'passengers' => 2,
            'customer_name' => 'Via Tester', 'customer_email' => 'guest@example.com', 'customer_phone' => '07464905385',
            'stops' => ['10 Ecclesall Road, Sheffield', '', '  Meadowhall, Sheffield  '],
        ])->assertOk();

        $booking = \App\Models\Booking::firstWhere('source', 'web');
        $this->assertNotNull($booking);
        // Empty rows are dropped; the rest are trimmed and kept in order.
        $this->assertSame(['10 Ecclesall Road, Sheffield', 'Meadowhall, Sheffield'], $booking->meta['stops']);
        $this->assertSame(2, (int) $booking->meta['extra_stops']);
        // Booking::viaStops() reads them so the driver/calendar sees the stops.
        $this->assertSame(['10 Ecclesall Road, Sheffield', 'Meadowhall, Sheffield'], $booking->viaStops());
    }

    private function makeAccount(string $contactEmail = 'jcraven@meps.co.uk'): CorporateAccount
    {
        $account = CorporateAccount::create([
            'name' => 'MEPS International Ltd', 'account_code' => '1001',
            'slug' => 'meps-international', 'is_active' => true, 'payment_terms_days' => 30,
        ]);
        CorporateContact::create([
            'corporate_account_id' => $account->id, 'name' => 'Jayne Craven',
            'email' => $contactEmail, 'is_primary' => true,
        ]);

        return $account;
    }

    public function test_account_check_recognises_a_business_contact_email(): void
    {
        $this->makeAccount();

        $this->getJson(route('widget.account-check', ['email' => 'JCraven@meps.co.uk']))
            ->assertOk()->assertJson(['account' => true, 'name' => 'MEPS International Ltd']);

        $this->getJson(route('widget.account-check', ['email' => 'random@nowhere.com']))
            ->assertOk()->assertJson(['account' => false]);
    }

    private function accountCustomer(CorporateAccount $account): \App\Models\Customer
    {
        return \App\Models\Customer::create([
            'name' => 'Jayne Craven', 'email' => 'jcraven@meps.co.uk',
            'phone' => '07700900123', 'corporate_account_id' => $account->id,
        ]);
    }

    public function test_a_signed_in_account_can_book_on_account_with_no_payment(): void
    {
        $account = $this->makeAccount();
        $customer = $this->accountCustomer($account);
        $executive = VehicleType::where('slug', 'executive')->first();

        // Signed in this session (as My Account / widget login would set).
        $this->withSession(['widget_customer_id' => $customer->id])
            ->post(route('widget.book.store'), [
                'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',
                'destination_address' => 'Manchester Airport',
                'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
                'vehicle_type_id' => $executive->id, 'passengers' => 2,
                'customer_name' => 'Jayne Craven', 'customer_email' => 'jcraven@meps.co.uk',
                'payment_method' => 'account',
            ])->assertOk();

        $booking = \App\Models\Booking::firstWhere('source', 'web');
        $this->assertNotNull($booking);
        $this->assertSame(\App\Enums\PaymentMethod::Account, $booking->payment_method);
        $this->assertSame('pending', $booking->payment_status);
        $this->assertSame($account->id, (int) $booking->corporate_account_id);
        $this->assertTrue((bool) ($booking->meta['account_booking'] ?? false));
    }

    public function test_account_payment_is_refused_when_not_signed_in(): void
    {
        $this->makeAccount();
        $executive = VehicleType::where('slug', 'executive')->first();

        // Right email, but NOT signed in — account payment must not be honoured.
        $this->post(route('widget.book.store'), [
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',
            'destination_address' => 'Manchester Airport',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $executive->id, 'passengers' => 2,
            'customer_name' => 'Jayne Craven', 'customer_email' => 'jcraven@meps.co.uk',
            'payment_method' => 'account',
        ])->assertOk();

        $booking = \App\Models\Booking::firstWhere('source', 'web');
        $this->assertNotSame(\App\Enums\PaymentMethod::Account, $booking->payment_method);
        $this->assertNull($booking->corporate_account_id);
    }

    public function test_a_guest_can_create_an_account_at_checkout(): void
    {
        $executive = VehicleType::where('slug', 'executive')->first();

        $this->post(route('widget.book.store'), [
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',
            'destination_address' => 'Manchester Airport',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $executive->id, 'passengers' => 1,
            'customer_name' => 'New Customer', 'customer_email' => 'newbie@example.com',
            'create_account' => '1', 'password' => 'secret123',
        ])->assertOk();

        $customer = \App\Models\Customer::where('email', 'newbie@example.com')->first();
        $this->assertNotNull($customer);
        $this->assertTrue($customer->checkPassword('secret123'));
    }

    public function test_widget_login_succeeds_and_reports_the_account(): void
    {
        $account = $this->makeAccount();
        $customer = $this->accountCustomer($account);
        $customer->setLoginPassword('secret123');

        $this->postJson(route('widget.login'), ['email' => 'jcraven@meps.co.uk', 'password' => 'secret123'])
            ->assertOk()->assertJson(['ok' => true, 'account' => ['name' => 'MEPS International Ltd']]);

        $this->postJson(route('widget.login'), ['email' => 'jcraven@meps.co.uk', 'password' => 'wrong'])
            ->assertStatus(422);
    }

    public function test_the_return_flight_goes_on_the_leg_that_collects_from_the_airport(): void
    {
        $executive = VehicleType::where('slug', 'executive')->first();
        $land = now()->addDays(5)->setTime(21, 30)->format('Y-m-d\TH:i');

        $this->post(route('widget.book.store'), [
            'pickup_address' => 'Sheffield S13 8TW', 'pickup_postcode' => 'S13 8TW',
            'destination_address' => 'Manchester Airport',
            'journey_type' => 'return',
            'pickup_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'return_pickup_at' => now()->addDays(5)->setTime(22, 5)->format('Y-m-d\TH:i'),
            'flight_number' => 'ezy708', 'flight_landing_at' => $land,
            'vehicle_type_id' => $executive->id, 'passengers' => 4,
            'customer_name' => 'Keith Test', 'customer_email' => 'guest@example.com', 'customer_phone' => '07700900555',
        ])->assertOk();

        $out = \App\Models\Booking::where('source', 'web')->where('is_return_leg', false)->first();
        $ret = \App\Models\Booking::where('is_return_leg', true)->first();
        $this->assertNull($out->flight_number);
        $this->assertSame('EZY708', $ret->flight_number);

        // With the optional outbound flight too, it lands on the drop-off leg.
        \App\Models\Booking::query()->forceDelete();
        \Illuminate\Support\Facades\Cache::flush();
        $this->post(route('widget.book.store'), [
            'pickup_address' => 'Sheffield S13 8TW', 'pickup_postcode' => 'S13 8TW',
            'destination_address' => 'Manchester Airport', 'journey_type' => 'return',
            'pickup_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'return_pickup_at' => now()->addDays(5)->setTime(22, 5)->format('Y-m-d\TH:i'),
            'flight_number' => 'EZY708', 'other_flight_number' => 'ezy707', 'flight_landing_at' => $land,
            'vehicle_type_id' => $executive->id, 'passengers' => 4,
            'customer_name' => 'Keith Test', 'customer_email' => 'guest@example.com', 'customer_phone' => '07700900555',
        ])->assertOk();
        $this->assertSame('EZY707', \App\Models\Booking::where('source', 'web')->where('is_return_leg', false)->first()->flight_number);
        $this->assertSame('EZY708', \App\Models\Booking::where('is_return_leg', true)->first()->flight_number);
        $this->assertNotEmpty($ret->meta['flight_landing_at'] ?? null);
        $this->assertEmpty($out->meta['flight_landing_at'] ?? null);
    }

    public function test_a_leg_whose_flight_was_moved_off_shows_no_flight(): void
    {
        $b = \App\Models\Booking::factory()->create(['flight_number' => null, 'meta' => ['flight_cleared' => true]]);
        $this->assertNull($b->displayFlightNumber());

        $b->forceFill(['flight_number' => 'BA1'])->save();
        $this->assertSame('BA1', $b->fresh()->displayFlightNumber()); // a flight set again shows
    }

    public function test_a_flight_number_is_required_for_an_airport_return(): void
    {
        $executive = VehicleType::where('slug', 'executive')->first();

        // Return touching an airport, no flight number → rejected.
        $this->post(route('widget.book.store'), [
            'journey_type' => 'return',
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',
            'destination_address' => 'Manchester Airport',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'return_pickup_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $executive->id, 'passengers' => 1,
            'customer_name' => 'No Flight', 'customer_email' => 'guest@example.com', 'customer_phone' => '07464905385',
        ])->assertSessionHasErrors('return_flight_number'); // asked on the Return page (27 Nov 2026)
    }

    public function test_a_flight_number_is_not_required_going_to_the_airport_one_way(): void
    {
        $executive = VehicleType::where('slug', 'executive')->first();

        // One-way TO the airport (a departure) needs no flight number.
        $this->post(route('widget.book.store'), [
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',
            'destination_address' => 'Manchester Airport',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $executive->id, 'passengers' => 1,
            'customer_name' => 'To Airport', 'customer_email' => 'guest@example.com', 'customer_phone' => '07464905385',
        ])->assertOk();
    }

    public function test_a_web_return_emails_one_confirmation_for_the_whole_trip_with_a_pay_link(): void
    {
        // Non-VAT → Stripe (PVT) provider, so an unpaid card booking gets a tap-to-pay
        // link in its confirmation. The customer gets ONE confirmation listing both
        // journeys (outbound …A and return …B) with one "Complete payment" link —
        // never two near-identical emails.
        config(['services.stripe.secret_key' => 'sk_test_123']);
        \Illuminate\Support\Facades\Mail::fake();
        $executive = VehicleType::where('slug', 'executive')->first();

        $this->post(route('widget.book.store'), [
            'journey_type' => 'return',
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',
            'destination_address' => 'Manchester Airport',
            'pickup_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'return_pickup_at' => now()->addDays(5)->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $executive->id, 'passengers' => 2,
            'flight_number' => 'BA570', 'flight_landing_at' => now()->addDays(5)->format('Y-m-d\TH:i'),
            'customer_name' => 'Pauric Shanley', 'customer_email' => 'p@example.com',
        ])->assertOk();

        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\BookingConfirmationMail::class, 1);
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\BookingConfirmationMail::class, fn ($m) => ! $m->booking->is_return_leg && $m->payUrl !== null);
        $html = \Illuminate\Support\Facades\Mail::sent(\App\Mail\BookingConfirmationMail::class)->first()->render();
        $this->assertStringContainsString('Return journey', $html);
    }

    // 4 Dec 2026 (JELD-WEN): browsers autofill a field called "company" with the customer's
    // company. That used to silently discard real bookings. It's now ignored entirely.
    public function test_an_autofilled_company_box_never_loses_the_booking(): void
    {
        $executive = VehicleType::where('slug', 'executive')->first();

        $this->post(route('widget.book.store'), [
            'company' => 'JELD-WEN', // what Chrome autofilled
            'pickup_address' => 'Unit 3A Bessemer Park, Sheffield', 'pickup_postcode' => 'S9 1DZ',
            'destination_address' => 'Manchester Airport T2', 'destination_postcode' => 'M90 5PR',
            'pickup_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $executive->id, 'passengers' => 1,
            'customer_name' => 'Claire Green', 'customer_email' => 'claire@example.com', 'customer_phone' => '07700900123',
        ])->assertOk();

        $b = \App\Models\Booking::first();
        $this->assertNotNull($b, 'the booking is saved');
        $this->assertEmpty($b->meta['possible_spam'] ?? null);
        $this->get(route('widget.book'))->assertDontSee('name="company"', false)->assertSee('name="cet_hp_note"', false);
    }

    public function test_mark_fare_paid_is_idempotent(): void
    {
        $executive = VehicleType::where('slug', 'executive')->first();
        $booking = \App\Models\Booking::factory()->forVehicleType($executive)->create(['payment_status' => 'pending']);

        $this->assertTrue($booking->markFarePaid('sq_pay_1', 100.0));
        $this->assertSame('paid', $booking->fresh()->payment_status);
        // Same Square payment id again → no double record.
        $this->assertFalse($booking->fresh()->markFarePaid('sq_pay_1', 100.0));
    }

    public function test_the_pay_link_must_be_signed(): void
    {
        $booking = \App\Models\Booking::factory()
            ->forVehicleType(VehicleType::where('slug', 'executive')->first())
            ->create(['quoted_price' => 100]);

        // Unsigned → rejected.
        $this->get(route('widget.pay', $booking))->assertForbidden();

        // Signed, but Square isn't configured in tests → graceful "confirm later".
        $signed = \Illuminate\Support\Facades\URL::temporarySignedRoute('widget.pay', now()->addHour(), ['booking' => $booking->id]);
        $this->get($signed)->assertRedirect(route('widget.paid', ['unavailable' => 1]));
    }

    public function test_a_web_booking_requires_contact_and_a_future_time(): void
    {
        $executive = VehicleType::where('slug', 'executive')->first();

        $this->post(route('widget.book.store'), [
            'pickup_address' => 'A', 'destination_address' => 'B',
            'pickup_at' => now()->subDay()->format('Y-m-d\TH:i'), // past
            'vehicle_type_id' => $executive->id, 'passengers' => 1,
            'customer_name' => 'No Contact', 'customer_phone' => '07700900123', // no email
        ])->assertSessionHasErrors(['pickup_at', 'customer_email']);

        $this->assertSame(0, \App\Models\Booking::count());
    }

    public function test_a_web_return_booking_creates_two_linked_legs(): void
    {
        $executive = VehicleType::where('slug', 'executive')->first();

        $this->post(route('widget.book.store'), [
            'journey_type' => 'return',
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH', 'destination_address' => 'Manchester Airport',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'return_pickup_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $executive->id, 'passengers' => 2,
            'customer_name' => 'Return Rita', 'customer_email' => 'guest@example.com', 'customer_phone' => '07464905385',
            'flight_number' => 'BA1368', // airport return — flight + landing required
            'flight_landing_at' => now()->addDay()->addHours(2)->format('Y-m-d\TH:i'),
        ])->assertOk();

        $out = \App\Models\Booking::where('is_return_leg', false)->where('source', 'web')->first();
        $ret = \App\Models\Booking::where('is_return_leg', true)->first();
        $this->assertNotNull($ret);
        $this->assertSame($ret->id, $out->linked_booking_id);
        $this->assertSame($out->id, $ret->linked_booking_id);
        // Paired references: same base, outbound ends A, return ends B (like ETO).
        $this->assertStringEndsWith('A', $out->reference);
        $this->assertStringEndsWith('B', $ret->reference);
        $this->assertSame(substr($out->reference, 0, -1), substr($ret->reference, 0, -1));
        // Return leg reverses the route and carries its OWN fare (a round trip is two
        // journeys) — £105 base each way; the RETURN (picked up at the airport) carries
        // the meet & greet (£10) — never the outbound drop-off — so the round trip is
        // £105 + £115 = £220.
        $this->assertSame('Manchester Airport', $ret->pickup_address);
        $this->assertSame('Sheffield S1 2HH', $ret->destination_address);
        $this->assertEqualsWithDelta(115.0, (float) $ret->quoted_price, 0.01);
        $this->assertEqualsWithDelta(105.0, (float) $out->quoted_price, 0.01);
        $groupTotal = $out->invoiceGroupBookings()->sum(fn ($b) => (float) ($b->fareGross() ?? 0));
        $this->assertEqualsWithDelta(220.0, $groupTotal, 0.01);
        // Airport return: meet & greet is applied no matter what — on the leg that
        // collects from the airport only — and the flight landing time is captured.
        $this->assertTrue((bool) ($ret->meta['meet_greet'] ?? false));
        $this->assertFalse((bool) ($out->meta['meet_greet'] ?? false));
        $this->assertFalse($out->isMeetGreet());
        // ...on the leg that collects from the airport (the return), not the drop-off.
        $this->assertNotEmpty($ret->meta['flight_landing_at']);
        $this->assertSame('BA1368', $ret->flight_number);
    }

    // 27 Nov 2026: on an airport pickup the ONE date box is the landing time — the
    // customer isn't asked twice; a missing separate landing time is taken from it.
    public function test_an_airport_return_takes_the_landing_time_from_the_return_pickup_time(): void
    {
        $executive = VehicleType::where('slug', 'executive')->first();
        $ret = now()->addDays(3)->setTime(19, 15);

        $this->post(route('widget.book.store'), [
            'journey_type' => 'return',
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',
            'destination_address' => 'Manchester Airport',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'return_pickup_at' => $ret->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $executive->id, 'passengers' => 2,
            'customer_name' => 'One Box', 'customer_email' => 'guest@example.com', 'customer_phone' => '07464905385',
            'return_flight_number' => 'BA1368',
        ])->assertOk()->assertSessionHasNoErrors();

        $leg = \App\Models\Booking::where('is_return_leg', true)->firstOrFail();
        $this->assertSame('BA1368', $leg->flight_number);
        $this->assertSame($ret->format('Y-m-d H:i'), $leg->meta['flight_landing_at']);
    }

    public function test_a_web_widget_booking_emails_the_office(): void
    {
        // The office is emailed for every widget request — paid or not — so they
        // are aware of the booking and can chase up an unpaid one.
        \Illuminate\Support\Facades\Mail::fake();
        $executive = VehicleType::where('slug', 'executive')->first();

        $this->post(route('widget.book.store'), [
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',
            'destination_address' => 'Leeds',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $executive->id, 'passengers' => 1,
            'customer_name' => 'Office Notice', 'customer_email' => 'guest@example.com', 'customer_phone' => '07464905385',
        ])->assertOk();

        \Illuminate\Support\Facades\Mail::assertSent(
            \App\Mail\OfficeBookingMail::class,
            fn ($m) => $m->hasTo(config('cet.ops_email'))
        );
    }

    public function test_a_return_journey_cannot_be_booked_as_cash(): void
    {
        $executive = VehicleType::where('slug', 'executive')->first();

        $this->post(route('widget.book.store'), [
            'journey_type' => 'return',
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',
            'destination_address' => 'Leeds',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'return_pickup_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $executive->id, 'passengers' => 1,
            'customer_name' => 'Cash Return', 'customer_email' => 'guest@example.com', 'customer_phone' => '07464905385',
            'payment_method' => 'cash',
        ])->assertSessionHasErrors('payment_method');

        $this->assertSame(0, \App\Models\Booking::count());
    }

    public function test_a_return_booking_is_stored_as_a_card_job_not_cash(): void
    {
        $executive = VehicleType::where('slug', 'executive')->first();

        $this->post(route('widget.book.store'), [
            'journey_type' => 'return',
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',
            'destination_address' => 'Leeds',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'return_pickup_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $executive->id, 'passengers' => 1,
            'customer_name' => 'Card Return', 'customer_email' => 'guest@example.com', 'customer_phone' => '07464905385',
            'payment_method' => 'card',
        ])->assertOk();

        $out = \App\Models\Booking::where('is_return_leg', false)->where('source', 'web')->first();
        $ret = \App\Models\Booking::where('is_return_leg', true)->first();
        $this->assertSame('card', $out->payment_method?->value);
        $this->assertSame('card', $ret->payment_method?->value);
    }

    public function test_a_sheffield_to_manchester_airport_executive_is_the_fixed_price(): void
    {
        // Regression: keeping the chosen airport address (not rewriting it to the
        // street name) means the fixed-price rule applies — £110, not distance pricing.
        $exec = VehicleType::where('slug', 'executive')->first();
        $res = $this->postJson(route('widget.prices'), [
            'pickup' => '9 Harney Close, Darnall, Sheffield, S9 5BW',
            'destination' => 'Manchester Airport T2 West Multi Storey - P3, Melbourne Ave, Manchester, UK, M90 5PR',
        ])->assertOk();

        $execOption = collect($res->json('options'))->firstWhere('id', $exec->id);
        $this->assertSame(105.0, (float) $execOption['price']);
    }

    public function test_a_web_hourly_hire_booking_is_as_directed(): void
    {
        $executive = VehicleType::where('slug', 'executive')->first();

        $this->post(route('widget.book.store'), [
            'journey_type' => 'hourly', 'hours' => 4,
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH', 'destination_address' => null,
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $executive->id, 'passengers' => 2,
            'customer_name' => 'Hourly Hugh', 'customer_email' => 'guest@example.com', 'customer_phone' => '07464905385',
        ])->assertOk();

        $booking = \App\Models\Booking::firstWhere('source', 'web');
        $this->assertTrue($booking->isHourlyHire());
        $this->assertSame(4, $booking->hourlyHours());
        $this->assertSame('As directed (hourly hire)', $booking->destination_address);
    }

    public function test_a_web_booking_defaults_to_cash_so_the_driver_collects(): void
    {
        // A web booking takes no card up front, so the customer pays on the day
        // and the DRIVER collects. Stamping it 'card' told the driver "collect
        // nothing" and lost the fare — regression guard.
        $executive = VehicleType::where('slug', 'executive')->first();

        $this->post(route('widget.book.store'), [
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',      // NOT an airport pickup
            'destination_address' => 'Manchester Airport',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $executive->id, 'passengers' => 2,
            'customer_name' => 'Cash Carl', 'customer_email' => 'guest@example.com', 'customer_phone' => '07464905385',
        ])->assertOk();

        $booking = \App\Models\Booking::firstWhere('source', 'web');
        $this->assertSame('cash', $booking->payment_method?->value);

        // With a fare, the driver link tells them to collect it — never "nothing".
        $booking->forceFill(['final_price' => 120])->save();
        $line = (string) $booking->fresh()->driverCollectLine();
        $this->assertStringContainsString('collect (cash)', $line);
        $this->assertStringNotContainsString('collect nothing', $line);
    }

    public function test_a_web_fare_paid_online_via_square_is_not_collected_again(): void
    {
        // If the customer DOES pay online, Square records it and the driver must
        // not also collect cash — that would double-charge. The business holds the
        // money and pays the driver via payroll instead.
        $executive = VehicleType::where('slug', 'executive')->first();
        $booking = \App\Models\Booking::factory()->forVehicleType($executive)->create([
            'source' => 'web',
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',
            'destination_address' => 'Manchester Airport',
            'payment_method' => 'cash',
            'payment_status' => 'pending',
            'final_price' => 120,
        ]);

        $booking->markFarePaid('sq_fare_1', 120.0);
        $booking->refresh();

        $this->assertTrue($booking->businessCollectedCash());
        $this->assertNull($booking->cashDueToDriver());
        $this->assertStringContainsString('collect nothing', (string) $booking->driverCollectLine());
    }

    public function test_minibus_xl_card_is_present_but_hidden_until_needed(): void
    {
        // The XL card is rendered so its price is ready, but starts hidden — it's
        // only revealed client-side when the party/luggage outgrows the 8-Seater.
        $html = $this->get(route('widget.book'))->assertOk()
            ->assertSee('Standard Minibus')
            ->assertSee('data-slug="minibus-8-xl"', false)
            ->getContent();

        // The XL <label> carries the `hidden` attribute out of the box.
        $this->assertMatchesRegularExpression(
            '/data-slug="minibus-8-xl"[^>]*\shidden/',
            $html,
            'The Minibus XL card should be hidden by default.'
        );
    }

    public function test_the_bulk_prices_endpoint_returns_a_price_per_vehicle(): void
    {
        $res = $this->postJson(route('widget.prices'), [
            'pickup' => 'Sheffield S1 2HH',
            'destination' => 'Manchester Airport',
        ])->assertOk();

        $options = $res->json('options');
        $this->assertNotEmpty($options);
        // Every active vehicle is priced (a figure or "On request"), keyed by id.
        foreach ($options as $o) {
            $this->assertArrayHasKey('id', $o);
            $this->assertArrayHasKey('formatted', $o);
        }
    }

    public function test_a_large_minibus_party_is_auto_upgraded_to_xl(): void
    {
        $minibus = VehicleType::where('slug', 'minibus-8')->first();

        // 8 passengers is beyond the standard Minibus (7) — upgrade to XL.
        $this->post(route('widget.book.store'), [
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH', 'destination_address' => 'Leeds',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $minibus->id, 'passengers' => 8,
            'suitcases' => 0, 'hand_luggage' => 0,
            'customer_name' => 'Big Group', 'customer_email' => 'guest@example.com', 'customer_phone' => '07464905385',
        ])->assertOk();

        $booking = \App\Models\Booking::firstWhere('source', 'web');
        $this->assertSame('minibus-8-xl', $booking->vehicleType->slug);
    }

    public function test_a_heavy_luggage_minibus_is_auto_upgraded_to_xl(): void
    {
        $minibus = VehicleType::where('slug', 'minibus-8')->first();

        // Within passenger limit but too many bags for the standard Minibus (5).
        $this->post(route('widget.book.store'), [
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH', 'destination_address' => 'Leeds',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $minibus->id, 'passengers' => 4,
            'suitcases' => 5, 'hand_luggage' => 3,
            'customer_name' => 'Lots of Bags', 'customer_email' => 'guest@example.com', 'customer_phone' => '07464905385',
        ])->assertOk();

        $booking = \App\Models\Booking::firstWhere('source', 'web');
        $this->assertSame('minibus-8-xl', $booking->vehicleType->slug);
    }

    public function test_a_web_booking_captures_extras_and_flight(): void
    {
        $exec = VehicleType::where('slug', 'executive')->first();

        $this->post(route('widget.book.store'), [
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH', 'destination_address' => 'Manchester Airport',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $exec->id, 'passengers' => 2, 'suitcases' => 1, 'hand_luggage' => 1,
            'flight_number' => 'ba1368', 'meet_greet' => 1, 'child_seats' => 2, 'stopovers' => 1,
            'customer_name' => 'Extras User', 'customer_email' => 'guest@example.com', 'customer_phone' => '07464905385',
            'notes' => 'Please call on arrival',
        ])->assertOk();

        $b = \App\Models\Booking::firstWhere('source', 'web');
        $this->assertSame('BA1368', $b->flight_number);
        $this->assertSame(2, $b->meta['child_seats']);
        // Sheffield → Manchester Airport is a DROP-OFF: a ticked meet & greet is never
        // kept or noted on a departure (arrivals only).
        $this->assertFalse((bool) ($b->meta['meet_greet'] ?? false));
        $this->assertStringNotContainsString('Meet & greet', (string) $b->special_requests);
        $this->assertStringContainsString('child seat', (string) $b->special_requests);
        $this->assertStringContainsString('2× child seats', (string) $b->special_requests);
        $this->assertStringContainsString('Please call on arrival', (string) $b->special_requests);
    }

    public function test_a_vat_invoice_request_routes_billing_to_transfers(): void
    {
        $exec = VehicleType::where('slug', 'executive')->first();
        $base = [
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH', 'destination_address' => 'Manchester Airport',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $exec->id, 'passengers' => 2,
            'customer_name' => 'VAT User', 'customer_email' => 'guest@example.com', 'customer_phone' => '07464905385',
        ];
        $biz = ['business_name' => 'Acme Ltd', 'business_address' => '1 High St, Sheffield S1 1AA', 'business_vat_number' => 'GB123456789'];

        // Ticked → Central Executive Transfers.
        $this->post(route('widget.book.store'), $base + ['vat_invoice' => 1] + $biz)->assertOk();
        $b = \App\Models\Booking::firstWhere('source', 'web');
        $this->assertTrue((bool) $b->meta['vat_invoice_requested']);
        $this->assertSame('transfers', $b->billingEntity());

        \App\Models\Booking::query()->delete();

        // Unticked → sister company Central Executive Chauffeurs (when configured).
        config([
            'services.square_chauffeurs.access_token' => 'CHAUFFEURS_TOKEN',
            'services.square_chauffeurs.location_id' => 'CHAUFFEURS_LOC',
        ]);
        $this->post(route('widget.book.store'), $base)->assertOk();
        $b2 = \App\Models\Booking::firstWhere('source', 'web');
        $this->assertFalse((bool) ($b2->meta['vat_invoice_requested'] ?? false));
        $this->assertSame('chauffeurs', $b2->billingEntity());
    }

    public function test_a_vat_invoice_requires_business_details_and_stores_them(): void
    {
        $exec = VehicleType::where('slug', 'executive')->first();
        $base = [
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH', 'destination_address' => 'Manchester Airport',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $exec->id, 'passengers' => 2,
            'customer_name' => 'VAT User', 'customer_email' => 'guest@example.com', 'customer_phone' => '07464905385', 'vat_invoice' => 1,
        ];

        // No business details → rejected.
        $this->post(route('widget.book.store'), $base)
            ->assertSessionHasErrors(['business_name', 'business_address'])
            ->assertSessionDoesntHaveErrors('business_vat_number');
        $this->assertSame(0, \App\Models\Booking::count());

        // With them → stored on the booking and shown on the VAT invoice.
        $this->post(route('widget.book.store'), $base + [
            'business_name' => 'Acme Ltd', 'business_address' => '1 High St, Sheffield S1 1AA', 'business_vat_number' => 'gb123456789',
        ])->assertOk();

        $b = \App\Models\Booking::firstWhere('source', 'web');
        $this->assertSame('Acme Ltd', $b->meta['vat_details']['name']);
        $this->assertSame('GB123456789', $b->meta['vat_details']['vat_number']); // upper-cased

        $pdf = app(\App\Services\Payments\InvoicePdf::class)->renderReceipt($b->fresh());
        $this->assertStringContainsString('%PDF', substr($pdf, 0, 8));
    }

    public function test_a_vat_invoice_booking_is_stored_as_card_not_cash(): void
    {
        // "VAT bookings are always card" — even a one-way, and even if a cash choice
        // slips through from a direct POST, the driver never collects cash on a VAT job.
        $exec = VehicleType::where('slug', 'executive')->first();
        $base = [
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',
            'destination_address' => 'Manchester Airport',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $exec->id, 'passengers' => 2,
            'customer_name' => 'VAT User', 'customer_email' => 'guest@example.com', 'customer_phone' => '07464905385',
            'vat_invoice' => 1,
            'business_name' => 'Acme Ltd', 'business_address' => '1 High St, Sheffield S1 1AA', 'business_vat_number' => 'GB123456789',
        ];

        // Even with an explicit cash choice, a VAT booking is stored as card.
        $this->post(route('widget.book.store'), $base + ['payment_method' => 'cash'])->assertOk();
        $b = \App\Models\Booking::firstWhere('source', 'web');
        $this->assertSame('card', $b->payment_method->value);
        $this->assertTrue($b->vatInvoiceRequested());
        $this->assertFalse($b->isCashCollectJob());
    }

    public function test_a_plain_one_way_without_vat_still_defaults_to_cash(): void
    {
        $exec = VehicleType::where('slug', 'executive')->first();
        $this->post(route('widget.book.store'), [
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',
            'destination_address' => 'Rotherham S60 1AA',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $exec->id, 'passengers' => 2,
            'customer_name' => 'Cash User', 'customer_email' => 'guest@example.com', 'customer_phone' => '07464905385',
        ])->assertOk();
        $b = \App\Models\Booking::firstWhere('source', 'web');
        $this->assertSame('cash', $b->payment_method->value);
        $this->assertTrue($b->isCashCollectJob());
        $this->assertFalse($b->vatInvoiceRequested());
    }

    public function test_a_one_way_with_an_explicit_card_choice_is_a_card_job(): void
    {
        // When the customer explicitly chooses CARD on a plain one-way, it's a card
        // job (awaiting payment) — NOT cash-collect. The office then sees "Incomplete
        // booking (awaiting payment)" and the driver collects nothing; markFarePaid()
        // settles it when they pay. (Previously a card choice was silently stored as
        // cash — regression guard.)
        $exec = VehicleType::where('slug', 'executive')->first();
        $this->post(route('widget.book.store'), [
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',
            'destination_address' => 'Rotherham S60 1AA',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $exec->id, 'passengers' => 2,
            'customer_name' => 'Card Carl', 'customer_email' => 'guest@example.com', 'customer_phone' => '07464905385',
            'payment_method' => 'card',
        ])->assertOk();
        $b = \App\Models\Booking::firstWhere('source', 'web');
        $this->assertSame('card', $b->payment_method->value);
        $this->assertFalse($b->isCashCollectJob());
    }

    public function test_booking_for_someone_else_makes_them_the_lead_passenger(): void
    {
        $exec = VehicleType::where('slug', 'executive')->first();

        $this->post(route('widget.book.store'), [
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',
            'destination_address' => 'Manchester Airport',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $exec->id, 'passengers' => 1,
            'customer_name' => 'The Booker', 'customer_email' => 'guest@example.com', 'customer_phone' => '07464905385',
            'booking_for_other' => 1, 'lead_passenger_name' => 'Jane Passenger', 'lead_passenger_phone' => '07999888777',
        ])->assertOk();

        $b = \App\Models\Booking::firstWhere('source', 'web');
        $this->assertSame('Jane Passenger', $b->meta['lead_name']);
        $this->assertSame('Jane Passenger', $b->displayName());
        $this->assertStringContainsString('Booked by The Booker', (string) $b->special_requests);
    }

    public function test_a_pa_booking_on_her_bosss_record_says_she_booked_it(): void
    {
        // Abi (PA) books with her email, which sits on TJ's customer record (7 Dec 2026).
        $tj = \App\Models\Customer::create(['name' => 'TJ Curran', 'email' => 'pa@lbf.example', 'phone' => '07111222333']);
        $exec = VehicleType::where('slug', 'executive')->first();

        $this->post(route('widget.book.store'), [
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',
            'destination_address' => 'Manchester Airport',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $exec->id, 'passengers' => 1,
            'customer_name' => 'Abi Atkin', 'customer_email' => 'pa@lbf.example', 'customer_phone' => '07464905385',
            'booking_for_other' => 1, 'lead_passenger_name' => 'Jason Bowlin', 'lead_passenger_phone' => '07999888777',
        ])->assertOk();

        $b = \App\Models\Booking::firstWhere('source', 'web');
        $this->assertSame($tj->id, $b->customer_id); // stays on the account record
        $this->assertSame('Abi Atkin', $b->meta['booked_by']);
        $this->assertStringContainsString('Booked by Abi Atkin', (string) $b->special_requests);
        $this->assertStringNotContainsString('TJ Curran', (string) $b->special_requests);
    }

    public function test_child_seats_are_capped_at_two_in_total(): void
    {
        $exec = VehicleType::where('slug', 'executive')->first();

        $this->post(route('widget.book.store'), [
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',
            'destination_address' => 'Leeds',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $exec->id, 'passengers' => 4,
            'customer_name' => 'Seat Family', 'customer_email' => 'guest@example.com', 'customer_phone' => '07464905385',
            'child_seats' => 2, 'booster_seats' => 2, 'infant_seats' => 2, // 6 → capped to 2
        ])->assertOk();

        $b = \App\Models\Booking::firstWhere('source', 'web');
        $total = (int) ($b->meta['child_seats'] ?? 0) + (int) ($b->meta['booster_seats'] ?? 0) + (int) ($b->meta['infant_seats'] ?? 0);
        $this->assertSame(2, $total);
    }

    public function test_a_booking_without_a_postcode_is_accepted(): void
    {
        // Postcode is optional (airports/venues have none) — a booking without one
        // must go through, not be blocked.
        $exec = VehicleType::where('slug', 'executive')->first();

        $this->post(route('widget.book.store'), [
            'pickup_address' => 'Manchester Airport (MAN)', // an airport, no postcode
            'destination_address' => 'Sheffield S1 2HH',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $exec->id, 'passengers' => 1,
            'customer_name' => 'No Postcode', 'customer_email' => 'guest@example.com', 'customer_phone' => '07464905385',
            'flight_number' => 'BA1368', 'flight_landing_at' => now()->addDay()->format('Y-m-d\TH:i'),
        ])->assertOk();

        $this->assertSame(1, \App\Models\Booking::where('source', 'web')->count());
    }

    public function test_an_on_request_vehicle_lands_as_a_quote_request(): void
    {
        // Rolls Royce (POA) has no online price and no payment method — it's a
        // "request a quote": it still lands as a pending booking, flagged so the
        // office knows to email a price back, and the thanks page says so.
        $rolls = VehicleType::where('slug', 'rolls-royce-ghost')->first();

        $this->post(route('widget.book.store'), [
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',
            'destination_address' => 'Chatsworth House',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $rolls->id, 'passengers' => 2,
            'customer_name' => 'Wants A Quote', 'customer_phone' => '07464905385',
            'customer_email' => 'quote@example.com',
            // No payment_method sent — the widget hides it for a quote request.
        ])->assertOk()->assertSee('Quote request received');

        $booking = \App\Models\Booking::firstWhere('source', 'web');
        $this->assertNotNull($booking);
        $this->assertTrue((bool) ($booking->meta['quote_request'] ?? false));
        $this->assertNull($booking->quoted_price);
    }

    public function test_an_airport_pickup_time_is_the_flight_landing_time(): void
    {
        $exec = VehicleType::where('slug', 'executive')->first();
        $day = now()->addDays(3)->format('Y-m-d');

        // The customer typed 10:00 for pickup but the flight lands at 11:20 — the
        // pickup is the landing time (UK-local, not shifted).
        $this->post(route('widget.book.store'), [
            'pickup_address' => 'Manchester Airport (MAN)', 'destination_address' => 'Sheffield S1 2HH',
            'pickup_at' => $day.'T10:00',
            'vehicle_type_id' => $exec->id, 'passengers' => 1,
            'customer_name' => 'Landing Lucy', 'customer_phone' => '07464905385',
            'customer_email' => 'lucy@example.com',
            'flight_number' => 'BA1368', 'flight_landing_at' => $day.'T11:20',
        ])->assertOk();

        $b = \App\Models\Booking::firstWhere('source', 'web');
        $this->assertSame($day.' 11:20', $b->pickup_at->timezone(config('app.timezone'))->format('Y-m-d H:i'));
    }

    public function test_a_one_way_airport_pickup_forces_meet_and_greet_into_the_fare(): void
    {
        // Meet & greet is mandatory on an airport arrival and baked into the price —
        // forced on server-side even if the form didn't send it, and the £10 is added
        // to the stored fare (so £105 executive → £115).
        config(['cet.surcharges.meet_greet' => 10]);
        $exec = VehicleType::where('slug', 'executive')->first();

        $this->post(route('widget.book.store'), [
            'pickup_address' => 'Manchester Airport (MAN)', 'destination_address' => 'Sheffield S1 2HH',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $exec->id, 'passengers' => 1,
            'customer_name' => 'Arrival Annie', 'customer_phone' => '07464905385',
            'customer_email' => 'annie@example.com',
            'flight_number' => 'BA1368', 'flight_landing_at' => now()->addDay()->format('Y-m-d\TH:i'),
            // NB: no meet_greet sent — the server must force it.
        ])->assertOk();

        $b = \App\Models\Booking::firstWhere('source', 'web');
        $this->assertTrue((bool) ($b->meta['meet_greet'] ?? false));
        $this->assertEqualsWithDelta(115.0, (float) $b->quoted_price, 0.01); // 105 + 10 m&g
    }

    public function test_a_one_way_airport_departure_gets_no_meet_and_greet(): void
    {
        // Dropping someone AT the airport is not an arrival — no meet & greet, £105.
        config(['cet.surcharges.meet_greet' => 10]);
        $exec = VehicleType::where('slug', 'executive')->first();

        $this->post(route('widget.book.store'), [
            'pickup_address' => 'Sheffield S1 2HH', 'destination_address' => 'Manchester Airport (MAN)',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $exec->id, 'passengers' => 1,
            'customer_name' => 'Departing Dave', 'customer_email' => 'guest@example.com', 'customer_phone' => '07464905385',
        ])->assertOk();

        $b = \App\Models\Booking::firstWhere('source', 'web');
        $this->assertFalse((bool) ($b->meta['meet_greet'] ?? false));
        $this->assertEqualsWithDelta(105.0, (float) $b->quoted_price, 0.01);
    }

    public function test_a_normal_minibus_party_stays_a_standard_minibus(): void
    {
        $minibus = VehicleType::where('slug', 'minibus-8')->first();

        $this->post(route('widget.book.store'), [
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH', 'destination_address' => 'Leeds',
            'pickup_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $minibus->id, 'passengers' => 6,
            'suitcases' => 2, 'hand_luggage' => 2,
            'customer_name' => 'Normal Group', 'customer_email' => 'guest@example.com', 'customer_phone' => '07464905385',
        ])->assertOk();

        $booking = \App\Models\Booking::firstWhere('source', 'web');
        $this->assertSame('minibus-8', $booking->vehicleType->slug);
    }

    // Directors, 2 Dec 2026: ALWAYS take an email (confirmations, prices, pay links).
    public function test_a_website_booking_always_needs_an_email(): void
    {
        $executive = VehicleType::where('slug', 'executive')->first();
        $payload = [
            'pickup_address' => 'Sheffield S1 2HH', 'pickup_postcode' => 'S1 2HH',
            'destination_address' => 'Manchester Airport',
            'pickup_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'vehicle_type_id' => $executive->id, 'passengers' => 1,
            'customer_name' => 'Marty Example', 'customer_phone' => '07700900321',
        ];
        $this->post(route('widget.book.store'), $payload)->assertSessionHasErrors('customer_email');
        $this->assertSame(0, \App\Models\Booking::count());

        $this->post(route('widget.book.store'), $payload + ['customer_email' => 'marty@example.com'])->assertOk();
        $this->assertSame('marty@example.com', \App\Models\Booking::first()->customer->email);

        $this->get(route('widget.book'))->assertSee('name="customer_email" value="" type="email" autocomplete="email" required', false);
    }
}
