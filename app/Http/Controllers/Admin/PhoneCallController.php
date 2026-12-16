<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PhoneCall;
use App\Models\VehicleType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Calls answered by the AI phone agent. Booking requests are confirmed via Paste a booking. */
class PhoneCallController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->isAdmin(), 403);
        // Test conversations (Test Sophie) never appear as real calls.
        $calls = PhoneCall::where('call_sid', 'not like', 'test-%')->latest()->paginate(30);

        return view('admin.phone-calls.index', [
            'calls' => $calls,
            'open' => PhoneCall::where('call_sid', 'not like', 'test-%')->where('needs_action', true)->whereNull('reviewed_at')->count(),
        ]);
    }

    public function show(Request $request, PhoneCall $call): View
    {
        abort_unless($request->user()->isAdmin(), 403);

        return view('admin.phone-calls.show', ['call' => $call, 'fields' => $this->intakeFields($call)]);
    }

    /** Everything to paste into the ElevenLabs agent (super-admins: shows the webhook secret). */
    public function setup(Request $request, \App\Services\Voice\PhoneAgent $agent): View
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $secret = (string) config('cet.webhook_secret');
        $schemas = collect($agent->tools())->keyBy('name');
        $tool = fn (string $name, string $route, string $desc) => [
            'name' => $name, 'description' => $desc,
            'url' => route($route, ['secret' => $secret]),
            'params' => collect($schemas[$name]['input_schema']['properties'] ?? [])
                ->map(fn ($p, $k) => ['name' => $k, 'type' => $p['type'] ?? 'string', 'description' => $p['description'] ?? '',
                    'enum' => $p['enum'] ?? null, 'required' => in_array($k, $schemas[$name]['input_schema']['required'] ?? [], true)])
                ->values()->all(),
        ];
        $tools = [
            ['name' => 'current_time', 'description' => "Today's date and the UK time. Call it at the start of the call and before working out any date.",
                'url' => route('webhooks.voice-tools.time', ['secret' => $secret]), 'params' => []],
            $tool('get_quote', 'webhooks.voice-tools.quote', 'Exact price from the company price engine (same as the website). Use before saying ANY price.'),
            $tool('save_booking_request', 'webhooks.voice-tools.booking', 'Save the booking request for the office to confirm. Only after reading it back and the caller said yes.'),
            $tool('take_message', 'webhooks.voice-tools.message', 'Take a message for the team to call back.'),
            $tool('my_booking', 'webhooks.voice-tools.my-booking', 'Look up the caller\'s own upcoming booking to answer questions about it. Matches on the caller ID, or reference plus surname, or surname plus journey date.'),
            $tool('request_change', 'webhooks.voice-tools.change-request', 'Pass a change or cancellation request for a booking found with my_booking to the office. Nothing is changed by you.'),
        ];

        return view('admin.phone-calls.setup', [
            'prompt' => $agent->system(null, 'elevenlabs'),
            'firstMessage' => 'Central Executive Transfers, you\'re through to '.config('cet.ai_voice.agent_name', 'Sophie').', the virtual assistant. How can I help?',
            'tools' => $tools,
            'transfer' => $agent->transferNumbers(),
            'postCall' => route('webhooks.elevenlabs', ['secret' => $secret]),
            'hasSecret' => $secret !== '',
            'twilioIncoming' => route('webhooks.ai-voice', ['secret' => $secret]),
            'twilioStatus' => route('webhooks.ai-voice.status', ['secret' => $secret]),
        ]);
    }

    /**
     * Test Sophie (directors, 29 Nov 2026): type what a caller would say and see exactly
     * what she would say and do on the phone. Same brain, rules and tools; nothing real
     * happens (no calls placed, nothing sent, no alerts, never listed as a real call).
     */
    public function test(Request $request, \App\Services\Voice\PhoneAgent $agent): View
    {
        abort_unless($request->user()->isAdmin(), 403);
        $call = $this->testCall($request);

        return view('admin.phone-calls.test', ['call' => $call, 'scenario' => session('sophie_test_scenario', 'normal')]);
    }

    public function testSay(Request $request, \App\Services\Voice\PhoneAgent $agent): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate(['message' => ['required', 'string', 'max:500']]);
        $call = $this->testCall($request);
        $call->say('caller', $data['message']);
        $agent->timeout = 30; // no phone-line limit here: let a slow answer through
        $reply = $agent->reply($call);
        $call->say('agent', $reply['say']);
        // She fell back because the AI didn't answer: show the office WHY.
        if (str_contains($reply['say'], 'trouble on the line') && ($why = \App\Services\Ai\AnthropicService::lastFailure())
            && \Illuminate\Support\Carbon::parse($why['at'])->gt(now()->subMinute())) {
            $call->say('system', '[TEST: the AI did not answer. Reason: '.$why['why'].']');
        }
        $note = match ($reply['action']) {
            'transfer' => '[TEST: here she would put the caller through to a director. No real call placed.]',
            'dial_driver' => '[TEST: here she would ring the driver and connect the caller. No real call placed.]',
            'hangup' => '[TEST: she would end the call here.]',
            default => null,
        };
        if ($note) {
            $call->say('system', $note);
        }
        $call->needs_action = false; // never an alert or a "needs you" call
        $call->save();

        return redirect()->route('phone-calls.test');
    }

    public function testReset(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate([
            'scenario' => ['nullable', 'in:normal,masked-customer,masked-driver'],
            'caller' => ['nullable', 'string', 'max:32'],
        ]);
        if ($id = session('sophie_test_call')) {
            PhoneCall::where('id', $id)->where('call_sid', 'like', 'test-%')->delete();
        }
        session()->forget('sophie_test_call');
        session(['sophie_test_scenario' => $data['scenario'] ?? 'normal', 'sophie_test_caller' => $data['caller'] ?? null]);

        return redirect()->route('phone-calls.test');
    }

    private function testCall(Request $request): PhoneCall
    {
        $call = ($id = session('sophie_test_call')) ? PhoneCall::where('id', $id)->where('call_sid', 'like', 'test-%')->first() : null;
        if ($call) {
            return $call;
        }
        $scenario = session('sophie_test_scenario', 'normal');
        $agentName = config('cet.ai_voice.agent_name', 'Sophie');
        $hello = match ($scenario) {
            'masked-customer' => "Central Executive Transfers, this is {$agentName}, the virtual assistant. I can help you reach your driver. What name is the booking under?",
            'masked-driver' => "Central Executive Transfers, this is {$agentName}, the virtual assistant. Which booking are you calling about?",
            default => app(\App\Services\Voice\PhoneAgent::class)->greeting(),
        };
        $call = PhoneCall::create(['call_sid' => 'test-'.uniqid(), 'from_number' => session('sophie_test_caller') ?: '+447000000000', 'status' => 'test']);
        if ($scenario !== 'normal') {
            $call->say('system', '[via:'.$scenario.']');
        }
        $call->say('agent', $hello);
        $call->save();
        session(['sophie_test_call' => $call->id]);

        return $call;
    }

    public function reviewed(Request $request, PhoneCall $call): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $call->update(['reviewed_at' => now(), 'needs_action' => false]);

        return redirect()->route('phone-calls.index')->with('status', 'Marked as dealt with.');
    }

    /** The booking request in the shape Paste a booking's preview expects. */
    public function intakeFields(PhoneCall $call): ?array
    {
        $f = $call->booking_fields;
        if (! $f) {
            return null;
        }
        $vehicle = VehicleType::where('slug', $f['vehicle'] ?? '')->value('name') ?? 'Executive';
        $notes = array_filter([
            $f['notes'] ?? null,
            ! empty($f['return_pickup_at']) ? 'Return pickup: '.$f['return_pickup_at'] : null,
            'Taken by the AI phone agent from '.($call->from_number ?: 'unknown number').'.',
        ]);

        return [
            'lead_name' => $f['lead_name'] ?? '', 'contact_no' => $f['contact_no'] ?? '', 'email' => $f['email'] ?? '',
            'pickup_at' => $f['pickup_at'] ?? '', 'pickup_address' => $f['pickup_address'] ?? '',
            'destination_address' => $f['destination_address'] ?? '', 'flight_number' => $f['flight_number'] ?? '',
            'passengers' => (int) ($f['passengers'] ?? 1), 'suitcases' => (int) ($f['suitcases'] ?? 0),
            'hand_luggage' => (int) ($f['hand_luggage'] ?? 0), 'vehicle' => $vehicle,
            'payment' => $f['payment'] ?? 'card', 'price' => $f['price'] ?? '', 'booked_by' => $f['booked_by'] ?? '',
            'notes' => implode(' ', $notes),
        ];
    }
}
