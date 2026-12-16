<?php

namespace Tests\Feature;

use App\Services\Telephony\TwilioMessageLog;
use App\Services\Telephony\TwilioProxyService;
use Tests\TestCase;

/**
 * The Twilio masked-line code reads a number exactly as the rest of the system
 * does, so the driver is connected to the same person the booking page shows
 * (QA 16 Dec 2026). Nothing here calls Twilio.
 */
class TwilioReadsNumbersLikePhoneTest extends TestCase
{
    private function invokePrivate(object $o, string $method, string $arg): string
    {
        $m = new \ReflectionMethod($o, $method);
        $m->setAccessible(true);

        return $m->invoke($o, $arg);
    }

    public function test_proxy_identifiers_are_e164_for_any_way_the_number_was_stored(): void
    {
        $proxy = app(TwilioProxyService::class);
        $this->assertSame('+447700900123', $this->invokePrivate($proxy, 'normalise', '+44 (0)7700 900123'));
        $this->assertSame('+447700900123', $this->invokePrivate($proxy, 'normalise', '7700900123'));
        $this->assertSame('+441143998242', $this->invokePrivate($proxy, 'normalise', '01143998242'));
        $this->assertSame('+12032740294', $this->invokePrivate($proxy, 'normalise', '+1 (203) 274-0294'));
        $this->assertSame('+4791234567', $this->invokePrivate($proxy, 'normalise', '+47 912 34 567'));
    }

    public function test_message_log_matches_the_same_way(): void
    {
        $log = app(TwilioMessageLog::class);
        $this->assertSame('+447700900123', $this->invokePrivate($log, 'norm', '07700 900123'));
        $this->assertSame('+12125550123', $this->invokePrivate($log, 'norm', '2125550123'));
    }
}
