<?php

namespace Tests\Feature;

use App\Support\Phone;
use Tests\TestCase;

/**
 * Imported / calendar contact fields sometimes hold two numbers or an extension.
 * Laying those out ran every digit together ("0770090012307700900124") — a
 * number nobody can read or ring back. They're shown as typed instead, and the
 * edit form's re-save still picks the first number (QA 16 Dec 2026).
 */
class PhoneDisplayKeepsOddValuesTest extends TestCase
{
    public function test_two_numbers_or_an_extension_are_shown_as_typed(): void
    {
        foreach ([
            '07700 900123 / 07700 900124',
            '07700900123, 01143998242',
            '+44 7700 900123 or +44 7700 900124',
            '07700 900123 x123',
            '+44 7700 900123 ext 12',
            '+1 203 274 0294 x55',
        ] as $odd) {
            $this->assertSame($odd, Phone::display($odd), $odd);
        }
        // Re-saving what the form showed keeps the first number.
        $this->assertSame('+447700900123', Phone::normalise(Phone::display('07700 900123 / 07700 900124')));
    }

    public function test_ordinary_numbers_are_still_laid_out(): void
    {
        $this->assertSame('07700 900123', Phone::display('Mob: 07700 900123'));
        $this->assertSame('07700 900123', Phone::display('+44 (0)7700 900123'));
        $this->assertSame('07700 900123', Phone::display('07700-900-123'));
        $this->assertSame('+1 (203) 274-0294', Phone::display('+1 203-274-0294'));
        $this->assertSame('0114 399 8242', Phone::display('0044 114 399 8242'));
        $this->assertSame('ring office', Phone::display('ring office'));
        $this->assertNull(Phone::display('  '));
    }
}
