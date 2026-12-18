<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>My bookings · Central Executive Transfers</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><rect width='100' height='100' rx='22' fill='%230b0b0c'/><text x='50' y='72' font-size='64' text-anchor='middle' fill='%23FBBA2A' font-family='Georgia,serif' font-weight='bold'>C</text></svg>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    @include('widget.partials.account-styles')
</head>
<body>
    <div class="cet-widget" id="cet-widget">
        <div class="cet-hero">
            <div class="cet-top">
                <div class="cet-brand"><span class="cet-mark">C</span><span class="name">CENTRAL <span>EXECUTIVE</span> TRANSFERS</span></div>
                @if($verified)
                    <form action="{{ route('widget.account.logout') }}" method="POST" style="margin:0">@csrf<button class="cet-logout">Log out</button></form>
                @endif
            </div>
            <h1>{{ $verified ? 'My bookings' : 'Manage my bookings' }}</h1>
            <p>{{ $verified ? 'Your upcoming and recent journeys.' : 'Sign in or use a booking reference.' }}</p>
        </div>

        <div class="cet-body">
            @if(session('account_status'))<div class="cet-alert cet-ok">{{ session('account_status') }}</div>@endif
            @if(session('account_error'))<div class="cet-alert cet-bad">{{ session('account_error') }}</div>@endif

            @unless($verified)
                @if($passwordLogin)
                    <div class="cet-tabs" role="tablist">
                        <button type="button" id="tab-signin" class="on" onclick="cetTab('signin')">Sign in</button>
                        <button type="button" id="tab-ref" onclick="cetTab('ref')">Use a booking reference</button>
                    </div>

                    {{-- Email + password sign-in --}}
                    <div id="pane-signin">
                        <form action="{{ route('widget.account.login') }}" method="POST" autocomplete="on">
                            @csrf
                            <div class="cet-field"><label for="l-email">Email</label>
                                <input id="l-email" name="email" type="email" required value="{{ old('login_email') }}" placeholder="you@email.com"></div>
                            <div class="cet-field"><label for="l-pass">Password</label>
                                <input id="l-pass" name="password" type="password" required placeholder="Your password"></div>
                            <button class="cet-btn" type="submit">Sign in</button>
                            <a class="cet-link cet-forgot" href="{{ route('widget.account.forgot') }}" target="_top">Forgot password?</a>
                        </form>
                        <p class="cet-foot">New here? <a href="{{ route('widget.open-account') }}" target="_top">Create an account →</a></p>
                    </div>
                @endif

                {{-- Booking reference + contact (works with no password) --}}
                <div id="pane-ref" @if($passwordLogin) style="display:none" @endif>
                    <p class="cet-muted" style="margin:0 0 12px">Enter a booking reference and the phone number or email on it.</p>
                    <form action="{{ route('widget.account.verify') }}" method="POST" autocomplete="off">
                        @csrf
                        <div class="cet-field"><label for="a-ref">Booking reference</label>
                            <input id="a-ref" name="reference" required placeholder="e.g. CET-XXXXXX or your ETO ref"></div>
                        <div class="cet-field"><label for="a-contact">Phone or email on the booking</label>
                            <input id="a-contact" name="contact" required placeholder="07… or you@email.com"></div>
                        <button class="cet-btn" type="submit">View my bookings</button>
                    </form>
                    <p class="cet-foot">Don't have a reference? <a href="{{ route('widget.book') }}" target="_top">Make a booking →</a></p>
                </div>
            @else
                @if($bizAccount)
                    <div class="cet-job" style="border-color:#f0e2b8;background:#faf7ef">
                        <div class="cet-row"><h3>🏢 {{ $bizAccount->name }}</h3><span class="cet-badge">Account {{ $bizAccount->account_code }}</span></div>
                        <div class="cet-muted">Book online, sign in and choose <strong>Account</strong> at payment: no card needed. One VAT invoice a month, payment within {{ $bizAccount->payment_terms_days }} days.@if($owed > 0) <strong>Unpaid invoices: £{{ number_format($owed, 2) }}</strong>@endif</div>
                        <div class="cet-muted" style="margin-top:6px;font-size:13px">
                            <a href="{{ config('cet.links.terms') }}" target="_blank" rel="noopener">Terms and conditions</a> ·
                            <a href="{{ config('cet.links.cancellation') }}" target="_blank" rel="noopener">Cancellation policy</a>
                        </div>
                        @if($invoices->isNotEmpty())
                            <details style="margin-top:10px">
                                <summary style="cursor:pointer;font-weight:600">🧾 Invoices ({{ $invoices->count() }})</summary>
                                @foreach($invoices as $inv)
                                    @php $late = $inv->isOverdue(); @endphp
                                    <div class="cet-row" style="margin-top:8px;font-size:14px">
                                        <span><a href="{{ route('widget.account.invoice', $inv) }}" target="_blank" rel="noopener">{{ $inv->invoice_number }}</a> · {{ $inv->period_start?->format('M Y') }} · £{{ number_format((float) $inv->total, 2) }}</span>
                                        <span class="cet-badge">{{ $inv->status === 'paid' ? 'Paid' : ($late ? 'Overdue' : 'Due '.$inv->due_at?->format('j M')) }}</span>
                                    </div>
                                @endforeach
                            </details>
                        @endif
                    </div>
                @endif
                @forelse($bookings as $b)
                    @php $upcoming = $b->pickup_at && $b->pickup_at->isFuture() && ! $b->status->isTerminal(); @endphp
                    <div class="cet-job">
                        <div class="cet-row">
                            <h3>{{ $b->pickup_at?->format('D d M Y · H:i') }}</h3>
                            <span class="cet-badge">{{ $b->status->label() }}</span>
                        </div>
                        <div class="cet-muted">{{ \Illuminate\Support\Str::limit($b->pickup_address, 34) }} → {{ \Illuminate\Support\Str::limit($b->destination_address, 34) }}</div>
                        <div class="cet-muted" style="margin-top:4px">
                            {{ $b->vehicleType?->name }}
                            @if($b->fareAmount()) · £{{ number_format($b->fareAmount(), 2) }}@endif
                            @if($b->driverPublicName()) · Driver: {{ $b->driverPublicName() }}@endif
                            · Ref {{ $b->reference }}
                        </div>
                        @php
                            $pm = $b->payment_method?->value;
                            $due = $pm === 'card' ? $b->transactionsAmountDue() : null;
                            $payLabel = match (true) {
                                $b->status->value === 'cancelled' => null,
                                $pm === 'account' && $b->payment_status === 'paid' => '🏢 On account · paid',
                                $pm === 'account' && $b->payment_status === 'invoiced' => '🏢 On account · invoiced',
                                $pm === 'account' => '🏢 On account · on next month’s invoice',
                                $pm === 'card' && $due === null => '💳 Card',
                                $pm === 'card' && $due > 0.009 => '💳 Card · £'.number_format($due, 2).' to pay',
                                $pm === 'card' => '✅ Paid by card',
                                $pm === 'cash' => '💷 Cash to the driver',
                                default => null,
                            };
                        @endphp
                        @if($payLabel)<div class="cet-muted" style="margin-top:4px;font-size:13px">{{ $payLabel }}</div>@endif

                        @if($upcoming)
                            <a href="{{ route('widget.account.edit', $b) }}" class="cet-btn" style="display:block;text-align:center;text-decoration:none;margin-top:12px;font-size:14px;padding:11px">✏️ Edit this booking</a>
                            <details class="cet-manage">
                                <summary>Cancel, or send the office a message</summary>
                                <form action="{{ route('widget.account.request', $b) }}" method="POST" style="margin-top:10px">
                                    @csrf
                                    <div class="cet-field">
                                        <label>What do you need?</label>
                                        <select name="type">
                                            <option value="change">Request a change</option>
                                            <option value="cancel">Request cancellation</option>
                                        </select>
                                    </div>
                                    <div class="cet-field">
                                        <label>Details (optional)</label>
                                        <textarea name="message" rows="2" placeholder="e.g. move to 3pm, add a stop, cancel please"></textarea>
                                    </div>
                                    <button class="cet-btn" type="submit" style="font-size:14px;padding:11px">Send request to the office</button>
                                </form>
                            </details>
                        @endif
                    </div>
                @empty
                    <p class="cet-muted">No bookings found on your record yet.</p>
                @endforelse

                @if($passwordLogin && filled($customer?->email))
                    <div class="cet-sub">
                        <h4>{{ $hasPassword ? '🔒 Change your password' : '🔒 Set a password for faster sign-in' }}</h4>
                        @unless($hasPassword)
                            <p class="cet-muted" style="margin:0 0 10px">Next time you can just sign in with <strong>{{ $customer->email }}</strong> and your password.</p>
                        @endunless
                        <form action="{{ route('widget.account.set-password') }}" method="POST" autocomplete="off">
                            @csrf
                            <div class="cet-field"><label for="sp-pass">New password</label>
                                <input id="sp-pass" name="password" type="password" required minlength="8" placeholder="At least 8 characters"></div>
                            <div class="cet-field"><label for="sp-conf">Confirm password</label>
                                <input id="sp-conf" name="password_confirmation" type="password" required minlength="8" placeholder="Re-type it"></div>
                            <button class="cet-btn" type="submit" style="font-size:14px;padding:11px">{{ $hasPassword ? 'Update password' : 'Save password' }}</button>
                        </form>
                    </div>
                @endif

                <p class="cet-foot">Need something else? <a href="{{ route('widget.book') }}" target="_top">Make a new booking →</a></p>
            @endunless
        </div>
    </div>
    <script>
        if (window.self === window.top) { document.documentElement.classList.add('standalone'); }
        function cetTab(which) {
            var signin = which === 'signin';
            var ps = document.getElementById('pane-signin'), pr = document.getElementById('pane-ref');
            if (ps) ps.style.display = signin ? '' : 'none';
            if (pr) pr.style.display = signin ? 'none' : '';
            var ts = document.getElementById('tab-signin'), tr = document.getElementById('tab-ref');
            if (ts) ts.classList.toggle('on', signin);
            if (tr) tr.classList.toggle('on', !signin);
            try { parent.postMessage({ cetWidgetHeight: document.getElementById('cet-widget').offsetHeight + 24 }, '*'); } catch (e) {}
        }
        try { parent.postMessage({ cetWidgetHeight: document.getElementById('cet-widget').offsetHeight + 24 }, '*'); } catch (e) {}
    </script>
</body>
</html>
