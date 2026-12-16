@extends('layouts.app')
@section('title', 'Bookings')

@section('content')
    <div class="list-head">
        <div>
            <h1 class="page-title" style="margin:0">Bookings</h1>
            @if(!empty($q))
                <p class="page-sub" style="margin:2px 0 0">Search results for “<strong>{{ $q }}</strong>” · {{ $bookings->total() }} found — <a href="{{ route('bookings.index') }}">clear</a></p>
            @else
                <p class="page-sub" style="margin:2px 0 0">
                    {{ $bookings->total() }} {{ Str::plural('journey', $bookings->total()) }}
                    @if(!empty($statusFilter))· <strong>{{ \App\Enums\BookingStatus::from($statusFilter)->label() }}</strong> only@else<span class="muted">· cancelled hidden</span>@endif
                </p>
            @endif
        </div>
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
            <form method="GET" action="{{ route('bookings.index') }}" role="search">
                <input type="search" name="q" value="{{ $q ?? '' }}" placeholder="🔍 Search ref, ETO, name, phone…"
                       style="width:240px;max-width:52vw;padding:9px 12px;border-radius:10px">
            </form>
            @if(auth()->user()->isAdmin() || auth()->user()->isCorporateClient())
                <a href="{{ route('bookings.create') }}" class="btn btn-primary" style="padding:9px 16px;white-space:nowrap">+ New</a>
            @endif
            @if(auth()->user()->isAdmin())
                <button type="button" id="bulk-toggle" class="btn btn-ghost" style="padding:9px 14px;white-space:nowrap" title="Select several to delete">☑ Select</button>
                <a href="{{ route('bookings.trash') }}" class="btn btn-ghost" style="padding:9px 14px;white-space:nowrap" title="Deleted bookings">🗑️ Trash</a>
            @endif
        </div>
    </div>

    {{-- Filter tabs give the list an order: upcoming soonest-first by default. --}}
    @php
        $tabs = ['upcoming' => 'Upcoming', 'today' => 'Today', 'past' => 'Past', 'all' => 'All'];
    @endphp
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
        <div class="bk-tabs">
            @foreach($tabs as $key => $label)
                <a href="{{ route('bookings.index', array_filter(['filter' => $key, 'q' => $q ?: null, 'status' => ($statusFilter ?? null) ?: null])) }}"
                   class="bk-tab {{ empty($month) && ($filter ?? 'upcoming') === $key ? 'active' : '' }}">{{ $label }}</a>
            @endforeach
        </div>
        @php $activeFilters = collect([$statusFilter ?? null, $driverName ?? null, request('from'), request('to')])->filter()->count(); @endphp
        <details class="bk-filters" @if($activeFilters) open @endif>
        <summary class="btn btn-ghost">⚙ Filters @if($activeFilters)<span class="bk-day-count">{{ $activeFilters }}</span>@endif</summary>
        <div class="bk-filters-body">
            {{-- Status filter: pending / completed / cancelled / … --}}
            <form method="GET" action="{{ route('bookings.index') }}" style="display:flex;align-items:center;gap:6px">
                @if(!empty($q))<input type="hidden" name="q" value="{{ $q }}">@endif
                @if(!empty($month))<input type="hidden" name="month" value="{{ $month->format('Y-m') }}">@else<input type="hidden" name="filter" value="{{ $filter ?? 'upcoming' }}">@endif
                @if(!empty($driverName))<input type="hidden" name="driver" value="{{ $driverName }}">@endif
                <label for="bk-status" class="muted" style="font-size:13px">Status</label>
                @php
                    // Common statuses first; the unlikely Cancelled / No-show sit at the bottom.
                    $statusOptions = collect(\App\Enums\BookingStatus::cases())
                        ->sortBy(fn ($s) => in_array($s->value, ['cancelled', 'no_show'], true) ? 1 : 0)
                        ->values();
                @endphp
                <select id="bk-status" name="status" onchange="this.form.submit()" style="width:auto">
                    <option value="">All active</option>
                    @foreach($statusOptions as $st)
                        <option value="{{ $st->value }}" @selected(($statusFilter ?? null) === $st->value)>{{ $st->label() }}</option>
                    @endforeach
                </select>
            </form>
            {{-- Driver: every job a driver has done or is booked on (past and future). --}}
            @php
                $driverOptions = \App\Models\User::query()
                    ->where('is_active', true)
                    ->where(fn ($u) => $u->where('role', 'driver')->orWhereHas('driverProfile'))
                    ->orderBy('name')->pluck('name')->unique()->values();
            @endphp
            <form method="GET" action="{{ route('bookings.index') }}" style="display:flex;align-items:center;gap:6px">
                @if(!empty($statusFilter))<input type="hidden" name="status" value="{{ $statusFilter }}">@endif
                @if(request('from'))<input type="hidden" name="from" value="{{ request('from') }}">@endif
                @if(request('to'))<input type="hidden" name="to" value="{{ request('to') }}">@endif
                <label for="bk-driver" class="muted" style="font-size:13px">Driver</label>
                <select id="bk-driver" name="driver" onchange="this.form.submit()" style="width:auto">
                    <option value="">All drivers</option>
                    @foreach($driverOptions as $dn)
                        <option value="{{ $dn }}" @selected(($driverName ?? '') === $dn)>{{ $dn }}</option>
                    @endforeach
                </select>
            </form>
            {{-- Date range: see every booking between two dates (for payroll / checks). --}}
            <form method="GET" action="{{ route('bookings.index') }}" style="display:flex;align-items:flex-end;gap:6px;flex-wrap:wrap">
                @if(!empty($q))<input type="hidden" name="q" value="{{ $q }}">@endif
                @if(!empty($statusFilter))<input type="hidden" name="status" value="{{ $statusFilter }}">@endif
                @if(!empty($driverName))<input type="hidden" name="driver" value="{{ $driverName }}">@endif
                <div>
                    <label for="bk-from" class="muted" style="font-size:13px;display:block">From</label>
                    <input id="bk-from" type="date" name="from" value="{{ request('from') }}" style="width:auto">
                </div>
                <div>
                    <label for="bk-to" class="muted" style="font-size:13px;display:block">To</label>
                    <input id="bk-to" type="date" name="to" value="{{ request('to') }}" style="width:auto">
                </div>
                <div>
                    <label for="bk-by" class="muted" style="font-size:13px;display:block">Dates by</label>
                    <select id="bk-by" name="by" style="width:auto">
                        <option value="pickup" @selected(request('by') !== 'created')>Pickup date</option>
                        <option value="created" @selected(request('by') === 'created')>Booked (came in)</option>
                    </select>
                </div>
                <button class="btn btn-primary" style="padding:7px 12px;font-size:13px">Apply</button>
            </form>
            @if(auth()->user()->isAdmin())
                @php $exportParams = array_filter(['from' => request('from'), 'to' => request('to'), 'by' => request('by'), 'month' => $month?->format('Y-m'), 'filter' => (empty($month) && ! request()->hasAny(['from', 'to'])) ? ($filter ?? null) : null, 'status' => $statusFilter ?: null, 'q' => $q ?: null]); @endphp
                <a href="{{ route('bookings.export', $exportParams) }}" class="btn btn-ghost" style="padding:8px 12px;font-size:13px;white-space:nowrap" title="Download this view as CSV">⬇ Export</a>
            @endif
        </div>
        </details>
        <script>
            // Filters sit open on a desk screen; on a phone they fold behind one button.
            (function () { var d = document.querySelector('.bk-filters'); if (d && window.matchMedia('(min-width: 721px)').matches) d.open = true; })();
        </script>
    </div>
    @if(request()->hasAny(['from', 'to']))
        @php
            $rf = request('from'); $rt = request('to');
            $byCreated = request('by') === 'created';
            $lens = $byCreated ? 'booked (came in)' : (request()->boolean('ran') ? 'completed' : 'with pickup');
            $payTag = request('payment') === 'paid' ? ' · paid' : (request('payment') === 'unpaid' ? ' · owing' : '');
        @endphp
        <p class="page-sub" style="margin:8px 0 0">Showing <strong>{{ $bookings->total() }}</strong> booking{{ $bookings->total() === 1 ? '' : 's' }} <strong>{{ $lens }}</strong> @if($rf && $rt)between <strong>{{ \Illuminate\Support\Carbon::parse($rf)->format('D d M Y') }}</strong> and <strong>{{ \Illuminate\Support\Carbon::parse($rt)->format('D d M Y') }}</strong>@elseif($rf)from <strong>{{ \Illuminate\Support\Carbon::parse($rf)->format('D d M Y') }}</strong> onwards @else up to <strong>{{ \Illuminate\Support\Carbon::parse($rt)->format('D d M Y') }}</strong>@endif{{ $payTag }} — <a href="{{ route('bookings.index') }}">clear range</a></p>
    @elseif(!empty($month))
        <p class="page-sub" style="margin:8px 0 0">Showing <strong>{{ $bookings->total() }}</strong> booking{{ $bookings->total() === 1 ? '' : 's' }} in <strong>{{ $month->format('F Y') }}</strong> — <a href="{{ route('bookings.index') }}">back to upcoming</a></p>
    @elseif(($filter ?? '') === 'booked-today')
        <p class="page-sub" style="margin:8px 0 0">Showing <strong>{{ $bookings->total() }}</strong> booking{{ $bookings->total() === 1 ? '' : 's' }} that came in <strong>today</strong> — <a href="{{ route('bookings.index') }}">back to upcoming</a></p>
    @endif

    @if(!empty($driverName))
        <p class="page-sub" style="margin:8px 0 0"><strong>{{ $bookings->total() }}</strong> booking{{ $bookings->total() === 1 ? '' : 's' }} for driver <strong>{{ $driverName }}</strong>@if(!empty($month)) in {{ $month->format('F Y') }}@endif — <a href="{{ route('bookings.index', ['month' => $month?->format('Y-m')]) }}">clear driver</a></p>
    @endif

    {{-- Needs attention: unallocated soon, flagged duplicate, or audit issue. --}}
    @if(!empty($attention) && $attention->isNotEmpty())
        <div class="card" style="border-left:4px solid #b32020;background:rgba(179,32,32,.05);margin:14px 0 0;padding:12px 14px">
            <strong>⚠ Needs attention <span class="muted">({{ $attention->count() }})</span></strong>
            <div style="margin-top:6px">
                @foreach($attention as $item)
                    @php $ab = $item['booking']; @endphp
                    <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;padding:6px 0;border-bottom:1px solid rgba(128,128,128,.12)">
                        <a href="{{ route('bookings.show', $ab) }}" class="mono">{{ $ab->reference }}</a>
                        <span style="flex:1;min-width:160px">{{ $ab->displayCustomerName() }} <span class="muted">· {{ $ab->pickup_at->format('D d M, H:i') }}@if($ab->airport?->code) · ✈ {{ $ab->airport->code }}@endif</span></span>
                        @foreach($item['reasons'] as $r)
                            @if($r === 'unallocated')<span class="badge" style="background:#b32020;color:#fff">Unallocated</span>
                            @elseif($r === 'duplicate')<a href="{{ route('bookings.show', $ab) }}#duplicate" class="badge" style="background:#8a5a00;color:#fff;text-decoration:none">⑂ dup?</a>
                            @elseif($r === 'audit')<span class="badge" style="background:#8a5a00;color:#fff">⚠ audit</span>@endif
                        @endforeach
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @if($bookings->isEmpty())
        <div class="card" style="text-align:center;padding:40px 20px">
            <div style="font-size:34px">🗓️</div>
            <p class="muted" style="margin:8px 0 0">No {{ ($filter ?? 'upcoming') === 'all' ? '' : ($filter ?? 'upcoming').' ' }}bookings{{ !empty($q) ? ' match your search' : '' }}.</p>
            @if(auth()->user()->isAdmin() || auth()->user()->isCorporateClient())
                <a href="{{ route('bookings.create') }}" class="btn btn-primary" style="margin-top:14px;padding:9px 18px">+ New booking</a>
            @endif
        </div>
    @else
        @php
            // A "came in" (created-date) view groups by the day the booking was
            // MADE and labels it "Booked …", so it reads 1st → end of month in the
            // order the jobs came in. Everything else groups by pickup date.
            $byCreated = request('by') === 'created' && request()->hasAny(['from', 'to']);
            $grouped = $bookings->getCollection()->groupBy(fn ($b) => ($byCreated ? $b->created_at : $b->pickup_at)->toDateString());
            $dayLabel = function ($dateStr) use ($byCreated) {
                $d = \Illuminate\Support\Carbon::parse($dateStr);
                $label = $d->isToday() ? 'Today' : ($d->isYesterday() ? 'Yesterday' : ($d->isTomorrow() ? 'Tomorrow' : $d->format('D d M Y')));
                return $byCreated ? 'Booked '.$label : $label;
            };
        @endphp

        <div class="bk-list">
            @foreach($grouped as $day => $dayBookings)
                <div class="bk-day">
                    @php $dayTakings = $dayBookings->sum(fn ($b) => $b->fareAmount() ?? 0); @endphp
                    <div class="bk-day-label">{{ $dayLabel($day) }} <span class="bk-day-count">{{ $dayBookings->count() }}</span>@if($dayTakings > 0 && (auth()->user()->isAdmin() || auth()->user()->isCorporateClient()))<span class="muted" style="font-weight:500;margin-left:6px">· £{{ number_format($dayTakings, 0) }}</span>@endif</div>

                    @foreach($dayBookings as $b)
                        <a href="{{ route('bookings.show', $b) }}" class="bk-card s-{{ $b->status->value }}" data-id="{{ $b->id }}" data-ref="{{ $b->reference }}">
                            <div class="bk-time">
                                <span class="t">{{ $b->pickup_at->format('H:i') }}</span>
                                @if($b->airport?->code)<span class="d">✈ {{ $b->airport->code }}</span>@endif
                            </div>

                            <div class="bk-main">
                                <div class="bk-name">
                                    {{ $b->displayCustomerName() }}
                                    <span class="bk-ref">{{ $b->reference }}</span>
                                    @if(!empty($b->meta['audit_issues']))
                                        <span title="Flagged by ETO audit — {{ implode('; ', $b->meta['audit_issues']) }}">⚠</span>
                                    @endif
                                    @if($b->vatInvoiceRequested())
                                        @if($b->vatSettled())
                                            <span class="badge" style="background:#1f7a44;color:#fff;font-size:10px" title="VAT invoice — VAT received">VAT ✓</span>
                                        @else
                                            <span class="badge" style="background:#8a5a00;color:#fff;font-size:10px" title="VAT invoice — VAT still outstanding">VAT ⏳</span>
                                        @endif
                                    @endif
                                    @if($b->looksDuplicated())
                                        <span title="Possible duplicate — tap to review &amp; merge" style="color:#b32020;font-weight:700;cursor:pointer"
                                              onclick="event.preventDefault();event.stopPropagation();window.location='{{ route('bookings.show', $b) }}#duplicate'">⑂ dup?</span>
                                    @endif
                                </div>
                                <div class="bk-route">{{ Str::limit($b->displayPickupAddress(), 26) }} @if($b->hasViaStops())<span class="arr" title="{{ count($b->viaStops()) }} stop(s): {{ implode(' · ', $b->viaStops()) }}">→ 🔀 →</span>@else<span class="arr">→</span>@endif {{ Str::limit($b->displayDropoffAddress(), 26) }}</div>
                                <div class="bk-tags">
                                    <span>{{ $b->displayVehicleType() }}</span>
                                    <span>·</span><span>{{ $b->passengerCount() }} pax</span>
                                    <span>·</span><span>{{ $b->driver?->name ?? 'Unassigned' }}</span>
                                    @if($b->payment_method)<span>·</span><span>{{ $b->payment_method->emoji() ?: $b->payment_method->label() }}</span>@endif
                                    @if(auth()->user()->isAdmin() && ! $b->status->isTerminal() && $b->leadTimeAt())
                                        <span>·</span><span title="Lead time — driver's alarm / alert time for this job{{ $b->leadTimeIsAuto() ? ' (auto estimate — tap to set the real alarm)' : ' (set by you)' }}">⏰ {{ $b->leadTimeAt()->format('H:i') }}@if($b->leadTimeIsAuto())<span class="muted">~</span>@endif</span>
                                    @endif
                                </div>
                            </div>

                            <div class="bk-side">
                                <span class="badge badge-{{ $b->statusKey() }}">{{ $b->statusLabel() }}</span>
                                @if($b->unpaidCardAmount())<span class="badge" style="background:#b32020;color:#fff;font-weight:800" title="Card job not paid yet: don't carry it out until it's paid">🛑 UNPAID £{{ number_format($b->unpaidCardAmount(), 0) }}</span>@endif
                                @if(app(\App\Services\CustomerRequests::class)->open($b))<span class="badge" style="background:#b32020;color:#fff;font-weight:800" title="Customer asked for a change or cancellation: open the booking">✏️ CUSTOMER REQUEST</span>@endif
                                @if($b->driverSettledByCustomer() && $b->driverPay() !== null)
                                    <span class="badge" style="background:#1f7a44;color:#fff" title="Cash job — the driver collected the cash from the customer, so the business owes nothing. Nothing to pay.">💷 Cash — settled with driver</span>
                                @elseif($b->driverFullyPaid())
                                    <span class="badge" style="background:#1f7a44;color:#fff" title="Card/account job — the business has paid the driver in full">💷 Driver paid</span>
                                @elseif(($b->driverPayRemaining() ?? 0) > 0)
                                    @if(auth()->user()->isAdmin())
                                        <span class="badge" style="background:#8a5a00;color:#fff;cursor:pointer" title="Tap to mark this job paid to the driver"
                                              onclick="event.preventDefault();event.stopPropagation();if(confirm('Mark £{{ \App\Support\JsText::q(number_format($b->driverPayRemaining(), 2)) }} paid to {{ addslashes($b->payrollDriverName()) }} for this job?'))document.getElementById('markpaid-{{ $b->id }}').submit();">💷 £{{ number_format($b->driverPayRemaining(), 0) }} owed · tap to pay</span>
                                    @else
                                        <span class="badge" style="background:#8a5a00;color:#fff" title="Owed to the driver">💷 £{{ number_format($b->driverPayRemaining(), 0) }} owed</span>
                                    @endif
                                @endif
                                @if(auth()->user()->isAdmin() && $b->driverWhatsAppLink())
                                    <span class="bk-edit" title="WhatsApp {{ $b->driver?->name ?? 'the driver' }}"
                                          onclick="event.preventDefault();event.stopPropagation();window.open('{{ $b->driverWhatsAppLink() }}','_blank','noopener')">💬 Driver</span>
                                @endif
                                @if(auth()->user()->isAdmin() && ! $b->status->isTerminal())
                                    <span class="bk-edit" title="Edit booking"
                                          onclick="event.preventDefault();event.stopPropagation();window.location='{{ route('bookings.edit', $b) }}'">✏️ Edit</span>
                                @endif
                            </div>
                        </a>
                        @if(auth()->user()->isAdmin() && ! $b->driverFullyPaid() && ($b->driverPayRemaining() ?? 0) > 0)
                            {{-- One-tap "mark driver paid" for this card (a form can't sit inside the
                                 card's own <a>, so it lives here and the badge submits it). --}}
                            <form id="markpaid-{{ $b->id }}" method="POST" action="{{ route('bookings.payroll', $b) }}" style="display:none">
                                @csrf
                                <input type="hidden" name="action" value="mark_paid">
                                <input type="hidden" name="from" value="bookings">
                            </form>
                        @endif
                    @endforeach
                </div>
            @endforeach
        </div>

        <div style="margin-top:14px">{{ $bookings->links() }}</div>
    @endif

    @if(auth()->user()->isAdmin())
        <style>
            body.bk-select .bk-card { cursor:pointer; }
            body.bk-select .bk-card::before { content:"○"; position:absolute; top:8px; right:10px; font-size:18px; color:#b9b8b2; }
            .bk-card { position:relative; }
            .bk-card.bk-sel { outline:2px solid var(--gold,#FBBA2A); outline-offset:-2px; background:rgba(251,186,42,.08); }
            body.bk-select .bk-card.bk-sel::before { content:"✓"; color:#0b0b0c; background:var(--gold,#FBBA2A); border-radius:50%; width:20px; height:20px; display:grid; place-items:center; top:8px; right:10px; font-weight:800; }
            #bulk-bar { position:fixed; left:0; right:0; bottom:0; z-index:50; background:#0b0b0c; color:#fff;
                display:none; align-items:center; gap:14px; padding:12px 18px; box-shadow:0 -8px 24px -12px rgba(0,0,0,.5); }
            #bulk-bar.on { display:flex; }
            #bulk-bar .cnt { font-weight:800; }
            #bulk-bar .spacer { flex:1; }
            #bulk-bar button { padding:9px 16px; border-radius:10px; border:0; font-weight:800; cursor:pointer; font-family:inherit; }
            #bulk-del { background:#b32020; color:#fff; }
            #bulk-cancel { background:rgba(255,255,255,.14); color:#fff; }
        </style>

        <form id="bulk-form" method="POST" action="{{ route('bookings.bulk') }}" style="display:none">
            @csrf
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="ids" id="bulk-ids">
        </form>

        <div id="bulk-bar">
            <span class="cnt" id="bulk-count">0 selected</span>
            <span class="spacer"></span>
            <button type="button" id="bulk-cancel">Cancel</button>
            <button type="button" id="bulk-del">🗑️ Delete selected</button>
        </div>

        <script>
            (function () {
                var selecting = false;
                var sel = new Set();
                var bar = document.getElementById('bulk-bar');
                var countEl = document.getElementById('bulk-count');
                var toggleBtn = document.getElementById('bulk-toggle');

                function refresh() {
                    countEl.textContent = sel.size + ' selected';
                    bar.classList.toggle('on', selecting && sel.size > 0);
                }
                function setMode(on) {
                    selecting = on;
                    document.body.classList.toggle('bk-select', on);
                    if (!on) { sel.forEach(function (id) { var c = card(id); if (c) c.classList.remove('bk-sel'); }); sel.clear(); }
                    if (toggleBtn) toggleBtn.classList.toggle('btn-primary', on);
                    refresh();
                }
                function card(id) { return document.querySelector('.bk-card[data-id="' + id + '"]'); }

                if (toggleBtn) toggleBtn.addEventListener('click', function () { setMode(!selecting); });

                document.querySelectorAll('.bk-card').forEach(function (c) {
                    c.addEventListener('click', function (e) {
                        if (!selecting) return;           // normal navigation when not selecting
                        e.preventDefault(); e.stopPropagation();
                        var id = c.dataset.id;
                        if (sel.has(id)) { sel.delete(id); c.classList.remove('bk-sel'); }
                        else { sel.add(id); c.classList.add('bk-sel'); }
                        refresh();
                    });
                });

                var cancel = document.getElementById('bulk-cancel');
                if (cancel) cancel.addEventListener('click', function () { setMode(false); });

                var del = document.getElementById('bulk-del');
                if (del) del.addEventListener('click', function () {
                    if (!sel.size) return;
                    if (!confirm('Delete ' + sel.size + ' booking(s)? They go to the Trash (recoverable). Google Calendar is not touched.')) return;
                    document.getElementById('bulk-ids').value = Array.from(sel).join(',');
                    document.getElementById('bulk-form').submit();
                });
            })();
        </script>
    @endif
@endsection
