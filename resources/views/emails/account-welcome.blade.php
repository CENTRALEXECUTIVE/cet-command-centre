<!DOCTYPE html>
<html>
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body style="margin:0;background:#f2f1ee;font-family:Arial,Helvetica,sans-serif;color:#111;line-height:1.5">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="padding:20px 0">
<tr><td align="center">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#fff;border-radius:12px;overflow:hidden">

    <tr><td style="background:#0b0b0b;color:#fff;padding:18px 26px;font-size:17px;font-weight:800;letter-spacing:.04em">CENTRAL EXECUTIVE <span style="color:#FBBA2A">TRANSFERS</span></td></tr>

    <tr><td style="padding:22px 26px 4px">
        <h1 style="font-size:20px;margin:0 0 10px;color:#111">Welcome{{ $first ? ', '.$first : '' }}</h1>
        <p style="margin:0 0 14px;font-size:15px;color:#222">Your business account for <strong>{{ $account->name }}</strong> is now open. Thank you for choosing Central Executive Transfers.</p>

        <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="background:#faf7ef;border:1px solid #f0e2b8;border-radius:10px;margin:0 0 18px">
            <tr><td style="padding:14px 16px;font-size:14px;color:#222">
                <div><strong>Account number:</strong> {{ $account->account_code }}</div>
                <div><strong>Company:</strong> {{ $account->name }}</div>
                <div><strong>Billing:</strong> one VAT invoice a month, payment within {{ $account->payment_terms_days }} days</div>
                @if($account->billing_email)<div><strong>Invoices sent to:</strong> {{ $account->billing_email }}</div>@endif
            </td></tr>
        </table>

        <h2 style="font-size:16px;margin:0 0 6px">Booking on your account</h2>
        <p style="margin:0 0 10px;font-size:14px;color:#333">The easiest way is to <strong>email us</strong> at <a href="mailto:{{ $email }}" style="color:#111">{{ $email }}</a> with the journey details (date, time, pickup, destination, passenger name and mobile, and flight number for airport pickups) and your account number. We'll get it booked in and send you a confirmation.</p>
        <p style="margin:0 0 6px;font-size:14px;color:#333">Or, whichever suits you best:</p>
        <ul style="margin:0 0 14px;padding-left:20px;font-size:14px;color:#333">
            <li style="margin-bottom:4px"><strong>Book online:</strong> start a booking at <a href="{{ $bookUrl }}" style="color:#111">our booking page</a>, sign in with this email address (first time? open <a href="{{ $accountUrl }}" style="color:#111">My account</a> and choose “Forgot password” to set one) and choose <strong>Account</strong> at payment. No card is needed.</li>
            <li style="margin-bottom:4px"><strong>Call</strong> <a href="tel:+441143998242" style="color:#111">{{ $phone }}</a> or <strong>WhatsApp</strong> <a href="https://wa.me/447405172435" style="color:#111">+44 7405 172435</a> and quote your account number.</li>
        </ul>

        <h2 style="font-size:16px;margin:0 0 6px">How billing works</h2>
        <p style="margin:0 0 14px;font-size:14px;color:#333">At the start of each month we email one VAT invoice listing every journey on your account from the month before, with any cost codes or PO numbers you gave us. Journeys already paid by card are never invoiced again.</p>

        <h2 style="font-size:16px;margin:0 0 6px">Your bookings and invoices</h2>
        <p style="margin:0 0 14px;font-size:14px;color:#333"><a href="{{ $accountUrl }}" style="color:#111">My account</a> shows all your bookings, whether paid by card, on account or already invoiced, and lets you download your invoices, change an upcoming journey or send us a request.</p>

        <h2 style="font-size:16px;margin:0 0 6px">Our terms</h2>
        <p style="margin:0 0 16px;font-size:14px;color:#333">
            <a href="{{ $terms }}" style="color:#111">Terms and conditions</a> &nbsp;·&nbsp; <a href="{{ $cancellation }}" style="color:#111">Cancellation policy</a>
        </p>

        <p style="margin:0 0 4px;font-size:14px;color:#333">If there's anything we can help with, just reply to this email.</p>
        <p style="margin:12px 0 0;font-size:14px;color:#333">Kind regards,<br>Central Executive Transfers</p>
    </td></tr>

    <tr><td style="padding:14px 26px 26px">
        <p style="margin:0;font-size:13px;color:#777">
            Central Executive Transfers &bull; Sheffield &bull;
            <a href="tel:+441143998242" style="color:#111;text-decoration:none">0114 399 8242</a>
        </p>
    </td></tr>

</table>
</td></tr>
</table>
</body>
</html>
