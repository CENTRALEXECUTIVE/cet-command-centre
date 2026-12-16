<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Services\Messaging\WhatsAppService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The office's "Resend" delivers through Twilio WhatsApp: the number it goes to
 * must be read like everywhere else (Phone), not as "+ whatever the digits are"
 * — a bare UK mobile 7700900123 went to +7700900123 (Russia), a UK landline
 * without its 0 to +1143…, "+44 (0)7…" to +4407… (QA 16 Dec 2026).
 */
class WhatsAppDeliverNumberTest extends TestCase
{
    use RefreshDatabase;

    public function test_resend_goes_to_the_same_number_the_rest_of_the_system_reads(): void
    {
        config(['services.twilio.sid' => 'AC_test', 'services.twilio.token' => 'secret', 'services.twilio.whatsapp_from' => '+441140000009']);
        Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM1'], 201)]);

        foreach ([
            '7700900123' => '+447700900123',
            '+44 (0)7700 900123' => '+447700900123',
            '07700 900123' => '+447700900123',
            '+1 203 274 0294' => '+12032740294',
            '+47 912 34 567' => '+4791234567',
        ] as $stored => $expected) {
            $m = Message::create(['channel' => 'whatsapp', 'direction' => 'outbound', 'type' => 'custom',
                'to_address' => $stored, 'body' => 'Hello', 'status' => 'queued']);
            app(WhatsAppService::class)->deliver($m);

            Http::assertSent(fn ($r) => ($r['To'] ?? null) === 'whatsapp:'.$expected);
        }
    }

    public function test_a_ten_digit_number_that_could_be_anything_is_not_sent(): void
    {
        config(['services.twilio.sid' => 'AC_test', 'services.twilio.token' => 'secret', 'services.twilio.whatsapp_from' => '+441140000009']);
        Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM1'], 201)]);
        $m = Message::create(['channel' => 'whatsapp', 'direction' => 'outbound', 'type' => 'custom',
            'to_address' => '1143998242', 'body' => 'Hello', 'status' => 'queued']);
        app(WhatsAppService::class)->deliver($m);

        Http::assertNothingSent();
        $this->assertSame('failed', $m->fresh()->status);
    }
}
