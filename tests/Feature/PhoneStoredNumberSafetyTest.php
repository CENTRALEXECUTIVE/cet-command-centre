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
 * A number that already carries its country code ("+47…", "0047…", or a UK "0…")
 * must never be re-read by the bare ten-digit guesses: a Norwegian, Icelandic,
 * Lebanese or Brussels number is ten digits long in international form, and was
 * being saved, dialled and messaged as a US or UK number (QA 16 Dec 2026).
 */
class PhoneStoredNumberSafetyTest extends TestCase
{
    use RefreshDatabase;

    /** Real ten-digit international numbers (country code included). */
    private const TEN_DIGIT_INTERNATIONAL = [
        '+47 912 34 567' => '+4791234567',   // Norway mobile (was +1 479, Arkansas)
        '+47 412 34 567' => '+4741234567',   // Norway mobile (was +1 474)
        '+354 555 1234' => '+3545551234',    // Iceland (was +44 354…)
        '+961 3 123 456' => '+9613123456',   // Lebanon mobile (was +44 961…)
        '+32 2 123 45 67' => '+3221234567',  // Brussels (was +44 322…)
        '+36 1 234 5678' => '+3612345678',   // Budapest (was +44 361…)
        '+43 1 2345678' => '+4312345678',    // Vienna (was +1 431, Manitoba)
        '+65 9123 4567' => '+6591234567',    // Singapore mobile (was +1 659)
        '+64 9 123 4567' => '+6491234567',   // Auckland
        '0047 912 34 567' => '+4791234567',  // 00 prefix says the same
    ];

    public function test_a_ten_digit_international_number_keeps_its_country(): void
    {
        foreach (self::TEN_DIGIT_INTERNATIONAL as $typed => $e164) {
            $this->assertSame($e164, Phone::e164($typed), $typed);
            $this->assertSame($e164, Phone::normalise($typed), $typed);
            $this->assertSame(ltrim($e164, '+'), Phone::wa($typed), $typed);
            $this->assertTrue(Phone::isForeign($typed), $typed.' must go through the office, not the masked line');
            // And the stored value reads back as itself.
            $this->assertSame($e164, Phone::e164($e164), $e164);
        }
    }

    public function test_bare_ten_digit_numbers_are_never_guessed_as_uk(): void
    {
        // Directors, 16 Dec 2026: ten bare digits are not a UK number. Only one that
        // can ONLY be American becomes +1; anything that could be either is not placed.
        $this->assertSame('+12125550123', Phone::e164('2125550123'));
        $this->assertNull(Phone::e164('7700900123'));
        $this->assertNull(Phone::e164('1143998242'));
        $this->assertNull(Phone::e164('2032740294')); // London 020 3274 0294 or Connecticut: ask
        // A number already ON FILE in that shape is still dialled as before (UK mobile).
        $this->assertSame('+447700900123', Phone::storedE164('7700900123'));
        $this->assertNull(Phone::storedE164('1143998242'));
        $this->assertSame('+447700900123', Phone::e164('+7700900123')); // legacy: never a real +7 number
    }

    public function test_a_short_uk_number_is_never_turned_into_an_american_one(): void
    {
        // 0 + 8 digits is a mistyped UK number; it must stay UK (and be warned on),
        // not become +1 443 (Maryland) because 44 + 8 digits happens to be ten long.
        $this->assertSame('+4434839220', Phone::e164('034839220'));
        $this->assertSame('+4442406944', Phone::e164('042406944'));
        $this->assertFalse(Phone::isForeign('034839220'));
        $this->assertNotNull(Phone::problem('034839220'));
    }

    public function test_every_display_format_saves_back_to_the_same_number(): void
    {
        // The edit form pre-fills Phone::display(); saving it again must store the
        // identical E.164, for every country and length we lay out.
        mt_srand(20261216);
        $codes = ['44', '1', '353', '33', '34', '49', '39', '31', '32', '41', '43', '45', '46', '47', '48', '30',
            '351', '352', '354', '356', '357', '961', '971', '974', '966', '91', '92', '61', '64', '27', '20', '7',
            '52', '55', '65', '81', '86', '212', '234', '380', '852', '972'];
        $checked = 0;
        foreach ($codes as $code) {
            for ($len = 7; $len <= 12; $len++) {
                for ($k = 0; $k < 15; $k++) {
                    $rest = (string) mt_rand(1, 9);
                    while (strlen($rest) < $len) {
                        $rest .= mt_rand(0, 9);
                    }
                    $e164 = '+'.$code.$rest;
                    if (strlen($code.$rest) > 15 || Phone::e164($e164) !== $e164) {
                        continue; // not a form we'd store
                    }
                    $shown = Phone::display($e164);
                    $this->assertSame($e164, Phone::e164(Phone::normalise($shown)), "$e164 shown as '$shown'");
                    $checked++;
                }
            }
        }
        $this->assertGreaterThan(2000, $checked);
    }

    public function test_a_norwegian_lead_passenger_number_is_saved_as_norwegian(): void
    {
        $vt = VehicleType::first() ?? VehicleType::create(['name' => 'Executive', 'slug' => 'executive', 'passenger_capacity' => 4, 'affects_rotation' => true]);
        $b = app(BookingService::class)->createFromForm([
            'customer_name' => 'Steve Webster', 'lead_name' => 'Ola Nordmann', 'lead_phone' => '+47 912 34 567',
            'customer_phone' => '07800799157', 'customer_email' => 'steve@example.com',
            'pickup_address' => 'Manchester Airport M90 1QX', 'destination_address' => 'Oxspring S36 8YW',
            'pickup_at' => now()->addDays(2)->format('Y-m-d H:i'), 'vehicle_type_id' => $vt->id,
            'passengers' => 1, 'journey_type' => 'one_way', 'payment_method' => 'card', 'quoted_price' => 165,
        ], User::factory()->create(['role' => UserRole::Admin]));

        $this->assertSame('+4791234567', $b->fresh()->leadPhone());
    }

    public function test_lookup_shows_a_norwegian_number_as_norwegian(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin)->getJson(route('phone.lookup', ['n' => '+47 912 34 567']))
            ->assertJson(['ok' => true, 'e164' => '+4791234567', 'place' => 'Norway']);
    }
}
