<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Models\VehicleType;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Usha books for Sai (directors, 10 Dec 2026): the passenger's own mobile has a place
 * of its own. The driver's masked line connects to it; confirmations stay with Usha.
 */
class LeadPassengerPhoneTest extends TestCase
{
    use RefreshDatabase;

    private function data(array $o = []): array
    {
        $vt = VehicleType::first() ?? VehicleType::create(['name' => 'Executive', 'slug' => 'executive', 'passenger_capacity' => 4, 'affects_rotation' => true]);

        return array_merge([
            'customer_name' => 'Usha Champaneri', 'lead_name' => 'Sai Gadhia',
            'customer_phone' => '07458144750', 'customer_email' => 'usha@example.com',
            'pickup_address' => 'Ecclesall Road, Sheffield S11 8HY', 'destination_address' => 'Manchester Airport M90 1QX',
            'pickup_at' => now()->addDays(5)->format('Y-m-d H:i'), 'vehicle_type_id' => $vt->id,
            'passengers' => 1, 'journey_type' => 'one_way', 'payment_method' => 'card', 'quoted_price' => 105,
        ], $o);
    }

    public function test_passenger_mobile_is_saved_and_used_for_the_driver_not_for_confirmations(): void
    {
        $b = app(BookingService::class)->createFromForm($this->data(['lead_phone' => '07700 900123']), User::factory()->create(['role' => UserRole::Admin]));
        $b = $b->fresh();

        $this->assertSame('+447700900123', $b->leadPhone());
        $this->assertSame('+447700900123', $b->currentCustomerContactNumber(), 'masking connects the driver to the passenger');
        $this->assertStringEndsWith('7458144750', (string) $b->customerContactNumber(), 'confirmations still go to the booker');
    }

    public function test_it_can_be_added_later_on_edit_and_cleared(): void
    {
        $b = app(BookingService::class)->createFromForm($this->data(), null);
        $this->assertNull($b->fresh()->leadPhone());
        $this->assertStringEndsWith('7458144750', (string) $b->fresh()->currentCustomerContactNumber());

        app(BookingService::class)->updateFromForm($b->fresh(), $this->data(['lead_phone' => '07700900123']));
        $this->assertSame('+447700900123', $b->fresh()->leadPhone());

        app(BookingService::class)->updateFromForm($b->fresh(), $this->data(['lead_phone' => '']));
        $this->assertNull($b->fresh()->leadPhone());
    }

    public function test_booking_page_and_edit_form_show_it(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $b = app(BookingService::class)->createFromForm($this->data(['lead_phone' => '07700900123']), $admin);
        $this->actingAs($admin)->get(route('bookings.show', $b))->assertOk()->assertSee('Passenger mobile')->assertSee('+447700900123');
        $this->actingAs($admin)->get(route('bookings.edit', $b))->assertOk()->assertSee('name="lead_phone"', false)->assertSee('value="07700 900123"', false);
    }

    public function test_form_shows_booker_first_then_a_tick_for_someone_else(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $page = $this->actingAs($admin)->get(route('bookings.create'))->assertOk();
        $page->assertSeeInOrder(['Full name', 'Mobile number', 'Email address', 'Booking for someone else', 'Lead passenger name', 'Lead passenger number'], false);
        $page->assertSee('id="lead-passenger-box" hidden', false);

        $b = app(BookingService::class)->createFromForm($this->data(['lead_phone' => '07700900123']), $admin);
        $this->actingAs($admin)->get(route('bookings.edit', $b))->assertOk()
            ->assertSee('name="booking_for_other" value="1" checked', false);
    }

    public function test_confirmation_email_shows_the_lead_passengers_own_mobile(): void
    {
        // Steve books for Bob Feeser (16 Dec 2026): the booker's email showed only
        // Steve's number. The traveller's mobile is listed too, laid out by country.
        $b = app(BookingService::class)->createFromForm($this->data([
            'customer_name' => 'Steve Webster', 'lead_name' => 'Bob Feeser',
            'customer_phone' => '07800799157', 'lead_phone' => '+1203274-0294',
        ]), User::factory()->create(['role' => UserRole::Admin]))->fresh();
        $b->customer?->forceFill(['phone' => '+447800799157'])->save();

        $html = (new \App\Mail\BookingConfirmationMail($b->fresh()))->render();

        $this->assertStringContainsString('Lead passenger mobile:', $html);
        $this->assertStringContainsString('+1 (203) 274-0294', $html);
        $this->assertStringNotContainsString('Phone number:', $html, 'the booker\'s number is not shown');
        $this->assertStringNotContainsString('07800', $html);
    }

    public function test_booking_page_says_where_a_foreign_passenger_number_is_from(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $b = app(BookingService::class)->createFromForm($this->data(['lead_phone' => '+12032740294']), $admin);

        $this->actingAs($admin)->get(route('bookings.show', $b))->assertOk()
            ->assertSee('+1 (203) 274-0294')->assertSee('Connecticut, United States');
    }
}
