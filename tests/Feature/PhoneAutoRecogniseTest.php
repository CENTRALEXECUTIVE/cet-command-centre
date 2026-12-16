<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Models\VehicleType;
use App\Services\BookingService;
use App\Support\Phone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * No country picker on the lead passenger's number: the system recognises where a
 * number is from and lays it out, like WhatsApp (directors, 16 Dec 2026).
 */
class PhoneAutoRecogniseTest extends TestCase
{
    use RefreshDatabase;

    public function test_lookup_recognises_a_us_number_however_it_is_typed(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        foreach (['+1203274-0294', '001 203 274-0294', '(203) 274-0294', '203-274-0294', '1 203 274 0294'] as $typed) {
            $this->actingAs($admin)->getJson(route('phone.lookup', ['n' => $typed]))
                ->assertOk()
                ->assertJson([
                    'ok' => true, 'e164' => '+12032740294', 'display' => '+1 (203) 274-0294',
                    'place' => 'Connecticut, United States',
                ]);
        }
    }

    public function test_lookup_reads_uk_numbers_as_uk_and_never_guesses_ten_bare_digits(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)->getJson(route('phone.lookup', ['n' => '07800 799157']))
            ->assertJson(['ok' => true, 'e164' => '+447800799157', 'display' => '07800 799157', 'place' => 'United Kingdom']);
        // Ten bare digits that could be UK (missing its 0) or American: not placed, asked.
        $r = $this->actingAs($admin)->getJson(route('phone.lookup', ['n' => '7800799157']))->assertJson(['ok' => false]);
        $this->assertStringContainsString('add the 0', (string) $r->json('problem'));
        $this->assertStringContainsString('+1', (string) $r->json('problem'));
    }

    public function test_lookup_is_office_only(): void
    {
        $driver = User::factory()->create(['role' => UserRole::Driver]);
        $this->actingAs($driver)->getJson(route('phone.lookup', ['n' => '07800799157']))->assertForbidden();
    }

    public function test_a_lead_number_typed_the_american_way_saves_as_us(): void
    {
        $vt = VehicleType::first() ?? VehicleType::create(['name' => 'Executive', 'slug' => 'executive', 'passenger_capacity' => 4, 'affects_rotation' => true]);
        $b = app(BookingService::class)->createFromForm([
            'customer_name' => 'Steve Webster', 'lead_name' => 'Bob Feeser', 'lead_phone' => '(203) 274-0294',
            'customer_phone' => '07800799157', 'customer_email' => 'steve@example.com',
            'pickup_address' => 'Manchester Airport M90 1QX', 'destination_address' => 'Oxspring S36 8YW',
            'pickup_at' => now()->addDays(2)->format('Y-m-d H:i'), 'vehicle_type_id' => $vt->id,
            'passengers' => 1, 'journey_type' => 'one_way', 'payment_method' => 'card', 'quoted_price' => 165,
        ], User::factory()->create(['role' => UserRole::Admin]));

        $this->assertSame('+12032740294', $b->fresh()->leadPhone());
    }

    public function test_the_form_box_has_no_picker_and_shows_the_number_laid_out(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin)->get(route('bookings.create'))->assertOk()
            ->assertSee('data-phone-auto=', false)
            ->assertDontSee('name="lead_phone_country"', false);
        $this->assertSame('07700 900123', Phone::display('+447700900123'));
    }
}
