@extends('layouts.app')
@section('title', 'New business account')

@section('content')
    <h1 class="page-title">New business account</h1>
    <p class="page-sub">For a company that books with us and pays by monthly VAT invoice. Nobody is emailed unless you tick the box at the bottom.</p>

    <form method="POST" action="{{ route('accounts.store') }}" class="card" style="max-width:820px">
        @csrf
        <input type="hidden" name="account_code" value="{{ $code }}">
        <p style="margin:0 0 12px">Account number: <strong>{{ $code }}</strong> <span class="muted" style="font-size:13px">(kept for this account when you press Create)</span></p>
        <h2 style="margin:0 0 10px;font-size:17px">Company</h2>
        @if($fromCustomer)
            <div class="alert alert-success" style="margin-bottom:12px">Filled in from <a href="{{ route('customers.show', $fromCustomer) }}">{{ $fromCustomer->name }}</a>’s details and past bookings — check the company name and billing address, then press Create.</div>
            <input type="hidden" name="from_customer" value="{{ $fromCustomer->id }}">
        @endif
        @include('admin.accounts._fields', ['account' => $account])

        <h2 style="margin:18px 0 10px;font-size:17px">Main contact (the booker)</h2>
        <div class="grid grid-2">
            <div class="field"><label for="contact_name">Name <span class="req">*</span></label>
                <input id="contact_name" name="contact_name" required value="{{ old('contact_name', $contact['name'] ?? '') }}">@error('contact_name')<div class="error">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="contact_email">Email <span class="req">*</span></label>
                <input id="contact_email" name="contact_email" type="email" required value="{{ old('contact_email', $contact['email'] ?? '') }}">@error('contact_email')<div class="error">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="contact_phone">Mobile</label>
                <input id="contact_phone" name="contact_phone" value="{{ old('contact_phone', $contact['phone'] ?? '') }}"></div>
            <div class="field"><label for="contact_job_title">Job title</label>
                <input id="contact_job_title" name="contact_job_title" value="{{ old('contact_job_title') }}"></div>
        </div>
        <p class="muted" style="font-size:13px;margin:0 0 12px">Their email is what unlocks “Account” as a payment when they book on the website. Add more bookers on the account page afterwards.</p>

        <div class="field"><label><input type="hidden" name="approve_now" value="0"><input type="checkbox" name="approve_now" value="1" @checked(old('approve_now', true))> Approve now (Book on account switches on straight away)</label></div>
        <div class="field"><label><input type="hidden" name="email_contact" value="0"><input type="checkbox" name="email_contact" value="1" @checked(old('email_contact'))> Send the main contact the welcome email (account number, how to book on account, how billing works, My account, our terms and cancellation policy)</label></div>

        <div style="display:flex;gap:10px;margin-top:8px;flex-wrap:wrap">
            <button class="btn btn-primary">Create account</button>
            <button type="button" class="btn btn-light" id="preview-welcome">👁 Preview email</button>
            <a href="{{ route('accounts.index') }}" class="btn btn-ghost">Cancel</a>
        </div>
    </form>
    <script>
    // Opens the welcome email as it would be sent, filled from the boxes above. Sends nothing.
    document.getElementById('preview-welcome').addEventListener('click', function () {
        var f = this.form, q = new URLSearchParams();
        ['name', 'billing_email', 'payment_terms_days', 'contact_name', 'contact_email', 'account_code'].forEach(function (k) {
            var el = f.querySelector('[name="' + k + '"]'); if (el && el.value) q.set(k, el.value);
        });
        window.open('{{ route('accounts.welcome-preview.new') }}?' + q.toString(), '_blank');
    });
    </script>
@endsection
