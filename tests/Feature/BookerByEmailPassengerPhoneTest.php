<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\User;
use App\Models\VehicleType;
use App\Services\Accounts\CustomerAccount;
use App\Services\Accounts\CustomerMerger;
use App\Services\BookingService;
use Database\Seeders\VehicleTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Directors, 2 Dec 2026: Claire books for her colleagues. The booker is found by EMAIL;
 * the phone typed (Bill's, Guillaume's) is the passenger's and stays on that booking.
 */
class BookerByEmailPassengerPhoneTest extends TestCase
{
    use RefreshDatabase;

    private function data(array $o = []): array
    {
        return array_merge([
            'customer_name' => 'Claire Green', 'lead_name' => 'Guillaume Woringer',
            'customer_phone' => '+33664200875', 'customer_email' => 'cgreen@jeldwen.com',
            'vehicle_type_id' => VehicleType::where('slug', 'executive')->value('id'), 'journey_type' => 'one_way',
            'pickup_at' => now()->addDays(6)->format('Y-m-d H:i'), 'pickup_address' => 'Manchester Airport T2',
            'destination_address' => 'Unit 3A Bessemer Park, Sheffield S9 1DZ', 'passengers' => 1,
            'payment_method' => 'card', 'quoted_price' => 105,
        ], $o);
    }

    public function test_booking_for_a_colleague_files_under_the_bookers_record_with_the_passengers_number(): void
    {
        $this->seed(VehicleTypeSeeder::class);
        // Claire's real record (credit, Bill's old number on it) + a stray one holding +33.
        $claire = Customer::create(['name' => 'Claire Green', 'email' => 'cgreen@jeldwen.com', 'phone' => '+17043785700']);
        app(CustomerAccount::class)->add($claire, 264, 'Credit from cancelled X');
        Customer::create(['name' => 'Claire  Green', 'email' => 'cgreen@jeldwen.com', 'phone' => '+33664200875']);

        $b = app(BookingService::class)->createFromForm($this->data(), User::factory()->admin()->create());

        $this->assertSame($claire->id, $b->customer_id, 'the record with her credit');
        $this->assertSame('+33664200875', $b->customerContactNumber(), 'Guillaume\'s number is this booking\'s contact');
        $this->assertSame('+17043785700', $claire->fresh()->phone, 'booker record not overwritten');
        $this->assertSame('Guillaume Woringer', $b->displayName());
        $this->assertGreaterThan(0, app(CustomerAccount::class)->creditUsable($b->fresh()));
    }

    public function test_a_new_booker_never_gets_the_passengers_number_saved_as_theirs(): void
    {
        $this->seed(VehicleTypeSeeder::class);
        $b = app(BookingService::class)->createFromForm($this->data(['customer_email' => 'new.pa@example.com']), null);

        $this->assertNull($b->customer->phone);
        $this->assertSame('+33664200875', $b->customerContactNumber());
    }

    public function test_duplicate_records_merge_into_the_one_with_credit_and_bookings_keep_their_numbers(): void
    {
        $claire = Customer::create(['name' => 'Claire Green', 'email' => 'cgreen@jeldwen.com', 'phone' => '+17043785700']);
        app(CustomerAccount::class)->add($claire, 264, 'Credit');
        $stray = Customer::create(['name' => 'Claire  Green', 'email' => 'CGreen@jeldwen.com', 'phone' => '+33664200875']);
        $billJob = Booking::factory()->create(['customer_id' => $claire->id]);
        $oldJob = Booking::factory()->create(['customer_id' => $stray->id]);

        $r = app(CustomerMerger::class)->mergeByEmail('cgreen@jeldwen.com', clearPhone: true);

        $this->assertSame($claire->id, $r['kept']);
        $this->assertSame($claire->id, $oldJob->fresh()->customer_id);
        $this->assertSame('+33664200875', $oldJob->fresh()->customerContactNumber());
        $this->assertSame('+17043785700', $billJob->fresh()->customerContactNumber(), 'Bill\'s job keeps Bill\'s number');
        $this->assertNull($claire->fresh()->phone);
        $this->assertSame(264.0, $claire->fresh()->accountBalance());
        $this->assertNull($stray->fresh()->email);
        $this->assertSame($claire->id, Customer::bestByEmail('cgreen@jeldwen.com')->id);
    }

    public function test_the_confirmation_names_the_booker_and_lists_the_lead_passenger(): void
    {
        $this->seed(VehicleTypeSeeder::class);
        $b = app(BookingService::class)->createFromForm($this->data(), User::factory()->admin()->create());
        $html = (new \App\Mail\BookingConfirmationMail($b->fresh()))->render();

        $this->assertMatchesRegularExpression('/Name:<\/td>\s*<td[^>]*>Claire Green/', $html);
        $this->assertMatchesRegularExpression('/Lead passenger:<\/td>\s*<td[^>]*>Guillaume Woringer/', $html);
    }

    public function test_a_customer_signed_in_on_a_merged_record_books_as_the_live_one(): void
    {
        $this->seed(VehicleTypeSeeder::class);
        $live = Customer::create(['name' => 'Claire Green', 'email' => 'cgreen@jeldwen.com']);
        $old = Customer::create(['name' => 'Claire Green (merged into #'.$live->id.')', 'phone' => null]);
        $this->assertSame($live->id, $old->canonical()->id);

        $this->withSession([\App\Http\Controllers\Widget\CustomerAccountController::SESSION_KEY => $old->id])
            ->post(route('widget.book.store'), [
                'pickup_address' => 'Unit 3A Bessemer Park, Sheffield', 'pickup_postcode' => 'S9 1DZ',
                'destination_address' => 'Manchester Airport T2', 'destination_postcode' => 'M90 5PR',
                'pickup_at' => now()->addDays(5)->format('Y-m-d\TH:i'),
                'vehicle_type_id' => VehicleType::where('slug', 'executive')->value('id'), 'passengers' => 1,
                'customer_name' => 'Claire Green', 'customer_email' => 'cgreen@jeldwen.com', 'payment_method' => 'card',
            ])->assertOk();

        $this->assertSame($live->id, Booking::firstWhere('source', 'web')->customer_id);
    }

    public function test_my_account_on_a_merged_record_shows_all_the_live_records_bookings(): void
    {
        $live = Customer::create(['name' => 'Claire Green', 'email' => 'cgreen@jeldwen.com']);
        $old = Customer::create(['name' => 'Claire Green (merged into #'.$live->id.')']);
        Booking::factory()->create(['customer_id' => $live->id, 'reference' => 'CET-2B85BA', 'pickup_at' => now()->addDays(4)]);

        $this->withSession([\App\Http\Controllers\Widget\CustomerAccountController::SESSION_KEY => $old->id])
            ->get(route('widget.account'))->assertOk()->assertSee('CET-2B85BA');
    }
}
