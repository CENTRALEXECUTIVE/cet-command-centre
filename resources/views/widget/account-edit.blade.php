<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Edit my booking · Central Executive Transfers</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    @include('widget.partials.account-styles')
    <style>
        .leg { border:1px solid var(--line); border-radius:13px; padding:14px 16px 4px; margin-bottom:14px; background:#fff; }
        .leg h3 { margin:0 0 12px; font-size:15px; font-weight:800; }
        .two { display:grid; grid-template-columns:repeat(3, 1fr); gap:10px; }
        .stop-row { display:flex; gap:8px; margin-bottom:8px; }
        .stop-row input { flex:1; }
        .stop-x { flex:0 0 auto; width:40px; border:1px solid var(--line); border-radius:12px; background:var(--cream); cursor:pointer; font-size:16px; }
        .add-stop { background:none; border:1px dashed var(--gold-deep); color:var(--gold-deep); border-radius:12px; padding:9px 14px; font-weight:700; cursor:pointer; font-family:inherit; font-size:13px; }
        .hint { font-size:12.5px; color:var(--muted); margin:-4px 0 12px; }
    </style>
</head>
<body>
@php $ref = $booking->external_reference ?: $booking->reference; @endphp
<div class="cet-widget" id="cet-widget">
    <div class="cet-hero">
        <div class="cet-top">
            <div class="cet-brand"><span class="cet-mark">C</span><span class="name">CENTRAL <span>EXECUTIVE</span> TRANSFERS</span></div>
            <a href="{{ route('widget.account') }}" class="cet-logout" style="text-decoration:none">← Back</a>
        </div>
        <h1>Edit booking {{ $ref }}</h1>
        <p>Change anything below and add a note. The office checks your changes and confirms them.</p>
    </div>

    <div class="cet-body">
        @if(session('account_error'))<div class="cet-alert cet-bad">{{ session('account_error') }}</div>@endif
        @if($errors->any())<div class="cet-alert cet-bad">{{ $errors->first() }}</div>@endif
        @if($pending)
            <div class="cet-alert" style="background:rgba(251,186,42,.14);border:1px solid rgba(233,164,19,.4);color:#6b4d00">
                You already sent changes on {{ \Illuminate\Support\Carbon::parse($pending['at'])->timezone(config('app.timezone'))->format('D j M H:i') }}. The office is checking them. Sending again adds to them.
            </div>
        @endif

        <form method="POST" action="{{ route('widget.account.edit.save', $booking) }}">
            @csrf
            @foreach(array_filter(['' => $ret ? 'Outbound journey' : 'Your journey', 'return_' => $ret ? 'Return journey' : null]) as $p => $title)
                <div class="leg">
                    <h3>{{ $title }}</h3>
                    <div class="cet-field"><label for="{{ $p }}pickup_at">Pickup date &amp; time</label>
                        <input type="datetime-local" id="{{ $p }}pickup_at" name="{{ $p }}pickup_at" value="{{ old($p.'pickup_at', $values[$p.'pickup_at']) }}" required></div>
                    <div class="cet-field"><label for="{{ $p }}pickup_address">Pickup address</label>
                        <input id="{{ $p }}pickup_address" name="{{ $p }}pickup_address" value="{{ old($p.'pickup_address', $values[$p.'pickup_address']) }}" required></div>
                    <div class="cet-field"><label>Stops on the way</label>
                        <div class="stops" data-name="{{ $p }}via_stops[]">
                            @foreach(old($p.'via_stops', $values[$p.'via_stops']) as $stop)
                                <div class="stop-row"><input name="{{ $p }}via_stops[]" value="{{ $stop }}" placeholder="Stop address"><button type="button" class="stop-x stop-mv" data-dir="up" aria-label="Move stop up">↑</button><button type="button" class="stop-x stop-mv" data-dir="down" aria-label="Move stop down">↓</button><button type="button" class="stop-x" aria-label="Remove stop">✕</button></div>
                            @endforeach
                        </div>
                        <button type="button" class="add-stop">+ Add a stop</button>
                    </div>
                    <p class="hint">Each extra stop is usually £10.</p>
                    <div class="cet-field"><label for="{{ $p }}destination_address">Drop-off address</label>
                        <input id="{{ $p }}destination_address" name="{{ $p }}destination_address" value="{{ old($p.'destination_address', $values[$p.'destination_address']) }}"></div>
                    <div class="two">
                        <div class="cet-field"><label for="{{ $p }}passengers">Passengers</label>
                            <input type="number" min="1" max="60" id="{{ $p }}passengers" name="{{ $p }}passengers" value="{{ old($p.'passengers', $values[$p.'passengers']) }}"></div>
                        <div class="cet-field"><label for="{{ $p }}suitcases">Suitcases</label>
                            <input type="number" min="0" max="30" id="{{ $p }}suitcases" name="{{ $p }}suitcases" value="{{ old($p.'suitcases', $values[$p.'suitcases']) }}"></div>
                        <div class="cet-field"><label for="{{ $p }}hand_luggage">Cabin bags</label>
                            <input type="number" min="0" max="30" id="{{ $p }}hand_luggage" name="{{ $p }}hand_luggage" value="{{ old($p.'hand_luggage', $values[$p.'hand_luggage']) }}"></div>
                    </div>
                    <div class="cet-field"><label for="{{ $p }}flight_number">Flight number (if flying)</label>
                        <input id="{{ $p }}flight_number" name="{{ $p }}flight_number" value="{{ old($p.'flight_number', $values[$p.'flight_number']) }}" placeholder="e.g. EZY1234"></div>
                </div>
            @endforeach

            <div class="cet-field"><label for="vehicle_type_id">Vehicle</label>
                <select id="vehicle_type_id" name="vehicle_type_id">
                    @foreach($vehicles as $v)
                        <option value="{{ $v->id }}" @selected((int) old('vehicle_type_id', $values['vehicle_type_id']) === $v->id)>{{ $v->name }}</option>
                    @endforeach
                </select></div>

            <div class="cet-field"><label for="note">Note for the office (optional)</label>
                <textarea id="note" name="note" rows="3" placeholder="e.g. my colleague is joining us; please drop them at the Radisson first">{{ old('note') }}</textarea></div>

            <button class="cet-btn" type="submit">Send my changes to the office</button>
            <p class="cet-foot">Nothing changes until the office confirms. If the price changes, we’ll tell you before anything is charged.</p>
        </form>
    </div>
</div>
<script>
    if (window.self === window.top) { document.documentElement.classList.add('standalone'); }
    document.querySelectorAll('.leg').forEach(function (leg) {
        var wrap = leg.querySelector('.stops'), add = leg.querySelector('.add-stop');
        function row(val) {
            var r = document.createElement('div'); r.className = 'stop-row';
            var i = document.createElement('input'); i.name = wrap.dataset.name; i.placeholder = 'Stop address'; i.value = val || '';
            var x = document.createElement('button'); x.type = 'button'; x.className = 'stop-x'; x.textContent = '✕'; x.setAttribute('aria-label', 'Remove stop');
            r.appendChild(i);
            [['↑', 'up', 'Move stop up'], ['↓', 'down', 'Move stop down']].forEach(function (d) {
                var b = document.createElement('button'); b.type = 'button'; b.className = 'stop-x stop-mv'; b.dataset.dir = d[1];
                b.textContent = d[0]; b.setAttribute('aria-label', d[2]); r.appendChild(b);
            });
            r.appendChild(x); wrap.appendChild(r); return i;
        }
        add.addEventListener('click', function () { row('').focus(); });
        wrap.addEventListener('click', function (e) {
            var t = e.target, r = t.parentNode;
            if (t.classList.contains('stop-mv')) {
                var sib = t.dataset.dir === 'up' ? r.previousElementSibling : r.nextElementSibling;
                if (sib) { if (t.dataset.dir === 'up') wrap.insertBefore(r, sib); else wrap.insertBefore(sib, r); }
            } else if (t.classList.contains('stop-x')) { r.remove(); }
        });
    });
    try { parent.postMessage({ cetWidgetHeight: document.getElementById('cet-widget').offsetHeight + 24 }, '*'); } catch (e) {}
</script>
</body>
</html>
