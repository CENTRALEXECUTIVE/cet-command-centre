@extends('layouts.app')
@section('title', 'Test Sophie')

@section('content')
    <h1 class="page-title">🧪 Test Sophie</h1>
    <p class="page-sub">Type what a caller would say. Sophie answers exactly as she would on the phone: same rules, same prices, same booking search. <strong>Nothing real happens</strong>: no calls are placed, nothing is sent, no alerts, and it never shows as a real call. <a href="{{ route('phone-calls.index') }}">← AI phone calls</a></p>

    <div class="card" style="margin-bottom:14px">
        <form method="POST" action="{{ route('phone-calls.test.reset') }}" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end">
            @csrf
            <div class="field" style="margin:0">
                <label for="scenario" style="font-size:12px">How the call comes in</label>
                <select id="scenario" name="scenario">
                    <option value="normal" @selected($scenario==='normal')>Someone rings the office number</option>
                    <option value="masked-customer" @selected($scenario==='masked-customer')>Unknown phone rings the driver cover number (passenger)</option>
                    <option value="masked-driver" @selected($scenario==='masked-driver')>Unknown phone rings the customer cover number (driver side)</option>
                </select>
            </div>
            <div class="field" style="margin:0">
                <label for="caller" style="font-size:12px">Caller's number (optional)</label>
                <input id="caller" name="caller" value="{{ session('sophie_test_caller') }}" placeholder="e.g. a customer's number" style="width:180px">
            </div>
            <button class="btn btn-light">↺ Start a new test call</button>
        </form>
    </div>

    <div class="card" id="chat" style="display:flex;flex-direction:column;gap:8px">
        @foreach($call->transcript ?? [] as $line)
            @continue($line['role'] === 'system' && str_starts_with($line['text'], '[via:'))
            @if($line['role'] === 'agent')
                <div style="align-self:flex-start;max-width:85%;background:#fff8e6;border:1px solid #f3dc9a;border-radius:12px;padding:8px 12px"><strong>Sophie:</strong> {{ $line['text'] }}</div>
            @elseif($line['role'] === 'caller')
                <div style="align-self:flex-end;max-width:85%;background:#eef1f6;border-radius:12px;padding:8px 12px"><strong>Caller:</strong> {{ $line['text'] }}</div>
            @else
                <div class="muted" style="font-size:12px;text-align:center">{{ $line['text'] }}</div>
            @endif
        @endforeach
    </div>

    <form method="POST" action="{{ route('phone-calls.test.say') }}" style="display:flex;gap:8px;margin-top:12px">
        @csrf
        <input name="message" required autofocus autocomplete="off" placeholder="Type what the caller says…" style="flex:1">
        <button class="btn btn-primary">Say</button>
    </form>
    <p class="hint" style="margin-top:8px">Try: "How much is Sheffield to Manchester Airport next Friday at 6am?", "I can't find my driver", "I want to book a return to Heathrow", "I want to make a complaint".</p>
    <script>document.getElementById('chat').lastElementChild?.scrollIntoView({block:'end'});</script>
@endsection
