<?php

namespace App\Services\Telephony;

use App\Support\Phone;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * "Call from office line" (directors, 29 Nov 2026). Rings the admin's own mobile
 * first; when they answer, Twilio dials the customer showing the OFFICE landline as
 * the caller ID, never the admin's mobile. The office places the call by hand (it
 * is not an automatic message, so the "nothing auto-sends" rule is untouched).
 *
 * The landline must be a Twilio number or a Twilio Verified Caller ID; until it is,
 * Twilio refuses and the office is told exactly what to do.
 */
class OfficeDialler
{
    public function configured(): bool
    {
        return filled(config('services.twilio.sid')) && filled(config('services.twilio.token'));
    }

    /** The number customers see: Settings value, else config (the 0114 landline). */
    public function callerId(): ?string
    {
        $v = (string) (\App\Models\Setting::get('office_caller_id') ?: config('cet.office_caller_id'));

        return Phone::e164($v) ?: null;
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function call(?string $adminMobile, ?string $customerNumber): array
    {
        $admin = Phone::e164((string) $adminMobile);
        $customer = Phone::e164((string) $customerNumber);
        $from = $this->callerId();

        if (! $this->configured()) {
            return ['ok' => false, 'message' => 'Twilio isn\'t set up, so the office line can\'t place calls. Ring from your phone for now.'];
        }
        if (! $admin) {
            return ['ok' => false, 'message' => 'Add your own mobile number to your user account (Users → you) so the call can ring you first.'];
        }
        if (! $customer) {
            return ['ok' => false, 'message' => 'This booking has no customer number to ring.'];
        }
        if (! $from) {
            return ['ok' => false, 'message' => 'No office caller ID is set (the 0114 landline).'];
        }

        $say = 'Connecting you to the customer now.';
        $twiml = '<?xml version="1.0" encoding="UTF-8"?><Response><Say voice="Google.en-GB-Neural2-C" language="en-GB">'.$say.'</Say>'
            .'<Dial callerId="'.htmlspecialchars($from, ENT_XML1).'" timeout="40" answerOnBridge="true">'
            .'<Number>'.htmlspecialchars($customer, ENT_XML1).'</Number></Dial></Response>';

        try {
            $sid = (string) config('services.twilio.sid');
            $res = Http::withBasicAuth($sid, (string) config('services.twilio.token'))->asForm()->timeout(15)
                ->post('https://api.twilio.com/2010-04-01/Accounts/'.$sid.'/Calls.json', [
                    'To' => $admin,
                    'From' => $from,
                    'Twiml' => $twiml,
                    // Your mobile must answer within 25s; otherwise nothing is dialled to the customer.
                    'Timeout' => 25,
                ]);
        } catch (\Throwable $e) {
            Log::warning('[office-call] error: '.$e->getMessage());

            return ['ok' => false, 'message' => 'Couldn\'t reach Twilio just now. Ring from your phone instead.'];
        }

        if ($res->successful()) {
            return ['ok' => true, 'message' => 'Your phone is ringing now. Answer it and you\'ll be connected to the customer. They\'ll see '.Phone::display($from).'.'];
        }

        $code = (int) $res->json('code');
        Log::warning('[office-call] refused', ['status' => $res->status(), 'code' => $code]);
        if (in_array($code, [21210, 21212, 21606], true)) {
            return ['ok' => false, 'message' => 'Twilio won\'t show '.Phone::display($from).' until it\'s verified. In Twilio go to Phone Numbers → Verified Caller IDs → add it (Twilio rings the landline with a code). Ring from your phone for now.'];
        }
        if ($code === 20003 || $code === 20005) {
            return ['ok' => false, 'message' => 'Twilio refused the call: the account may be out of credit or suspended. Check the Twilio balance.'];
        }

        return ['ok' => false, 'message' => 'Twilio refused the call (code '.$code.'). Ring from your phone for now.'];
    }
}
