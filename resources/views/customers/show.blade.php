@extends('layouts.app')
@section('title', $customer->name)

@section('content')
    <p class="page-sub"><a href="{{ route('customers.index') }}">← Customers</a></p>
    <h1 class="page-title">
        {{ $customer->name }}
        @if($customer->is_vip)<span class="badge" style="background:#FBBA2A;color:#0b0b0b">VIP</span>@endif
    </h1>
    <p class="page-sub">{{ $customer->phone ?? '—' }} @if($customer->email)· {{ $customer->email }}@endif</p>
    {{-- Business account + online login at a glance (27 Nov 2026). --}}
    @php
        $acct = $customer->corporate_account_id ? \App\Models\CorporateAccount::find($customer->corporate_account_id) : null;
        if (! $acct && filled($customer->email)) {
            $acct = \App\Models\CorporateContact::whereRaw('LOWER(email) = ?', [strtolower(trim($customer->email))])->first()?->corporateAccount
                ?? \App\Models\CorporateAccount::whereRaw('LOWER(billing_email) = ?', [strtolower(trim($customer->email))])->first();
        }
        $hasLogin = $customer->hasPassword();
    @endphp
    <p class="page-sub" style="margin-top:2px">
        🏢 Business account:
        @if($acct)
            <a href="{{ route('accounts.show', $acct) }}">{{ $acct->name }}</a>
            @if($acct->is_active)<span class="badge" style="background:#e7f6ec;color:#1f7a44">Active — can book on account</span>
            @else<span class="badge" style="background:#fbeaea;color:#b32020">Pending approval — can't book on account yet</span>@endif
        @else
            <span class="muted">none</span>
        @endif
        · 🔑 Online login: {!! $hasLogin ? '<strong>set</strong>' : '<span class="muted">not set — they can use “Forgot password” on My account</span>' !!}
    </p>

    @if(session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif

    @if($customer->phone)
        <form method="POST" action="{{ route('customers.office-call', $customer) }}" style="margin:0 0 12px">@csrf
            <button class="btn btn-light" style="padding:6px 12px;font-size:13px">📞 Call from office line</button>
            <span class="muted" style="font-size:12px;margin-left:6px">Your phone rings first; they see the office landline.</span>
        </form>
    @endif

    {{-- 💷 Account balance: credit we hold for them, or money they owe us (2 Dec 2026). --}}
    @php $bal = $customer->accountBalance(); $entries = rescue(fn () => $customer->balanceEntries()->limit(20)->get(), collect(), false); @endphp
    <details class="card" style="margin:0 0 14px;{{ $bal < 0 ? 'border-left:4px solid #b32020' : ($bal > 0 ? 'border-left:4px solid #1f7a44' : '') }}" {{ $bal != 0 ? 'open' : '' }}>
        <summary style="cursor:pointer;font-weight:700">💷 Account balance:
            @if($bal > 0)<span style="color:#1f7a44">£{{ number_format($bal, 2) }} in credit</span>
            @elseif($bal < 0)<span style="color:#b32020">owes £{{ number_format(-$bal, 2) }}</span>
            @else<span class="muted">£0.00</span>@endif
        </summary>
        <p class="hint" style="margin:8px 0">Credit is money we hold for them (e.g. a cancelled job kept as credit, or paid ahead). Owes is money they still owe us (e.g. a soiling charge). It shows on every booking they make.</p>
        <form method="POST" action="{{ route('customers.account.store', $customer) }}" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end">
            @csrf
            <div class="field" style="margin:0"><label style="font-size:12px">Type</label>
                <select name="type"><option value="credit">Add credit (we hold it for them)</option><option value="owes">They owe us</option></select></div>
            <div class="field" style="margin:0"><label style="font-size:12px">Amount (£)</label>
                <input name="amount" type="number" step="0.01" min="0.01" required style="width:110px"></div>
            <div class="field" style="margin:0;flex:1;min-width:180px"><label style="font-size:12px">Reason</label>
                <input name="reason" required placeholder="e.g. Paid to hold May holiday price / Soiling charge 14 Nov"></div>
            <button class="btn btn-light">Save</button>
        </form>
        @if($entries->isNotEmpty())
            <table class="table" style="margin-top:12px;font-size:13px">
                <thead><tr><th>Date</th><th>Reason</th><th style="text-align:right">Amount</th><th></th></tr></thead>
                <tbody>
                @foreach($entries as $e)
                    <tr>
                        <td style="white-space:nowrap">{{ $e->created_at->timezone(config('app.timezone'))->format('j M Y') }}</td>
                        <td>{{ $e->reason }}@if($e->booking) · <a href="{{ route('bookings.show', $e->booking) }}">{{ $e->booking->reference }}</a>@endif</td>
                        <td style="text-align:right;font-variant-numeric:tabular-nums;color:{{ $e->amount < 0 ? '#b32020' : '#1f7a44' }}">{{ $e->amount < 0 ? '−' : '+' }}£{{ number_format(abs((float) $e->amount), 2) }}</td>
                        <td>@if(auth()->user()->isSuperAdmin())<form method="POST" action="{{ route('customers.account.destroy', [$customer, $e]) }}" onsubmit="return confirm('Remove this account line?')">@csrf @method('DELETE')<button class="btn btn-ghost" style="padding:2px 8px;font-size:12px">✕</button></form>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </details>

    @include('customers._facts', ['customer' => $customer])

    {{-- Headline stats + quick actions --}}
    <div class="grid grid-3" style="margin-bottom:16px">
        <div class="stat"><div class="n">{{ $tripCount }}</div><div class="l">Trips</div></div>
        <div class="stat"><div class="n">£{{ number_format($lifetimeValue, 0) }}</div><div class="l">Lifetime value</div></div>
        <div class="stat">
            <div class="n" style="font-size:15px;padding-top:8px">
                <a href="{{ route('bookings.create', ['customer' => $customer->id]) }}" class="btn btn-primary" style="padding:9px 14px">＋ New booking</a>
            </div>
            <div class="l">Re-book this customer</div>
        </div>
    </div>

    {{-- Confirm this customer's jobs: copy-ready summary + confirmation email --}}
    <div class="card" style="margin-bottom:16px">
        <div style="display:flex;justify-content:space-between;align-items:baseline;gap:10px;flex-wrap:wrap">
            <h2 style="margin:0">Confirm bookings</h2>
            <span class="muted" style="font-size:13px">
                @if($confirmCount)
                    {{ $confirmCount }} {{ \Illuminate\Support\Str::plural('job', $confirmCount) }} — upcoming first
                @else
                    No upcoming jobs
                @endif
            </span>
        </div>
        <p class="page-sub" style="margin-top:4px">A copy-ready summary of {{ $customer->name }}'s jobs, plus a confirmation email to check the details are right. Nothing is sent — you copy it and send it yourself.</p>

        <div class="grid grid-2" style="gap:16px">
            <div>
                <label style="font-weight:600;font-size:13px;display:block;margin-bottom:6px">Job summary (for you)</label>
                <textarea id="cet-summary" readonly rows="10" style="width:100%;font-family:ui-monospace,Menlo,Consolas,monospace;font-size:12px;line-height:1.5;white-space:pre">{{ $jobSummary }}</textarea>
                <button type="button" class="btn btn-dark" style="margin-top:8px;padding:8px 16px" data-copy="#cet-summary">Copy summary</button>
            </div>
            <div>
                <label style="font-weight:600;font-size:13px;display:block;margin-bottom:6px">Confirmation email (for {{ $customer->name }})</label>
                <input id="cet-email-subject" readonly value="{{ $emailSubject }}" style="width:100%;font-size:13px;margin-bottom:6px">
                <textarea id="cet-email-body" readonly rows="9" style="width:100%;font-size:13px;line-height:1.5;white-space:pre-wrap">{{ $emailBody }}</textarea>
                <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
                    <button type="button" class="btn btn-dark" style="padding:8px 16px" data-copy="#cet-email-body">Copy email</button>
                    <a class="btn btn-primary" style="padding:8px 16px"
                       href="mailto:{{ $customer->email }}?subject={{ rawurlencode($emailSubject) }}&body={{ rawurlencode($emailBody) }}">
                        Open in email app
                    </a>
                </div>
                @unless($customer->email)
                    <p class="muted" style="font-size:12px;margin-top:6px">No email on file — add one above to use "Open in email app".</p>
                @endunless
            </div>
        </div>
    </div>

    <div class="grid grid-2">
        {{-- Details / edit --}}
        <div class="card">
            <h2>Details</h2>
            <form method="POST" action="{{ route('customers.update', $customer) }}">
                @csrf @method('PUT')
                <div class="field">
                    <label for="name">Full name</label>
                    <input id="name" name="name" value="{{ old('name', $customer->name) }}" required>
                </div>
                <div class="grid grid-2">
                    <div class="field">
                        <label for="phone">Phone</label>
                        <input id="phone" name="phone" value="{{ old('phone', $customer->phone) }}">
                    </div>
                    <div class="field">
                        <label for="email">Email</label>
                        <input id="email" type="email" name="email" value="{{ old('email', $customer->email) }}">
                    </div>
                </div>
                <div class="checkbox-row" style="margin-bottom:10px">
                    <input id="is_vip" type="checkbox" name="is_vip" value="1" {{ old('is_vip', $customer->is_vip) ? 'checked' : '' }}>
                    <label for="is_vip">VIP — flag for priority handling</label>
                </div>
                <div class="checkbox-row" style="margin-bottom:12px">
                    <input id="marketing_consent" type="checkbox" name="marketing_consent" value="1" {{ old('marketing_consent', $customer->marketing_consent) ? 'checked' : '' }}>
                    <label for="marketing_consent">Consents to marketing messages</label>
                </div>
                <div class="field">
                    <label for="notes">Notes</label>
                    <textarea id="notes" name="notes" placeholder="Preferences, access notes, anything worth remembering">{{ old('notes', $customer->notes) }}</textarea>
                </div>
                <button class="btn btn-primary">Save</button>
            </form>
            <form method="POST" action="{{ route('customers.destroy', $customer) }}" style="margin-top:12px" onsubmit="return confirm('Remove “{{ \App\Support\JsText::q($customer->name) }}” from the directory? Their bookings are kept and this can be undone.')">
                @csrf @method('DELETE')
                <button class="btn btn-ghost" style="color:#b32020;padding:6px 12px;font-size:13px">Remove customer (junk / not a person)</button>
            </form>
        </div>

        {{-- Saved addresses --}}
        <div class="card">
            <h2>Saved addresses</h2>
            @forelse($customer->addresses as $addr)
                <div style="display:flex;justify-content:space-between;gap:10px;align-items:baseline;padding:8px 0;border-bottom:1px solid rgba(128,128,128,.12)">
                    <div>
                        <strong style="font-size:13px">{{ $addr->label }}</strong>
                        <div class="muted" style="font-size:13px">{{ $addr->address }}@if($addr->postcode) · {{ $addr->postcode }}@endif</div>
                    </div>
                    <form method="POST" action="{{ route('customers.addresses.destroy', [$customer, $addr]) }}" onsubmit="return confirm('Remove this address?')">
                        @csrf @method('DELETE')
                        <button class="btn btn-ghost" style="padding:3px 10px;font-size:12px">Remove</button>
                    </form>
                </div>
            @empty
                <p class="muted">No saved addresses yet.</p>
            @endforelse

            <form method="POST" action="{{ route('customers.addresses.store', $customer) }}" style="margin-top:12px">
                @csrf
                <div class="grid grid-2">
                    <div class="field"><label for="label">Label</label><input id="label" name="label" placeholder="Home / Work" required></div>
                    <div class="field"><label for="postcode">Postcode</label><input id="postcode" name="postcode" placeholder="S20 1AA"></div>
                </div>
                <div class="field">
                    <label for="address">Address</label>
                    <input id="address" name="address" data-places autocomplete="off" placeholder="Start typing…" required>
                </div>
                <button class="btn btn-dark" style="padding:8px 16px">Add address</button>
            </form>
        </div>
    </div>

    {{-- Booking history --}}
    <div class="card">
        <h2>Trip history</h2>
        @if($bookings->isEmpty())
            <p class="muted mb-0">No trips yet.</p>
        @else
            <table>
                <thead><tr><th>Ref</th><th>Pickup</th><th>Route</th><th>Vehicle</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach($bookings as $b)
                        <tr>
                            <td><a href="{{ route('bookings.show', $b) }}" class="mono">{{ $b->reference }}</a></td>
                            <td>{{ $b->pickup_at->format('d M Y, H:i') }}</td>
                            <td style="font-size:13px">{{ \Illuminate\Support\Str::limit($b->pickup_address, 20) }} → {{ \Illuminate\Support\Str::limit($b->destination_address, 20) }}</td>
                            <td>{{ $b->vehicleType?->name }}</td>
                            <td><span class="badge badge-{{ $b->status->value }}">{{ $b->status->label() }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    {{-- Jobs this person booked for colleagues/family, filed under the passenger (11 Dec 2026). --}}
    @if(($bookedForOthers ?? collect())->isNotEmpty())
        <div class="card">
            <h2>Booked for others <span class="muted" style="font-size:14px;font-weight:400">({{ $bookedForOthers->count() }})</span></h2>
            <p class="hint" style="margin:0 0 8px">Jobs {{ $customer->name }} booked for someone else. They're filed under the passenger.</p>
            <table>
                <thead><tr><th>Ref</th><th>Pickup</th><th>Passenger</th><th>Route</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach($bookedForOthers as $b)
                        <tr>
                            <td><a href="{{ route('bookings.show', $b) }}" class="mono">{{ $b->reference }}</a></td>
                            <td>{{ $b->pickup_at?->format('d M Y, H:i') }}</td>
                            <td>{{ $b->displayName() }}</td>
                            <td style="font-size:13px">{{ \Illuminate\Support\Str::limit($b->pickup_address, 20) }} → {{ \Illuminate\Support\Str::limit($b->destination_address, 20) }}</td>
                            <td><span class="badge badge-{{ $b->status->value }}">{{ $b->status->label() }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <script>
        window.CET_MAPS_KEY = "{{ \App\Models\Setting::mapsKey() }}";
        window.CET_PLACES_URL = "{{ route('places.autocomplete') }}";
        window.CET_ADDRESSES_URL = "{{ route('places.addresses') }}";
        window.CET_RESOLVE_URL = "{{ route('places.resolve') }}";

        // Copy-to-clipboard for the summary / confirmation email.
        document.querySelectorAll('[data-copy]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var el = document.querySelector(btn.getAttribute('data-copy'));
                if (!el) return;
                var text = el.value;
                var done = function () {
                    var label = btn.textContent;
                    btn.textContent = 'Copied ✓';
                    setTimeout(function () { btn.textContent = label; }, 1500);
                };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(done, function () {
                        el.select(); document.execCommand('copy'); done();
                    });
                } else {
                    el.select(); document.execCommand('copy'); done();
                }
            });
        });
    </script>
    <script src="{{ asset('js/cet-forms.js') }}?v=39"></script>
@endsection
