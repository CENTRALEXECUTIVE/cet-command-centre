@extends('layouts.app')
@section('title', $account->name)

@section('content')
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap">
        <div>
            <h1 class="page-title" style="margin-bottom:2px">{{ $account->name }}</h1>
            <p class="page-sub" style="margin-top:0">
                Account&nbsp;no. <strong>{{ $account->account_code }}</strong>
                @if($account->is_active)
                    · <span class="badge" style="background:#e7f6ec;color:#1f7a44">Active</span>
                @else
                    · <span class="badge" style="background:#fbeaea;color:#b32020">Pending approval</span>
                @endif
            </p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            @if($account->is_active)
                <form method="POST" action="{{ route('accounts.welcome', $account) }}" onsubmit="return confirm('Email the welcome pack (account number, how to book on account, billing, terms) to the main contact?')">
                    @csrf<button class="btn btn-primary" style="padding:8px 14px">📧 Send welcome email</button>
                </form>
                <a href="{{ route('accounts.welcome-preview', $account) }}" target="_blank" rel="noopener" class="btn btn-light" style="padding:8px 14px">👁 Preview email</a>
                <form method="POST" action="{{ route('accounts.suspend', $account) }}" onsubmit="return confirm('Suspend {{ addslashes($account->name) }}? Book on account will switch off.')">
                    @csrf<button class="btn btn-ghost" style="padding:8px 14px">Suspend</button>
                </form>
            @else
                <form method="POST" action="{{ route('accounts.approve', $account) }}" onsubmit="return confirm('Approve {{ addslashes($account->name) }}? Book on account switches on and the main contact gets the welcome email.')">
                    @csrf<button class="btn btn-primary" style="padding:8px 14px">✅ Approve account</button>
                </form>
            @endif
            <a href="{{ route('accounts.index') }}" class="btn btn-ghost" style="padding:8px 14px">← All accounts</a>
        </div>
    </div>
    @if(session('status'))<div class="card" style="background:#e7f6ec;color:#1f5f3a;margin:10px 0">{{ session('status') }}</div>@endif

    <div class="card" style="margin-bottom:14px">
        <table>
            <tbody>
                <tr><th style="text-align:left;width:180px">Company number</th><td>{{ $account->company_number ?: '—' }}</td></tr>
                <tr><th style="text-align:left">VAT number</th><td>{{ $account->vat_number ?: '—' }}</td></tr>
                <tr><th style="text-align:left">Billing email</th><td>{{ $account->billing_email ?: '—' }}</td></tr>
                <tr><th style="text-align:left">Phone</th><td>{{ $account->phone ?: '—' }}</td></tr>
                <tr><th style="text-align:left">Billing address</th><td>{!! $account->billing_address ? nl2br(e($account->billing_address)) : '—' !!}</td></tr>
                <tr><th style="text-align:left">Payment terms</th><td>{{ $account->payment_terms_days }} days · invoiced monthly</td></tr>
                <tr><th style="text-align:left">Cost code required</th><td>{{ $account->cost_code_required ? 'Yes' : 'No' }}</td></tr>
                <tr><th style="text-align:left">Invoices unpaid</th><td>£{{ number_format($owed, 2) }}@if($overdue > 0) · <strong style="color:#b32020">£{{ number_format($overdue, 2) }} overdue</strong>@endif</td></tr>
                <tr><th style="text-align:left">Lifetime value</th><td>£{{ number_format($lifetimeValue, 2) }}</td></tr>
            </tbody>
        </table>
        @if($account->notes)
            <p class="muted" style="margin:12px 0 0;font-size:13px">{!! nl2br(e($account->notes)) !!}</p>
        @endif
        <div style="margin-top:14px;display:flex;gap:10px;flex-wrap:wrap">
            <a href="{{ route('reports.business', $account) }}" class="btn btn-ghost" style="padding:8px 14px">📊 Account report</a>
            <a href="{{ route('invoices.index') }}" class="btn btn-ghost" style="padding:8px 14px">🧾 Invoices</a>
        </div>
        <details style="margin-top:14px" @if($errors->any() && ! old('email')) open @endif>
            <summary style="cursor:pointer;font-weight:600">✏️ Edit details</summary>
            <form method="POST" action="{{ route('accounts.update', $account) }}" style="margin-top:10px">
                @csrf @method('PUT')
                @include('admin.accounts._fields', ['account' => $account])
                <button class="btn btn-primary" style="padding:8px 14px">Save details</button>
            </form>
        </details>
    </div>

    <div class="card" style="margin-bottom:14px">
        <h2 style="margin:0 0 10px;font-size:17px">Authorised contacts</h2>
        @if($account->contacts->isEmpty())
            <p class="muted mb-0">No contacts on this account.</p>
        @else
            <table>
                <thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>Role</th><th>Online login</th><th></th></tr></thead>
                <tbody>
                    @foreach($account->contacts->sortByDesc('is_primary') as $c)
                        <tr>
                            <td>{{ $c->name }}@if($c->is_primary)<span class="badge" style="background:#FBBA2A;color:#0b0b0b;margin-left:6px">Primary</span>@endif</td>
                            <td class="muted" style="font-size:13px">{{ $c->email ?: '—' }}</td>
                            <td class="muted" style="font-size:13px">{{ $c->phone ?: '—' }}</td>
                            <td class="muted" style="font-size:13px">{{ $c->job_title ?: '—' }}</td>
                            @php $cust = filled($c->email) ? \App\Models\Customer::whereRaw('LOWER(email) = ?', [strtolower(trim($c->email))])->first() : null; @endphp
                            <td style="font-size:13px">
                                @if($cust && $cust->hasPassword())
                                    ✅ Can sign in
                                @else
                                    <span class="muted">Not yet — “Forgot password” on My account</span>
                                @endif
                            </td>
                            <td class="right">
                                <form method="POST" action="{{ route('accounts.contacts.destroy', [$account, $c]) }}" onsubmit="return confirm('Remove {{ addslashes($c->name) }}? They can no longer book on this account.')">
                                    @csrf @method('DELETE')<button class="btn btn-ghost" style="padding:4px 10px;font-size:12px">Remove</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        <details style="margin-top:12px" @if(old('email')) open @endif>
            <summary style="cursor:pointer;font-weight:600">＋ Add a booker</summary>
            <form method="POST" action="{{ route('accounts.contacts.store', $account) }}" class="grid grid-2" style="margin-top:10px">
                @csrf
                <div class="field"><label>Name <span class="req">*</span></label><input name="name" required value="{{ old('name') }}"></div>
                <div class="field"><label>Email <span class="req">*</span></label><input name="email" type="email" required value="{{ old('email') }}">@error('email')<div class="error">{{ $message }}</div>@enderror</div>
                <div class="field"><label>Mobile</label><input name="phone" value="{{ old('phone') }}"></div>
                <div class="field"><label>Job title</label><input name="job_title" value="{{ old('job_title') }}"></div>
                <div><button class="btn btn-primary" style="padding:8px 14px">Add booker</button>
                    <span class="muted" style="font-size:12px;margin-left:8px">Their email unlocks “Account” when they book online. Nobody is emailed.</span></div>
            </form>
        </details>
    </div>

    <div class="card">
        <h2 style="margin:0 0 10px;font-size:17px">Recent bookings <span class="muted" style="font-weight:400;font-size:13px">({{ $bookings->count() }})</span></h2>
        @if($bookings->isEmpty())
            <p class="muted mb-0">No bookings on this account yet.</p>
        @else
            <table>
                <thead><tr><th>Date</th><th>Journey</th><th>Booker</th><th>Payment</th><th>Fare</th><th></th></tr></thead>
                <tbody>
                    @foreach($bookings as $b)
                        <tr>
                            <td class="muted" style="font-size:13px">{{ $b->pickup_at?->format('d M Y · H:i') ?? '—' }}</td>
                            <td style="font-size:13px">{{ \Illuminate\Support\Str::limit($b->pickup_address, 22) }} → {{ \Illuminate\Support\Str::limit($b->destination_address, 22) }}</td>
                            <td class="muted" style="font-size:13px">{{ $b->customer?->name ?? '—' }}</td>
                            <td style="font-size:13px">{{ $b->payment_method?->label() ?? '—' }}</td>
                            <td style="font-size:13px">{{ $b->quoted_price ? '£'.number_format((float) $b->quoted_price, 2) : '—' }}</td>
                            <td class="right"><a href="{{ route('bookings.show', $b) }}" style="font-size:13px">View →</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
