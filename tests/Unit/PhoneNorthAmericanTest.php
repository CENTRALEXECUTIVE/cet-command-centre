<?php

namespace Tests\Unit;

use App\Support\Phone;
use PHPUnit\Framework\TestCase;

/** 7 Dec 2026: a Cleveland number typed "216-200-9800" was saved as +442162009800. */
class PhoneNorthAmericanTest extends TestCase
{
    public function test_american_style_numbers_become_plus_one(): void
    {
        foreach (['216-200-9800', '(216) 200-9800', '216.200.9800', '1-216-200-9800', '216 200 9800'] as $typed) {
            $this->assertSame('+12162009800', Phone::normalise($typed, 'GB'), $typed);
        }
    }

    public function test_uk_numbers_are_unchanged(): void
    {
        $this->assertSame('+441143998242', Phone::normalise('0114 399 8242', 'GB'));
        $this->assertSame('+447464905385', Phone::normalise('07464 905385', 'GB'));
        $this->assertSame('+447464905385', Phone::normalise('7464 905385', 'GB'));
        $this->assertSame('+442079460958', Phone::normalise('020 7946 0958', 'GB'));
        $this->assertSame('+447405172435', Phone::normalise('+44 7405 172435', 'GB'));
    }
}
