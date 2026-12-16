<?php

namespace Tests\Unit;

use App\Support\Phone;
use PHPUnit\Framework\TestCase;

/**
 * Found by checking against Google's libphonenumber (16 Dec 2026): numbers written
 * "+353 (0)85…" were saved with the 0 for every country but the UK, and several
 * bare ten-digit US numbers were read as UK (or the reverse).
 */
class PhoneTrunkZeroAndUsBareTest extends TestCase
{
    private function e164(string $typed): ?string
    {
        return Phone::e164(Phone::normalise($typed));
    }

    public function test_a_written_trunk_zero_after_the_country_code_is_dropped(): void
    {
        $this->assertSame('+353850123456', $this->e164('+353 (0)85 012 3456'));
        $this->assertSame('+33612345678', $this->e164('+33 (0)6 12 34 56 78'));
        $this->assertSame('+4915123456789', $this->e164('0049 (0)151 23456789'));
        $this->assertSame('+447800799157', $this->e164('+44 (0)7800 799157'));
        // Italy keeps its 0: it's part of the number.
        $this->assertSame('+390612345678', $this->e164('+39 06 1234 5678'));
    }

    public function test_bare_ten_digit_us_numbers_that_cant_be_uk_are_read_as_us(): void
    {
        $this->assertSame('+14404946299', $this->e164('4404946299'));   // Cleveland, Ohio
        $this->assertSame('+12022345678', $this->e164('2022345678'));   // Washington D.C.
        $this->assertSame('+12125550123', $this->e164('2125550123'));   // New York
    }

    public function test_bare_ten_digits_that_could_be_uk_are_never_guessed(): void
    {
        // Directors, 16 Dec 2026: ten bare digits aren't a UK number. Google's data:
        // 42% of UK mobiles typed without the 0 are valid US numbers too.
        $this->assertNull($this->e164('7800799157'));
        $this->assertNull($this->e164('1143998242'));
        $this->assertNull($this->e164('5512345678'));   // UK 055 or New Jersey 551
        $this->assertNull($this->e164('7737123456'));   // UK mobile or Chicago 773
        $this->assertNotNull(Phone::problem('7737123456'));
    }

    public function test_a_country_code_number_is_never_re_read(): void
    {
        $this->assertSame('+4740612345', $this->e164('+47 406 12 345'));  // Norway, not +1 474
        $this->assertSame('+3546111234', $this->e164('+354 611 1234'));   // Iceland, not +44
    }

    public function test_uk_landlines_missing_a_digit_are_flagged(): void
    {
        $this->assertNotNull(Phone::problem('0114 399 824'));
        $this->assertNotNull(Phone::problem('020 7946 001'));
        $this->assertNull(Phone::problem('0114 399 8242'));
        $this->assertNull(Phone::problem('0800 123456'));
    }
}
