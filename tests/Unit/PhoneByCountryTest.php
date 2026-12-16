<?php

namespace Tests\Unit;

use App\Support\Phone;
use PHPUnit\Framework\TestCase;

/**
 * Numbers are shown grouped the way that country writes them, and a foreign
 * number says where it's from (directors, 16 Dec 2026: Bob Feeser's
 * +1 203 274 0294 should read like WhatsApp shows it, with the area recognised).
 */
class PhoneByCountryTest extends TestCase
{
    public function test_north_american_numbers_read_the_american_way(): void
    {
        $this->assertSame('+1 (203) 274-0294', Phone::display('+1203274-0294'));
        $this->assertSame('+1 (214) 790-5344', Phone::display('001214.790.5344'));
    }

    public function test_the_area_code_says_which_state_or_province(): void
    {
        $this->assertSame('Connecticut, United States', Phone::location('+12032740294'));
        $this->assertSame('Texas, United States', Phone::location('001 214 790 5344'));
        $this->assertSame('Ontario, Canada', Phone::location('+14165551234'));
        $this->assertSame('CA', Phone::region('+14165551234'));
        $this->assertSame('US', Phone::region('+12032740294'));
    }

    public function test_other_countries_name_the_country_and_uk_says_nothing(): void
    {
        $this->assertSame('Ireland', Phone::location('+353860889895'));
        $this->assertNull(Phone::location('07800 799157'));
    }

    public function test_uk_numbers_are_grouped_by_type(): void
    {
        $this->assertSame('07800 799157', Phone::display('+447800799157'));
        $this->assertSame('0114 399 8242', Phone::display('01143998242'));
        $this->assertSame('020 7946 0018', Phone::display('+442079460018'));
        $this->assertSame('0300 123 4567', Phone::display('03001234567'));
        $this->assertSame('01226 123456', Phone::display('01226123456'));
    }

    public function test_european_mobiles_use_their_own_layout(): void
    {
        $this->assertSame('+33 6 12 34 56 78', Phone::display('+33612345678'));
        $this->assertSame('+34 612 34 56 78', Phone::display('+34612345678'));
        $this->assertSame('+31 6 1234 5678', Phone::display('+31612345678'));
        $this->assertSame('+49 151 23456789', Phone::display('+4915123456789'));
    }
}
