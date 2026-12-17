{{-- Shared driver job body — used by the logged-in driver page (driver.job,
     app layout) AND the public shareable link (driver.link, standalone layout).
     Route targets and the admin flag are passed in so both contexts work. --}}
@php
    $linkMode = $linkMode ?? false;
    $unbranded = $unbranded ?? false; // hide CET branding for outsourced drivers
    $viewerIsAdmin = $linkMode ? false : (auth()->user()?->isAdmin() ?? false);
    $statusUrl = $statusUrl ?? route('driver.job.status', $booking);
    $locationStoreUrl = $locationStoreUrl ?? route('driver.locations.store');
    $stopUrl = $stopUrl ?? route('driver.job.reach-stop', $booking);
    $ackCashUrl = $ackCashUrl ?? route('driver.job.ack-cash', $booking);
    $recordCashUrl = $recordCashUrl ?? route('driver.job.record-cash', $booking);
    $ackChildSeatsUrl = $ackChildSeatsUrl ?? route('driver.job.child-seats', $booking);
    $ackNotesUrl = $ackNotesUrl ?? route('driver.job.notes-ack', $booking);
    $onItUrl = $onItUrl ?? route('driver.job.on-it', $booking);
    $locStateUrl = $locStateUrl ?? route('driver.job.loc-state', $booking);

    // The person viewing IS the assigned driver: always true on the shareable
    // link (the token is theirs); on the logged-in page it's the driver whose id
    // matches — so a director looking at their OWN job sees the driver actions,
    // while the office viewing someone else's job does not.
    $isAssignedDriver = $linkMode ? true : (auth()->id() === $booking->driver_id);

    // "I'm on it" checkpoint: live from ~30 min before pickup until the driver
    // confirms or sets off. No decline option — it's a confirmation only.
    $readyPromptAt = $booking->gettingReadyPromptAt();
    $checkpointOn = $booking->checkpointActive(); // pilot scope — Abdi only for now
    $showGetReady = $checkpointOn
        && $isAssignedDriver
        && in_array($booking->status, [\App\Enums\BookingStatus::Allocated, \App\Enums\BookingStatus::Accepted], true)
        && ! $booking->gettingReadyConfirmed()
        && $readyPromptAt && now()->gte($readyPromptAt);
    $readyConfirmedAt = $booking->gettingReadyConfirmedAt();

    // Multi-stop journeys (a "via" between pickup and drop-off).
    $viaStops = $booking->viaStops();
    $stopsReached = $booking->stopsReached();
    $onBoard = $booking->status === \App\Enums\BookingStatus::Collected;
    $nextStop = $onBoard ? $booking->nextViaStop() : null;
    // Drop-off navigation only appears once the passenger is on board and every
    // stop has been reached — keeps the page clean until it's actually needed.
    $showDropoff = $onBoard && $booking->allViaStopsReached();
@endphp

@unless($linkMode)
    <a href="{{ route('driver.jobs') }}" class="da-back">← All jobs</a>
@endunless

{{-- Modern job hero --}}
<div class="da-hero">
    <div class="da-hero-time">{{ $booking->pickup_at->format('D d M') }} · <span>{{ $booking->pickup_at->format('H:i') }}</span></div>
    <div class="da-hero-name">{{ $booking->displayName() }}@if($booking->hasChildSeat()) <span title="Child seat required">🚼</span>@endif
        <button type="button" class="da-signboard-btn" id="open-signboard"
                aria-label="Open name board" title="Open a welcome name board">🪧 Name board</button>
    </div>
    <div class="da-hero-route">
        <span class="da-addr">📍 {{ $booking->driverAddress('pickup') }}</span>
        @foreach($viaStops as $i => $stop)
            @php $stopName = $booking->stopContactName($i); @endphp
            <span class="da-addr" style="{{ $i < $stopsReached ? 'opacity:.55' : '' }}">🔀 Stop {{ $i + 1 }}: {{ $stop }}@if($stopName) · 🧍 {{ $stopName }}@endif{{ $i < $stopsReached ? ' ✓ done' : '' }}</span>
        @endforeach
        <span class="da-addr">🏁 {{ $booking->driverAddress('dropoff') }}</span>
    </div>
    <div class="da-hero-chips">
        <span class="badge badge-{{ $booking->status->value }}">{{ $booking->status->label() }}</span>
        @if($booking->airport)<span class="da-chip">✈ {{ $booking->airport->code }}</span>@endif
        @php $jobPax = $booking->hasExtraDrivers() ? $booking->leadCarPassengers() : $booking->passengerCount(); @endphp
        <span class="da-chip">👤 {{ $jobPax }} {{ \Illuminate\Support\Str::plural('passenger', (int) $jobPax) }}@if($booking->hasExtraDrivers())<span style="opacity:.7"> in your car</span>@endif</span>
        <span class="da-chip">🧳 {{ $booking->leadCarLuggageLine() }}</span>
        @if($booking->displayChildSeats())<span class="da-chip">🚼 {{ $booking->displayChildSeats() }}</span>@endif
        @if($booking->waitingTimeLabel())<span class="da-chip" style="background:rgba(251,186,42,.22);font-weight:700">⏳ Wait {{ $booking->waitingTimeLabel() }}</span>@endif
    </div>
</div>


@if($errors->any())
    <div class="alert alert-error">{{ $errors->first() }}</div>
@endif
@if(session('stopError'))
    <div class="alert alert-error">📍 {{ session('stopError') }}</div>
@endif
@if(session('arriveError'))
    <div class="alert alert-error">📍 {{ session('arriveError') }}</div>
@endif

{{-- "Getting ready" checkpoint — at the job's LEAD TIME (the driver's alarm
     time) the assigned driver confirms they're on it. There is deliberately NO
     "can't make it" button: this is a confirmation, not a decline, and this
     driver stays the driver. Setting off (On My Way) confirms it automatically. --}}
@php
    $readyGrace = (int) config('cet.getting_ready.escalate_grace_minutes', 5);
    $isReadyStatus = in_array($booking->status, [\App\Enums\BookingStatus::Allocated, \App\Enums\BookingStatus::Accepted], true);
@endphp
@if($showGetReady)
    <div class="card" style="border-left:4px solid #FBBA2A;background:rgba(251,186,42,.16);margin-bottom:16px">
        <div style="font-weight:800;font-size:17px">⏰ {{ $booking->pickup_at->format('H:i') }} pickup — are you on it?</div>
        <p style="margin:6px 0 12px;font-size:15px">Tap to let the office know you’re getting ready for this job. Please confirm within <strong>{{ $readyGrace }} minutes</strong> — if you don’t (and haven’t set off), the office is alerted.</p>
        <form method="POST" action="{{ $onItUrl }}">
            @csrf
            <button type="submit" class="btn btn-primary" style="width:100%;padding:13px;font-size:17px;font-weight:800">🟢 Getting ready</button>
        </form>
    </div>
@elseif($checkpointOn && $isAssignedDriver && $readyConfirmedAt && $isReadyStatus)
    <div class="card" style="border-left:4px solid #1f7a44;background:rgba(31,122,68,.08);margin-bottom:16px">
        <div style="font-weight:700;font-size:14px">🟢 You’re on it — confirmed {{ $readyConfirmedAt->format('H:i') }}</div>
        <div class="muted" style="font-size:13px;margin-top:2px">The office knows this {{ $booking->pickup_at->format('H:i') }} job is yours. Tap <strong>On My Way</strong> when you set off.</div>
    </div>
@elseif($checkpointOn && $isAssignedDriver && $isReadyStatus && ! $booking->gettingReadyConfirmed() && $readyPromptAt && now()->lt($readyPromptAt))
    {{-- Before the lead time — tell the driver when the check-in will open, so
         they're not wondering where the button is. Nothing needed before then. --}}
    <div class="card" style="border-left:4px solid rgba(251,186,42,.5);background:rgba(251,186,42,.06);margin-bottom:16px">
        <div style="font-weight:700;font-size:14px">🟢 Getting-ready check-in opens at {{ now()->isSameDay($readyPromptAt) ? $readyPromptAt->format('H:i') : $readyPromptAt->format('D H:i') }}</div>
        <div class="muted" style="font-size:13px;margin-top:2px">You’ll be asked to confirm you’re on this {{ $booking->pickup_at->format('H:i') }} job then — nothing needed before that.</div>
    </div>
@endif

{{-- Location permission gate. A browser only shows the "Allow location" prompt
     over HTTPS and — on iPhone especially — in response to a TAP, not on page
     load. So we ask explicitly: this shows until permission is granted and the
     button triggers the native prompt on tap. Location is required for tracking,
     navigation and waiting time. Hidden for admins (they aren't the driver). --}}
{{-- Show the location prompt to whoever is DRIVING this job — including a
     director on their own job (they're an admin, but still the driver). Only the
     office viewing someone else's job is spared it. --}}
@if($isAssignedDriver)
    <div id="loc-gate" class="card" style="display:none;border-left:4px solid #FBBA2A;background:rgba(251,186,42,.12)">
        <div style="font-weight:800;font-size:15px">📍 Turn on location for this job</div>
        <p class="hint" id="loc-gate-msg" style="margin:6px 0 10px">{{ $unbranded ? 'We need' : 'Central Executive needs' }} your location for tracking, navigation and your waiting time. Tap below and choose <strong>Allow</strong>.</p>
        <button type="button" id="loc-gate-btn" class="btn btn-primary" style="padding:9px 18px;font-size:15px">Allow location</button>
    </div>
    <script>
    // Tell the office what this phone says about location (allowed / not answered /
    // declined / phone location off / unsupported), once per change — so they know
    // whether the driver declined it or simply had location off (17 Dec 2026).
    window.CETreportLoc = function (state) {
        try {
            var key = 'cet-loc-' + @json((string) $booking->id);
            if (sessionStorage.getItem(key) === state) { return; }
            sessionStorage.setItem(key, state);
        } catch (e) {}
        var token = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
        fetch(@json($locStateUrl), {
            method: 'POST', keepalive: true, credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify({ state: state })
        }).catch(function () {});
    };
    (function () {
        var gate = document.getElementById('loc-gate');
        if (!gate) { return; }
        var btn = document.getElementById('loc-gate-btn');
        var msg = document.getElementById('loc-gate-msg');
        var report = window.CETreportLoc;
        if (!('geolocation' in navigator)) {
            gate.style.display = 'block';
            msg.textContent = 'This browser can’t share location. Open the link in Safari or Chrome.';
            if (btn) { btn.style.display = 'none'; }
            report('unsupported');
            return;
        }
        function show() { gate.style.display = 'block'; }
        function phoneOff() {
            show();
            msg.innerHTML = 'Your phone’s <strong>location is switched off</strong>. Turn on Location (GPS) for the phone, then tap below.';
            if (btn) { btn.textContent = 'Try again'; }
            report('off');
        }
        function granted() {
            gate.style.display = 'none';
            report('granted');
            // If live tracking is active on this page, make sure it's running.
            if (window.CETstart) { window.CETstart(); }
        }
        var isIOS = /iP(hone|ad|od)/.test(navigator.userAgent || '')
            || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        function blocked() {
            show();
            report('denied');
            msg.innerHTML = isIOS
                ? 'Location is off for Safari. On your iPhone: open <strong>Settings</strong>, search <strong>Location</strong> and tap <strong>Location Services</strong>. Scroll down to <strong>Safari Websites</strong> and set it to <strong>While Using the App</strong>. Then come back and reload.'
                : 'Location looks blocked for this site. Open your browser’s settings for this page, set <strong>Location</strong> to <strong>Allow</strong>, then reload.';
            if (btn) { btn.textContent = 'Try again'; }
        }
        function ask() {
            navigator.geolocation.getCurrentPosition(function (pos) {
                // Publish a fix straight away so the waiting timer sees location.
                window.CETgps = { pos: { lat: pos.coords.latitude, lng: pos.coords.longitude, accuracy: pos.coords.accuracy }, ok: true, sharing: true, at: Date.now() };
                granted();
            }, function (err) {
                if (err && err.code === 1) { blocked(); }       // PERMISSION_DENIED
                else if (err && err.code === 2) { phoneOff(); } // POSITION_UNAVAILABLE: phone location off
                else { show(); }                                 // timeout — allow a retry
            }, { enableHighAccuracy: true, timeout: 10000 });
        }
        if (btn) { btn.addEventListener('click', ask); }

        // Use the Permissions API where available to set the right initial state
        // without nagging a driver who has already allowed it.
        if (navigator.permissions && navigator.permissions.query) {
            navigator.permissions.query({ name: 'geolocation' }).then(function (st) {
                if (st.state === 'granted') {
                    // Allowed for the site — but the phone's own location may still be off.
                    navigator.geolocation.getCurrentPosition(function () { granted(); }, function (err) {
                        if (err && err.code === 2) { phoneOff(); } else { granted(); }
                    }, { enableHighAccuracy: false, timeout: 10000, maximumAge: 60000 });
                }
                else if (st.state === 'denied') { blocked(); }
                else { show(); report('prompt'); }
                st.onchange = function () {
                    if (st.state === 'granted') { granted(); }
                    else if (st.state === 'denied') { blocked(); }
                };
            }).catch(show);
        } else {
            // Older iOS Safari has no Permissions API — show the invite; the tap prompts.
            show();
            report('prompt');
        }
    })();
    </script>
@endif

{{-- Waiting time is tracked SILENTLY in the background for the office only
     (see Booking::waitingBillableMinutes / recordWaitingTime, anchored to the
     driver's confirmed-at-pickup GPS). It is deliberately NOT shown to the
     driver — no countdown, no "waiting time" label — so drivers don't chase the
     office about charging. The office sees the minutes on the booking page and
     decides whether to charge. --}}

{{-- Cash-collection reminder. On a cash job the driver is reminded to collect
     the cash and taps OK to acknowledge. The amount is whatever's actually due
     on this booking (not a fixed figure) and re-prompts if it changes. --}}
@if($booking->hasCashToCollect())
    @if($booking->cashCollectAcknowledged())
        <div class="card" style="border-left:4px solid #1f7a44;background:rgba(31,122,68,.08);margin-bottom:16px">
            <div style="font-weight:700;font-size:14px">✓ Cash to collect — confirmed</div>
            <div class="muted" style="font-size:13px;margin-top:2px">Collect <strong>{{ $booking->cashToCollectDisplay() }}</strong> in cash from the customer.</div>
        </div>
    @else
        <div class="card" style="border-left:4px solid #b8860b;background:rgba(251,186,42,.16);margin-bottom:16px">
            <div style="font-weight:800;font-size:16px">💷 Collect the cash</div>
            <p style="margin:6px 0 10px;font-size:15px">This is a <strong>cash job</strong> — please collect <strong>{{ $booking->cashToCollectDisplay() }}</strong> from the customer.</p>
            <form method="POST" action="{{ $ackCashUrl }}">
                @csrf
                <button type="submit" class="btn btn-primary" style="width:100%;padding:11px;font-size:15px">OK — I’ll collect it</button>
            </form>
        </div>
    @endif
    {{-- Record the ACTUAL cash taken (may differ from what's due — e.g. customer
         only had £90 of a £105 balance). Logs a tracked transaction so the office
         always knows what's been paid and what's left. No customer email. --}}
    <div class="card" style="border-left:4px solid #b8860b;margin-bottom:16px">
        <div style="font-weight:700;font-size:14px">💷 Record the cash you collected</div>
        <form method="POST" action="{{ $recordCashUrl }}" style="margin-top:8px">
            @csrf
            <div style="display:flex;gap:8px">
                <input type="number" step="0.01" min="0" name="amount" inputmode="decimal"
                    value="{{ number_format((float) ($booking->cashDueToDriver() ?? 0), 2, '.', '') }}"
                    style="flex:1;padding:11px;border:1px solid #ccc;border-radius:8px;font-size:16px">
                <button type="submit" class="btn" style="padding:11px 18px;font-size:15px">{{ $booking->cashCollectedTotal() > 0 ? 'Update' : 'Record' }}</button>
            </div>
            @if($booking->cashCollectedTotal() > 0)
                <div class="muted" style="font-size:12px;margin-top:6px">Recorded: <strong>£{{ number_format($booking->cashCollectedTotal(), 2) }}</strong>. Got it wrong? Type the right amount and tap Update.</div>
            @endif
        </form>
    </div>
@elseif($booking->paymentNeedsChecking())
    {{-- FAILSAFE: a balance may be owed but we couldn't read the exact amount.
         Never let the driver assume it's paid — tell them to confirm. --}}
    <div class="card" style="border-left:4px solid #b8860b;background:rgba(251,186,42,.16);margin-bottom:16px">
        <div style="font-weight:800;font-size:16px">💷 Check the payment</div>
        <p style="margin:6px 0 0;font-size:15px">There may be a <strong>balance to collect</strong> on this job. <strong>Do not assume it’s paid</strong> — confirm with the office what to collect before you leave.</p>
    </div>
@endif

{{-- Notes from the office for the driver — extra info the customer gave.
     Prominent so it isn't missed. A note containing a phone number is hidden
     entirely (it would defeat number masking) — the office handles it. --}}
@if($booking->driverReadNotes())
    <div class="card" style="border-left:4px solid #FBBA2A;background:rgba(251,186,42,.10);margin-bottom:16px">
        <div style="font-weight:800;font-size:15px">📝 Notes</div>
        <p style="margin:6px 0 10px;font-size:15px;white-space:pre-wrap">{!! \App\Support\NoteText::linkify($booking->driverSafeText($booking->driverReadNotes())) !!}</p>
        @if($booking->driverNotesAcknowledged())
            <div style="font-weight:700;font-size:13px;color:#1f7a44">✓ You’ve confirmed you read these notes</div>
        @else
            <form method="POST" action="{{ $ackNotesUrl }}">
                @csrf
                <button type="submit" class="btn btn-dark" style="width:100%;padding:10px;font-size:14px;color:#111">✓ I’ve read these notes</button>
            </form>
        @endif
    </div>
@endif

{{-- Child-seat pickup. A job carrying a child/booster/infant seat needs the
     driver to collect the seat from the office and confirm it here, so it's
     never forgotten. Until confirmed, the office is nudged. --}}
@if($booking->displayChildSeats())
    @if($booking->childSeatsCollected())
        <div class="card" style="border-left:4px solid #1f7a44;background:rgba(31,122,68,.08);margin-bottom:16px">
            <div style="font-weight:700;font-size:14px">✓ Child seat collected</div>
            <div class="muted" style="font-size:13px;margin-top:2px">{{ $booking->displayChildSeats() }} — confirmed picked up from the office.</div>
        </div>
    @else
        <div class="card" style="border-left:4px solid #b8860b;background:rgba(251,186,42,.16);margin-bottom:16px">
            <div style="font-weight:800;font-size:16px">🚼 Collect the child seat</div>
            <p style="margin:6px 0 10px;font-size:15px">This job needs <strong>{{ $booking->displayChildSeats() }}</strong>. Pick it up from the office before you set off, then confirm here.</p>
            <form method="POST" action="{{ $ackChildSeatsUrl }}">
                @csrf
                <button type="submit" class="btn btn-primary" style="width:100%;padding:11px;font-size:15px">✓ I’ve collected the child seat</button>
            </form>
        </div>
    @endif
@endif

{{-- One-tap navigation: opens Waze straight into navigation. Each address also
     has a Copy button so the driver can paste into any nav app, and a small
     Google Maps fallback for drivers who don't use Waze. --}}
<div style="margin-bottom:16px">
    <div style="display:flex;gap:8px;align-items:stretch;margin-bottom:8px">
        <a class="btn btn-dark" style="flex:1;text-align:center"
           href="{{ $booking->wazeUrl('pickup') }}"
           target="_blank" rel="noopener">🧭 Waze to pickup</a>
        <button type="button" class="btn btn-ghost js-copy-addr" data-addr="{{ $booking->driverAddress('pickup') }}"
                style="white-space:nowrap">📋 Copy</button>
    </div>
    @if($w3w = $booking->what3wordsUrl('pickup'))
        <a class="btn btn-ghost" style="display:block;text-align:center;margin:0 0 8px;border-color:#e11f26;color:#e11f26"
           href="{{ $w3w }}" target="_blank" rel="noopener">📍 Exact pickup spot (what3words)</a>
    @endif
    @foreach($viaStops as $i => $stop)
        <div style="display:flex;gap:8px;align-items:stretch;margin-bottom:6px">
            <a class="btn btn-ghost" style="flex:1;text-align:center;{{ $i < $stopsReached ? 'opacity:.55' : '' }}"
               href="https://waze.com/ul?q={{ urlencode($stop) }}&navigate=yes"
               target="_blank" rel="noopener">🔀 Waze to stop {{ $i + 1 }}{{ $i < $stopsReached ? ' ✓' : '' }}</a>
            <button type="button" class="btn btn-ghost js-copy-addr" data-addr="{{ $stop }}"
                    style="white-space:nowrap">📋 Copy</button>
        </div>
    @endforeach
    @if($showDropoff)
        <div style="display:flex;gap:8px;align-items:stretch;margin-bottom:6px">
            <a class="btn btn-ghost" style="flex:1;text-align:center"
               href="{{ $booking->wazeUrl('dropoff') }}"
               target="_blank" rel="noopener">🏁 Waze to drop-off</a>
            <button type="button" class="btn btn-ghost js-copy-addr" data-addr="{{ $booking->driverAddress('dropoff') }}"
                    style="white-space:nowrap">📋 Copy</button>
        </div>
        @if($w3wD = $booking->what3wordsUrl('dropoff'))
            <a class="btn btn-ghost" style="display:block;text-align:center;margin:0 0 6px;border-color:#e11f26;color:#e11f26"
               href="{{ $w3wD }}" target="_blank" rel="noopener">📍 Exact drop-off spot (what3words)</a>
        @endif
    @endif
    <div class="hint" style="font-size:12px">
        Prefer another app?
        <a href="{{ $booking->mapsUrl('pickup') }}" target="_blank" rel="noopener">Google Maps · pickup</a>@if($showDropoff) ·
        <a href="{{ $booking->mapsUrl('dropoff') }}" target="_blank" rel="noopener">drop-off</a>@endif
    </div>
</div>

<script>
    document.querySelectorAll('.js-copy-addr').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var addr = btn.getAttribute('data-addr') || '';
            var done = function () {
                var old = btn.innerHTML;
                btn.innerHTML = '✓ Copied';
                setTimeout(function () { btn.innerHTML = old; }, 1500);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(addr).then(done).catch(done);
            } else {
                var ta = document.createElement('textarea');
                ta.value = addr; document.body.appendChild(ta); ta.select();
                try { document.execCommand('copy'); } catch (e) {}
                document.body.removeChild(ta); done();
            }
        });
    });
</script>

<div class="card">
    <table>
        <tr><th>Pickup</th><td>{{ $booking->pickup_at->format('D d M, H:i') }}</td></tr>
        <tr><th>From</th><td>{{ $booking->driverAddress('pickup') }}</td></tr>
        @foreach($viaStops as $i => $stop)
            <tr><th>Stop {{ $i + 1 }}</th><td>{{ $stop }}{!! $i < $stopsReached ? ' <span style="color:#1f7a44;font-weight:700">✓ reached</span>' : '' !!}</td></tr>
        @endforeach
        <tr><th>To</th><td>{{ $booking->driverAddress('dropoff') }}</td></tr>
        @if($booking->displayFlightNumber())
            <tr><th>Flight</th><td>
                <span class="mono">{{ $booking->flightDisplayCode() }}</span>@if($booking->operatingFlight())<span class="muted" style="font-size:12.5px"> · flown as <strong class="mono">{{ $booking->operatingFlight() }}</strong></span>@endif
                <a href="{{ $booking->flightRadarUrl() }}" data-flightradar target="_blank" rel="noopener" class="btn" style="background:#fc3d02;color:#fff;padding:4px 12px;font-size:13px;margin-left:6px">✈ Track flight</a>
                {{-- Google flight status — always resolves, even the regional /
                     codeshare numbers Flightradar24 sometimes can't find. --}}
                <a href="{{ $booking->flightSearchUrl() }}" target="_blank" rel="noopener" class="btn btn-ghost" style="padding:4px 12px;font-size:13px;margin-left:6px">Live status</a>
            </td></tr>
        @endif
        @if($booking->displayMeetAndGreet())<tr><th>Meet &amp; Greet</th><td>{{ $booking->displayMeetAndGreet() }}</td></tr>@endif
        <tr><th>Vehicle</th><td>{{ $booking->displayVehicleType() }}</td></tr>
        <tr><th>Passengers</th><td>{{ $booking->hasExtraDrivers() ? $booking->leadCarPassengers().' in your car (of '.$booking->passengerCount().' total)' : $booking->passengerCount() }}</td></tr>
        <tr><th>Luggage</th><td>{{ $booking->leadCarLuggageLine() }}</td></tr>
        {{-- Child seats — KEY info for the driver (right seat fitted for the age). --}}
        @if($booking->displayChildSeats())
            <tr><th>Child seats</th><td><strong>🚼 {{ $booking->displayChildSeats() }}</strong></td></tr>
        @endif
        {{-- What to collect from the customer (cash balance). Never the fare
             or the driver's own pay — only what the passenger still owes. --}}
        @php $collect = $booking->driverCollectLine(); @endphp
        @if($collect)
            <tr><th>Collect</th><td><strong class="collect-amount">💷 {{ $collect }}</strong></td></tr>
        @endif
        {{-- The driver sees this simply as the customer's number. Whether it's the
             real number (owner-driver) or the masked switchboard line, we label it
             the same so the masking is invisible to them. --}}
        @php $contact = $booking->driverContactNumber(); @endphp
        @if($contact)
            <tr><th>Contact</th><td><a href="tel:{{ $contact }}">{{ $contact }}</a> <span class="muted" style="font-size:12px">· customer’s number</span></td></tr>
        @else
            <tr><th>Contact</th><td><span class="muted">Via the office — tap "Message the office" below</span></td></tr>
        @endif
        @if($booking->passengerTextsDontDeliver())
            {{-- US/Canada passenger: texts from the UK line never arrive (17 Dec 2026). --}}
            <tr><td colspan="2"><div style="padding:8px 10px;border-radius:8px;background:rgba(220,53,69,.10);border-left:4px solid #dc3545;font-weight:700;font-size:14px">📞 Ring the customer only. Texts don’t deliver to this passenger’s number (US/Canada).</div></td></tr>
        @endif
        {{-- Numbers are blanked out (masking) but the rest of the note still reaches the driver. --}}
        @if($booking->driverFacing($booking->special_requests))<tr><th>Special requests</th><td style="white-space:pre-wrap">{!! \App\Support\NoteText::linkify($booking->driverSafeText($booking->special_requests)) !!}</td></tr>@endif
        @if($booking->driverFacing($booking->driverNotes()))<tr><th>Notes</th><td style="white-space:pre-wrap">{!! \App\Support\NoteText::linkify($booking->driverSafeText($booking->driverNotes())) !!}</td></tr>@endif
    </table>
</div>

@unless($linkMode)
    {{-- Office "request location": a one-off share while a request is outstanding. --}}
    @if($booking->locationRequestPending())
        <div id="locreq-banner" class="card" style="border-left:4px solid #FBBA2A;background:rgba(251,186,42,.08);text-align:center">
            📍 <strong>The office asked for your location.</strong>
            <span id="locreq-state" class="muted" style="display:block;margin-top:4px">Sharing your position…</span>
            <button type="button" id="locreq-share" class="btn btn-primary" style="padding:8px 16px;font-size:14px;margin-top:8px">Share my location</button>
        </div>
        <div id="loc-request" data-url="{{ route('driver.job.location', $booking) }}" hidden></div>
        <script src="{{ asset('js/cet-locreq.js') }}" defer></script>
    @endif
@endunless

{{-- GPS pinger config — tracking starts on the SET OFF tap and stops on
     Complete. Never runs before the driver is actually driving. --}}
<div id="gps-config"
     data-active="{{ $booking->status->isTracked() ? '1' : '0' }}"
     data-url="{{ $locationStoreUrl }}"
     data-interval="{{ (int) config('cet.gps_live_seconds', 20) }}" hidden></div>

{{-- Live tracking status so the driver can SEE it's working. --}}
<div id="track-box" class="card" style="display:none;text-align:center;border-left:4px solid #1f7a44">
    <div style="font-weight:700;font-size:15px"><span id="track-dot">🟡</span> <span id="track-label">Getting your location…</span></div>
    <div class="muted" style="font-size:13px;margin-top:2px" id="track-last">The office can see you on the Live map.</div>
    <div style="display:flex;gap:8px;justify-content:center;margin-top:10px;flex-wrap:wrap">
        <button type="button" id="track-now" class="btn btn-light" style="padding:8px 16px">📍 Send my location now</button>
        <button type="button" id="track-toggle" class="btn btn-ghost" style="padding:8px 16px">⏸ Stop sharing</button>
    </div>
    <p class="hint" style="margin:8px 0 0">Location sharing starts when you tap Set off and stops on its own when the job is completed or cancelled.</p>
</div>

{{-- Message the office on WhatsApp Business. --}}
<a href="https://wa.me/447405172435?text={{ rawurlencode('Re '.$booking->reference.' ('.$booking->displayName().'): ') }}" target="_blank" rel="noopener"
   class="btn" style="display:block;background:#25D366;color:#fff;padding:12px;font-weight:700;border-radius:10px;margin-bottom:12px;text-align:center">
    💬 Message the office
</a>

@php
    $allNext = $booking->status->nextStatuses();
    // The driver's FORWARD flow — the only status changes a driver is permitted to
    // make (accept → on my way → arrived → passenger on board → completed). These
    // are the big tap buttons for everyone on this screen. Anything else (wind back
    // to Pending, Cancel, No Show) is NOT a driver action — showing it here let a
    // driver tap a "Pending" button that the server then rejected with an error.
    $driverAllowed = ['accepted', 'en_route', 'arrived', 'collected', 'complete'];
    $next = array_values(array_filter($allNext, fn ($s) => in_array($s->value, $driverAllowed, true)));
    // Office-only controls, shown to an admin viewing this screen and kept in their
    // own row so they're never mistaken for the driver's next tap.
    $officeSteps = $viewerIsAdmin
        ? array_values(array_filter($allNext, fn ($s) => ! in_array($s->value, $driverAllowed, true)))
        : [];
    // The passenger is on board but there's still a via stop to handle — the job
    // isn't finished, so guide the driver through the stop instead of offering
    // Complete straight away.
    $stopIndex = $onBoard ? $booking->currentStopIndex() : null;
    $awaitingStop = $stopIndex !== null;
    $stopArrivedAt = $awaitingStop ? $booking->stopArrivedAt($stopIndex) : null;
@endphp

@if($awaitingStop)
    {{-- Multi-stop: guide the driver to the stop, then a two-tap flow —
         "Arrived at stop" starts a waiting clock we record, "Picked up" stops it
         and moves on to the next stop (or the final drop-off). --}}
    <div class="card" style="border-left:4px solid #7a45e0;background:rgba(122,69,224,.08);margin-bottom:12px">
        <div style="font-weight:800;font-size:15px">🔀 Stop {{ $stopIndex + 1 }} of {{ count($viaStops) }}</div>
        @php $stopName = $booking->stopContactName($stopIndex); @endphp
        @if($stopName)
            <div style="margin:4px 0 0;font-size:16px;font-weight:800">🧍 Now collecting: {{ $stopName }}</div>
            <div class="hint" style="margin:2px 0 0">Call them on the same masked line — it now reaches this pickup.</div>
        @endif
        <div style="margin:6px 0 10px;font-size:15px">{{ $nextStop }}</div>
        {{-- color:#000 is set inline on purpose: this anchor sits inside a .card,
             where "body.driver-app .card a" would otherwise paint it gold — gold
             text on the gold button = invisible label (only the emoji showed).
             Black is forced so the label is always readable on the gold button. --}}
        <a class="btn btn-dark" style="display:block;text-align:center;font-weight:800;color:#000"
           href="https://waze.com/ul?q={{ urlencode($nextStop) }}&navigate=yes" target="_blank" rel="noopener">🧭 Navigate to this stop (Waze)</a>
        {{-- No waiting counter for the driver (directors, 6 Dec 2026: "all hidden, the office
             sees it all"). The stop's arrive → continue times are still recorded. --}}
        @if($stopArrivedAt)
            <div style="margin-top:10px;text-align:center;font-weight:700;font-size:15px">✅ Arrived at this stop</div>
        @endif
    </div>
    <div class="da-actionbar">
    <div class="tap-actions">
        @if(! $stopArrivedAt)
            {{-- GPS-verified: the status-form handler captures the driver's location
                 and the server checks they're actually at this stop before recording. --}}
            <form method="POST" action="{{ $stopUrl }}" class="status-form">
                @csrf
                <input type="hidden" name="event" value="arrived">
                <input type="hidden" name="lat" class="lat-input">
                <input type="hidden" name="lng" class="lng-input">
                <input type="hidden" name="accuracy" class="acc-input">
                <button type="submit" class="tap-arrive" style="width:100%">🅿️ I’ve arrived at stop {{ $stopIndex + 1 }}</button>
            </form>
        @else
            <form method="POST" action="{{ $stopUrl }}">
                @csrf
                <input type="hidden" name="event" value="picked_up">
                <button type="submit" class="tap-collect" style="width:100%">🧍 {{ $booking->stopActionVerb() }} — leave stop {{ $stopIndex + 1 }}</button>
            </form>
        @endif
    </div>
    </div>
@elseif(!empty($next))
    <div class="da-actionbar">
    <div class="tap-actions">
        @foreach($next as $status)
            @php
                $class = match($status->value) {
                    'accepted' => 'tap-accept', 'en_route' => 'tap-go',
                    'arrived' => 'tap-arrive', 'collected' => 'tap-collect',
                    'complete' => 'tap-complete',
                    default => 'tap-cancel',
                };
                $btnLabel = match($status->value) {
                    'accepted' => 'Accept this job',
                    'en_route' => 'On My Way', 'collected' => 'Passenger On Board',
                    'complete' => count($viaStops) ? 'Completed (final drop-off)' : 'Completed',
                    default => $status->label(),
                };
                // The geofence point for THIS tap (pickup for arrived/POB, drop-off for
                // complete) so the phone can double-check distance before submitting.
                $geo = $booking->meta['geo'] ?? [];
                $gPt = in_array($status->value, ['arrived','collected']) ? ($geo['pickup'] ?? null)
                    : ($status->value === 'complete' ? ($geo['dropoff'] ?? null) : null);
                $gWhat = $status->value === 'complete' ? 'drop-off' : 'pickup';
                $confirmLabel = match($status->value) {
                    'en_route' => 'On My Way', 'arrived' => 'Arrived',
                    'collected' => 'Passenger On Board', 'complete' => 'Completed',
                    default => $status->label(),
                };
            @endphp
            <form method="POST" action="{{ $statusUrl }}" class="status-form"
                  data-status-label="{{ $confirmLabel }}" data-geo-what="{{ $gWhat }}"
                  @if(is_array($gPt) && isset($gPt[0], $gPt[1])) data-geo-lat="{{ $gPt[0] }}" data-geo-lng="{{ $gPt[1] }}" @endif>
                @csrf
                <input type="hidden" name="status" value="{{ $status->value }}">
                <input type="hidden" name="lat" class="lat-input">
                <input type="hidden" name="lng" class="lng-input">
                <input type="hidden" name="accuracy" class="acc-input">
                <button type="submit" class="{{ $class }}" style="width:100%">{{ $btnLabel }}</button>
            </form>
        @endforeach
    </div>
    </div>
@else
    <div class="card"><p class="muted mb-0">This job is {{ $booking->status->label() }} — no further action.</p></div>
@endif

@if($viewerIsAdmin && !empty($officeSteps))
    {{-- Office-only status controls — never shown to a driver. Kept separate from
         the driver's forward flow so Cancel / No Show / wind-back aren't mistaken
         for the driver's next tap. The booking page has the full controls. --}}
    <div class="card" style="margin-top:12px;border-left:4px solid #b32020;background:rgba(179,32,32,.05)">
        <p class="hint" style="margin:0 0 8px"><strong>Office controls</strong> — only you (admin) see these, not the driver.</p>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            @foreach($officeSteps as $status)
                @php $label = $status->value === 'pending' ? 'Send back to Pending' : $status->label(); @endphp
                <form method="POST" action="{{ $statusUrl }}" onsubmit="return confirm('Office action — set this job to {{ \App\Support\JsText::q($status->label()) }}?')">
                    @csrf
                    <input type="hidden" name="status" value="{{ $status->value }}">
                    <button type="submit" class="btn btn-ghost" style="padding:8px 14px;font-size:13px;color:#b32020">{{ $label }}</button>
                </form>
            @endforeach
        </div>
    </div>
@endif

<script>window.CET_IS_DRIVER = @json($isAssignedDriver);</script>
@verbatim
<script>
    // Reveal the "turn on location" card with a message and make sure the driver
    // notices (alert), used when Arrived can't get a fix.
    function cetShowLocBlock(message) {
        var gate = document.getElementById('loc-gate');
        var msg = document.getElementById('loc-gate-msg');
        if (gate) {
            if (msg && message) { msg.innerHTML = message; }
            gate.style.display = 'block';
            try { gate.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (e) {}
        }
        alert(message);
    }

    // iPhone/iPad? (incl. iPadOS reporting as Mac). Used to give the exact Safari
    // location path, since Apple hides re-prompting behind Settings.
    var CET_IS_IOS = /iP(hone|ad|od)/.test(navigator.userAgent || '')
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    var CET_LOC_DENIED_HINT = CET_IS_IOS
        ? 'Location is off for Safari. On your iPhone: open Settings, search Location and tap Location Services. Scroll down to Safari Websites and set it to “While Using the App”. Then come back, reload the page and try again.'
        : 'Location is turned off for this page. Open your browser’s settings for this page, set Location to Allow, then reload and try again.';

    document.querySelectorAll('.status-form').forEach(function (form) {
        var statusInput = form.querySelector('input[name="status"]');
        var statusVal = statusInput ? statusInput.value : '';
        // Location required from the get-go: EVERY forward step a driver takes
        // (accept → set off → arrived → POB → complete) needs a live fix. Only the
        // office (viewing someone else's job) is exempt. Cancel/no-show aren't here.
        var isDriver = window.CET_IS_DRIVER !== false;
        // GPS is MANDATORY for every forward job step (set off → arrived → POB →
        // complete). No negotiation: location off = the tap is refused. Accepting a
        // job (which can happen days ahead) and office taps are best-effort only.
        var needsLocation = isDriver
            && ['en_route', 'arrived', 'collected', 'complete'].indexOf(statusVal) !== -1;

        var label = form.dataset.statusLabel || 'this status';
        var geoWhat = form.dataset.geoWhat || 'pickup';
        var FAR_MILES = 1.5; // arrival radius — mirror of cet.arrival_radius_metres

        // Rough distance (miles) between two lat/lng points.
        function milesBetween(aLat, aLng, bLat, bLng) {
            var R = 3958.8, toR = Math.PI / 180;
            var dLat = (bLat - aLat) * toR, dLng = (bLng - aLng) * toR;
            var s = Math.sin(dLat / 2) * Math.sin(dLat / 2)
                + Math.cos(aLat * toR) * Math.cos(bLat * toR) * Math.sin(dLng / 2) * Math.sin(dLng / 2);
            return 2 * R * Math.asin(Math.sqrt(s));
        }

        form.addEventListener('submit', function (e) {
            if (form.dataset.located) return;

            var submit = function () {
                if (form.dataset.located) return;
                form.dataset.located = '1';
                form.submit();
            };

            // Office / accept taps: best-effort GPS, never held up.
            if (!needsLocation) {
                if (!navigator.geolocation) { return; }
                e.preventDefault();
                var done = false;
                var go = function () { if (!done) { done = true; submit(); } };
                setTimeout(go, 4000);
                navigator.geolocation.getCurrentPosition(function (pos) {
                    form.querySelector('.lat-input').value = pos.coords.latitude;
                    form.querySelector('.lng-input').value = pos.coords.longitude;
                    var acc = form.querySelector('.acc-input'); if (acc) { acc.value = pos.coords.accuracy || ''; }
                    go();
                }, go, { enableHighAccuracy: true, timeout: 4000, maximumAge: 10000 });
                return;
            }

            // Forward job step: GPS REQUIRED, and (for a stage with a known point)
            // the driver must be within the arrival radius. No override — location off
            // or too far away means the tap is simply refused and the office flagged.
            e.preventDefault();
            if (!navigator.geolocation) {
                window.alert('Turn your location on and be at the ' + geoWhat + ' to mark “' + label + '”. CET needs to see you’re actually there.');
                return;
            }
            navigator.geolocation.getCurrentPosition(function (pos) {
                form.querySelector('.lat-input').value = pos.coords.latitude;
                form.querySelector('.lng-input').value = pos.coords.longitude;
                var acc = form.querySelector('.acc-input'); if (acc) { acc.value = pos.coords.accuracy || ''; }
                // Distance check when we know the geofence point (pickup / drop-off).
                var gl = form.dataset.geoLat, gn = form.dataset.geoLng;
                if (gl && gn) {
                    var miles = milesBetween(pos.coords.latitude, pos.coords.longitude, parseFloat(gl), parseFloat(gn));
                    if (miles > FAR_MILES) {
                        window.alert('You’re about ' + Math.round(miles) + ' mile' + (Math.round(miles) === 1 ? '' : 's') + ' from the ' + geoWhat + '. You can mark “' + label + '” once you’re actually there.');
                        return;
                    }
                }
                submit();
            }, function () {
                window.alert('We couldn’t get your location. Turn GPS on and be at the ' + geoWhat + ' to mark “' + label + '”.');
            }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
        });
    });

    // Live waiting-time counter at a via stop — ticks up from the recorded
    // "arrived at stop" time so the driver (and office) can see how long it's
    // taking. Purely visual; the real record is the server timestamps.
    (function () {
        var els = document.querySelectorAll('.stop-wait-live');
        if (!els.length) return;
        var pad = function (n) { return (n < 10 ? '0' : '') + n; };
        var tick = function () {
            els.forEach(function (el) {
                var since = Date.parse(el.getAttribute('data-since'));
                if (isNaN(since)) return;
                var s = Math.max(0, Math.floor((Date.now() - since) / 1000));
                var m = Math.floor(s / 60);
                el.textContent = m < 60
                    ? m + 'm ' + pad(s % 60) + 's'
                    : Math.floor(m / 60) + 'h ' + pad(m % 60) + 'm';
            });
        };
        tick();
        setInterval(tick, 1000);
    })();
</script>
@endverbatim
<script src="{{ asset('js/cet-flight.js') }}"></script>
<script src="{{ asset('js/cet-track.js') }}?v=20261217"></script>

{{-- Meet & greet name board — a full-screen welcome sign the driver holds up at
     arrivals. White card, CENTRAL logo, the passenger name(s) in big black type.
     The name(s) come from Booking::signboardNames() (office "Board:" note wins,
     else all pickup parties, else the lead passenger). --}}
@php $signboardNames = $booking->signboardNames(); @endphp
<style>
    .da-signboard-btn {
        margin-left: 10px; border: 1px solid rgba(255,255,255,.35); background: rgba(255,255,255,.12);
        color: #fff; font-weight: 700; font-size: 12px; padding: 5px 11px; border-radius: 999px;
        cursor: pointer; white-space: nowrap; vertical-align: middle;
    }
    .da-signboard-btn:hover { background: rgba(255,255,255,.22); }
    #cet-signboard { position: fixed; inset: 0; z-index: 9999; display: none; background: #ffffff; color: #0b0b0b; cursor: pointer; }
    #cet-signboard.on { display: block; }
    #cet-signboard .sb-inner {
        position: absolute; inset: 0; padding: 5vh 5vw; overflow: hidden;
        display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6vh; text-align: center;
    }
    /* Portrait phones: rotate the board so it always reads in landscape and fills. */
    @media (orientation: portrait) {
        #cet-signboard .sb-inner {
            inset: auto; top: 50%; left: 50%; width: 100vh; height: 100vw;
            transform: translate(-50%, -50%) rotate(90deg);
        }
    }
    #cet-signboard .sb-logo {
        background: #0b0b0b; color: #fff; font-weight: 800; letter-spacing: .2em;
        font-size: clamp(15px, 3.2vmin, 30px); text-transform: uppercase;
        padding: clamp(16px, 3.5vmin, 42px) clamp(24px, 6vmin, 68px); border-radius: 6px;
    }
    #cet-signboard .sb-names { display: flex; flex-direction: column; align-items: center; gap: 3vmin; width: 100%; }
    /* vmax scales to the LONG screen edge, so the name is huge in landscape and in
       the rotated-portrait view alike. */
    #cet-signboard .sb-name { font-weight: 900; line-height: 1.0; letter-spacing: -.02em; text-transform: uppercase;
        font-size: clamp(64px, 19vmax, 320px); text-wrap: balance; }
    #cet-signboard .sb-names.multi .sb-name { font-size: clamp(44px, 12vmax, 210px); }
    #cet-signboard .sb-hint { position: absolute; bottom: 14px; left: 0; right: 0; text-align: center; color: #9a9aa2; font-size: 13px; }
</style>
<div id="cet-signboard" role="dialog" aria-label="Passenger name board">
    <div class="sb-inner">
        @unless($unbranded ?? false)<div class="sb-logo">Central</div>@endunless
        <div class="sb-names {{ count($signboardNames) > 1 ? 'multi' : '' }}">
            @forelse($signboardNames as $name)
                <div class="sb-name">{{ $name }}</div>
            @empty
                <div class="sb-name">{{ $booking->displayName() }}</div>
            @endforelse
        </div>
        <div class="sb-hint">Tap anywhere to close</div>
    </div>
</div>
<script>
    (function () {
        var board = document.getElementById('cet-signboard');
        var openBtn = document.getElementById('open-signboard');
        if (!board) return;
        var wake = null;
        var inner = board.querySelector('.sb-inner');
        var names = Array.prototype.slice.call(board.querySelectorAll('.sb-name'));

        // Auto-shrink the name(s) to the largest size that still FITS the board —
        // whatever the length or number of names, nothing is ever cut off.
        function fitNames() {
            if (!inner || !names.length) return;
            var size = Math.min(inner.clientWidth, inner.clientHeight); // start big
            var min = 20, guard = 400;
            function set(px) { names.forEach(function (n) { n.style.fontSize = px + 'px'; }); }
            set(size);
            while (guard-- > 0 && size > min &&
                   (inner.scrollWidth > inner.clientWidth + 1 || inner.scrollHeight > inner.clientHeight + 1)) {
                size -= Math.max(2, size * 0.05);
                set(size);
            }
        }

        function open() {
            board.classList.add('on');
            try { document.body.style.overflow = 'hidden'; } catch (e) {}
            requestAnimationFrame(function () { requestAnimationFrame(fitNames); });
            // Go fullscreen, then lock to landscape where the device allows it
            // (Android). iOS ignores the lock — the CSS rotate above covers that.
            try {
                var fs = board.requestFullscreen ? board.requestFullscreen() : null;
                Promise.resolve(fs).then(function () {
                    try { if (screen.orientation && screen.orientation.lock) return screen.orientation.lock('landscape'); } catch (e) {}
                }).catch(function () {});
            } catch (e) {}
            // Keep the screen awake while the sign is up, where supported.
            try { if (navigator.wakeLock && navigator.wakeLock.request) { navigator.wakeLock.request('screen').then(function (w) { wake = w; }).catch(function () {}); } } catch (e) {}
        }
        function close() {
            board.classList.remove('on');
            try { document.body.style.overflow = ''; } catch (e) {}
            try { if (screen.orientation && screen.orientation.unlock) screen.orientation.unlock(); } catch (e) {}
            try { if (document.fullscreenElement) document.exitFullscreen(); } catch (e) {}
            try { if (wake) { wake.release(); wake = null; } } catch (e) {}
        }
        if (openBtn) openBtn.addEventListener('click', function (e) { e.preventDefault(); open(); });
        board.addEventListener('click', close);
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
        // Re-fit when the screen turns, resizes, or enters/leaves fullscreen.
        function refit() { if (board.classList.contains('on')) requestAnimationFrame(fitNames); }
        window.addEventListener('resize', refit);
        window.addEventListener('orientationchange', function () { setTimeout(refit, 250); });
        document.addEventListener('fullscreenchange', function () { setTimeout(refit, 100); });
    })();
</script>
