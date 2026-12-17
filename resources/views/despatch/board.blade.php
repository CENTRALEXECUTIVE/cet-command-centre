@extends('layouts.app')
@section('title', 'Dispatch Board')

@section('content')
    <h1 class="page-title">Dispatch Board</h1>
    <p class="page-sub">{{ $date->format('l d F Y') }}</p>

    @if($errors->any())
        <div class="alert alert-error">{{ $errors->first() }}</div>
    @endif

    @if(session('status'))
        <div class="card" style="border-left:4px solid #FBBA2A;background:rgba(251,186,42,.08);margin-bottom:12px">{{ session('status') }}</div>
    @endif

    @if(isset($blockedDrivers) && $blockedDrivers->isNotEmpty())
        <div class="card" style="border-left:4px solid #b32020;background:rgba(179,32,32,.06);margin-bottom:12px">
            <strong>🚫 Cannot be dispatched (expired documents):</strong>
            <ul style="margin:6px 0 0">
                @foreach($blockedDrivers as $bd)
                    <li>{{ $bd['name'] }} — {{ $bd['reason'] }}</li>
                @endforeach
            </ul>
            <a href="{{ route('driver-documents.index') }}" style="font-size:13px">Update documents →</a>
        </div>
    @endif

    <div class="toolbar">
        <div class="date-nav">
            <a href="{{ route('despatch.board', ['date' => $date->copy()->subDay()->toDateString()]) }}" class="date-arrow" aria-label="Previous day" title="Previous day">‹</a>
            <form method="GET" action="{{ route('despatch.board') }}" style="display:flex;gap:6px;align-items:center">
                <input type="date" name="date" value="{{ $date->toDateString() }}" onchange="this.form.submit()" style="width:auto">
            </form>
            <a href="{{ route('despatch.board', ['date' => $date->copy()->addDay()->toDateString()]) }}" class="date-arrow" aria-label="Next day" title="Next day">›</a>
            @unless($date->isToday())
                <a href="{{ route('despatch.board') }}" class="date-today">Today</a>
            @endunless
        </div>
        <div class="stat" style="padding:10px 16px"><strong>{{ $totals['all'] }}</strong> jobs &middot;
            <strong>{{ $totals['unallocated'] }}</strong> unallocated &middot;
            <strong>{{ $totals['active'] }}</strong> active</div>
        <span class="muted" style="font-size:12px" id="board-refreshed">Live — updates every 60s</span>
    </div>

    {{-- Rotation at a glance: whose turn it is next, with who did the last job kept
         beside it so the order stays visible while you allocate. Executive only. --}}
    @if(isset($rotationTurns) && $rotationTurns->isNotEmpty())
        <details class="card" open style="margin-bottom:12px;padding:10px 14px">
            <summary style="cursor:pointer;font-weight:700;list-style:none">
                🔁 Whose turn
                @if(($rotationDrivers ?? collect())->isNotEmpty())
                    <span class="muted" style="font-weight:400;font-size:12px">· {{ $rotationDrivers->map(fn ($d) => $d->driverProfile?->callsign ?: $d->name)->implode(' → ') }}</span>
                @endif
                <a href="{{ route('rotation.index') }}" class="muted" style="font-weight:400;font-size:12px;margin-left:6px">full rotation →</a>
            </summary>
            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px">
                @foreach($rotationTurns as $r)
                    @php
                        $nextName = $r['next']?->driverProfile?->callsign ?: $r['next']?->name;
                        $lastName = $r['last_driver']?->driverProfile?->callsign ?: $r['last_driver']?->name;
                    @endphp
                    <span style="border:1px solid var(--line);border-radius:10px;padding:6px 10px;font-size:13px;white-space:nowrap">
                        <strong>{{ $r['airport']->is_general_pool ? $r['airport']->name : ($r['airport']->code ?: $r['airport']->name) }}</strong>@if($multipleRotationVehicles ?? false) <span class="muted">{{ $r['vehicle_type']->name }}</span>@endif:
                        <strong style="color:#b8860b">{{ $nextName ?: '—' }}</strong>
                        @if($lastName)<span class="muted">(last {{ $lastName }})</span>@endif
                    </span>
                @endforeach
            </div>
        </details>
    @endif

    <div class="board" id="live-board">
        @foreach($statuses as $status)
            @php $jobs = $columns[$status->value]; @endphp
            <div class="board-col {{ $jobs->isEmpty() ? 'is-empty' : '' }}" data-s="{{ $status->value }}">
                <h3>{{ $status->label() }} <span class="count">{{ $jobs->count() }}</span></h3>

                @forelse($jobs as $b)
                    <div class="job-card s-{{ $b->status->value }}">
                        @if($b->unpaidCardAmount())<div style="background:#b32020;color:#fff;font-weight:800;border-radius:6px;padding:4px 8px;margin-bottom:6px;font-size:13px">🛑 UNPAID £{{ number_format($b->unpaidCardAmount(), 0) }}: don't carry out until paid</div>@endif
                        @if(app(\App\Services\CustomerRequests::class)->open($b))<div style="background:#b32020;color:#fff;font-weight:800;border-radius:6px;padding:4px 8px;margin-bottom:6px;font-size:13px">✏️ Customer change/cancel request: open the booking</div>@endif
                        <div class="time">{{ $b->pickup_at->format('H:i') }}
                            <a href="{{ route('bookings.show', $b) }}" class="ref" title="Open booking">{{ $b->reference }}</a></div>
                        <div class="meta">
                            <a href="{{ route('bookings.show', $b) }}" style="color:inherit"><strong>{{ $b->displayName() }}</strong></a><br>
                            {{ $b->airport?->code ? $b->airport->code.' · ' : '' }}{{ $b->displayVehicleType() }}<br>
                            {{ \Illuminate\Support\Str::limit($b->displayPickupAddress(), 30) }}<br>
                            @if($b->hasViaStops())<span title="{{ implode(' · ', $b->viaStops()) }}">🔀 {{ count($b->viaStops()) }} stop{{ count($b->viaStops()) === 1 ? '' : 's' }} on the way</span><br>@endif
                            {{ $b->passengerCount() }} pax · {{ $b->luggageShort() }}<br>
                            Driver: {{ $b->driver ? $b->driverLabel() : ($b->meta['driver_details']['name'] ?? '—') }}
                            @if(in_array($b->meta['loc_state']['state'] ?? null, ['denied', 'off', 'unsupported', 'prompt'], true))<br><span style="font-size:12px">📍 {{ \Illuminate\Support\Str::before((string) $b->locationStateLabel(), ' · ') }}</span>@endif
                            @if($b->status->isTracked() && isset($pingAges[$b->id]))
                                <span class="ping-chip" data-ping-age="{{ $pingAges[$b->id] }}">…</span>
                            @endif
                        </div>

                        <div class="actions">
                            {{-- Allocation controls for unallocated jobs --}}
                            @if($status === \App\Enums\BookingStatus::Pending)
                                @if($b->vehicleType?->affects_rotation)
                                    <form method="POST" action="{{ route('despatch.auto-allocate', $b) }}">
                                        @csrf
                                        <button class="btn-xs gold" type="submit">Auto (rotation)</button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route('despatch.allocate', $b) }}" style="display:flex;gap:4px">
                                    @csrf
                                    <select name="driver_id" class="inline-select" required>
                                        <option value="">Driver…</option>
                                        @foreach($drivers as $d)
                                            @php
                                                $reg = $d->driverProfile?->defaultVehicle?->registration;
                                                $label = $d->driverProfile?->callsign ?: $d->name;
                                            @endphp
                                            <option value="{{ $d->id }}">{{ $label }}@if($reg) ({{ $reg }})@endif</option>
                                        @endforeach
                                    </select>
                                    <button class="btn-xs" type="submit">Assign</button>
                                </form>
                            @endif

                            {{-- Step-by-step status transition buttons --}}
                            @foreach($b->status->nextStatuses() as $next)
                                @continue($next === \App\Enums\BookingStatus::Allocated && $status === \App\Enums\BookingStatus::Pending)
                                @continue(in_array($next, [\App\Enums\BookingStatus::Complete, \App\Enums\BookingStatus::Cancelled, \App\Enums\BookingStatus::NoShow], true))
                                <form method="POST" action="{{ route('despatch.status', $b) }}">
                                    @csrf
                                    <input type="hidden" name="status" value="{{ $next->value }}">
                                    <button class="btn-xs ghost" type="submit">{{ $next->label() }}</button>
                                </form>
                            @endforeach
                        </div>

                        {{-- One-tap close-out (admin): jump straight to done/no-show/cancelled --}}
                        @unless($b->status->isTerminal())
                            <div class="actions" style="margin-top:4px">
                                <form method="POST" action="{{ route('despatch.quick-status', $b) }}" onsubmit="return confirm('Mark {{ \App\Support\JsText::q($b->reference) }} completed?')">
                                    @csrf<input type="hidden" name="status" value="complete">
                                    <button class="btn-xs" style="background:#1f7a44;color:#fff" type="submit">✓ Completed</button>
                                </form>
                                <form method="POST" action="{{ route('despatch.quick-status', $b) }}" onsubmit="return confirm('Mark {{ \App\Support\JsText::q($b->reference) }} as no-show?')">
                                    @csrf<input type="hidden" name="status" value="no_show">
                                    <button class="btn-xs ghost" type="submit">No-show</button>
                                </form>
                                <form method="POST" action="{{ route('despatch.quick-status', $b) }}" onsubmit="return confirm('Cancel {{ \App\Support\JsText::q($b->reference) }}?')">
                                    @csrf<input type="hidden" name="status" value="cancelled">
                                    <button class="btn-xs ghost" style="color:#b32020" type="submit">Cancel</button>
                                </form>
                            </div>

                            {{-- Admin override: fix a wrong tap (wind the status back to any
                                 step) and re-tie/un-tie the driver at any stage. --}}
                            <details style="margin-top:6px">
                                <summary class="muted" style="font-size:11px;cursor:pointer">⚙ Fix status / driver</summary>
                                <div class="actions" style="margin-top:6px">
                                    <form method="POST" action="{{ route('despatch.quick-status', $b) }}" style="display:flex;gap:4px"
                                          onsubmit="return confirm('Override {{ \App\Support\JsText::q($b->reference) }} to the selected status?')">
                                        @csrf
                                        <select name="status" class="inline-select">
                                            @foreach($statuses as $s)
                                                <option value="{{ $s->value }}" @selected($s === $b->status)>{{ $s->label() }}</option>
                                            @endforeach
                                        </select>
                                        <button class="btn-xs ghost" type="submit">Set status</button>
                                    </form>
                                </div>
                                <div class="actions" style="margin-top:4px">
                                    <form method="POST" action="{{ route('despatch.reassign', $b) }}" style="display:flex;gap:4px">
                                        @csrf
                                        <select name="driver_id" class="inline-select">
                                            <option value="">— no driver —</option>
                                            @foreach($drivers as $d)
                                                <option value="{{ $d->id }}" @selected($b->driver_id === $d->id)>{{ $d->driverProfile?->callsign ?: $d->name }}</option>
                                            @endforeach
                                        </select>
                                        <button class="btn-xs ghost" type="submit">Move driver</button>
                                    </form>
                                </div>
                                <p class="muted" style="font-size:11px;margin:4px 0 0">“— no driver —” unties the job and puts it back in Unallocated.</p>
                            </details>
                        @endunless
                    </div>
                @empty
                    <p class="muted" style="font-size:12px;margin:4px 0">—</p>
                @endforelse
            </div>
        @endforeach
    </div>

    <script src="{{ asset('js/cet-ops.js') }}?v=1" defer></script>
    @verbatim
    <script>
        // Live board: refetch this page every 60s and swap in the new columns,
        // so driver status changes appear without anyone pressing reload.
        // Skipped while a menu/field is in use or the tab is hidden, so it
        // never yanks a form out from under the operator.
        (function () {
            var board = document.getElementById('live-board');
            var stamp = document.getElementById('board-refreshed');
            if (!board) return;

            function busy() {
                var el = document.activeElement;
                return el && board.contains(el) && (el.tagName === 'SELECT' || el.tagName === 'INPUT' || el.tagName === 'BUTTON');
            }
            // Remember each job's status class so a change can animate (colour
            // sweep) instead of hard-swapping on refresh.
            function statusMap(root) {
                var map = {};
                root.querySelectorAll('.job-card .ref').forEach(function (a) {
                    var card = a.closest('.job-card');
                    var s = (card.className.match(/s-[a-z_]+/) || [''])[0];
                    map[a.textContent.trim()] = s;
                });
                return map;
            }
            function refresh() {
                if (document.hidden || busy()) return;
                var before = statusMap(board);
                fetch(window.location.href, { headers: { 'X-Requested-With': 'fetch' } })
                    .then(function (r) { return r.text(); })
                    .then(function (html) {
                        var doc = new DOMParser().parseFromString(html, 'text/html');
                        var fresh = doc.getElementById('live-board');
                        if (fresh) {
                            board.innerHTML = fresh.innerHTML;
                            board.querySelectorAll('.job-card .ref').forEach(function (a) {
                                var card = a.closest('.job-card');
                                var s = (card.className.match(/s-[a-z_]+/) || [''])[0];
                                var ref = a.textContent.trim();
                                if (before[ref] && before[ref] !== s) card.classList.add('flash');
                            });
                            if (stamp) {
                                var d = new Date();
                                stamp.textContent = 'Live — updated ' +
                                    ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2) + ':' + ('0' + d.getSeconds()).slice(-2);
                            }
                        }
                    }).catch(function () {});
            }
            setInterval(refresh, 60000);
        })();
    </script>
    @endverbatim
@endsection
