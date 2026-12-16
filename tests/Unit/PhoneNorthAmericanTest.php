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
        $this->assertSame('7464 905385', Phone::normalise('7464 905385', 'GB')); // ten bare digits: kept as typed, never guessed
        $this->assertSame('+442079460958', Phone::normalise('020 7946 0958', 'GB'));
        $this->assertSame('+447405172435', Phone::normalise('+44 7405 172435', 'GB'));
    }

    public function test_pasted_numbers_are_read_like_eto_did(): void
    {
        $this->assertSame('+33664200656', Phone::normalise('Tel: +33 6 64 20 06 56', 'GB'));
        $this->assertSame('+33664200656', Phone::normalise('33664200656', 'GB'));
        $this->assertSame('+12162009800', Phone::normalise('12162009800', 'GB'));
        $this->assertSame('+447464905385', Phone::normalise('Mob: 07464 905385 (work)', 'GB'));
        $this->assertSame('+353860889895', Phone::normalise('00353 86 088 9895', 'GB'));
    }

    public function test_foreign_pastes_are_not_flagged_as_bad_uk_numbers(): void
    {
        $this->assertNull(Phone::problem('216-200-9800'));
        $this->assertNull(Phone::problem('33664200656'));
        $this->assertNull(Phone::problem('Tel: +33 6 64 20 06 56'));
        $this->assertNotNull(Phone::problem('0789456123')); // a digit short: still caught
        $this->assertNotNull(Phone::problem('2162009')); // too short
    }
}
