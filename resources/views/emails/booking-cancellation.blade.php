@php
    $cancelledLegs = $cancelledLegs ?? collect([$booking]);
    $stillBooked = $stillBooked ?? collect();
    $ref = $cancelledLegs->map(fn ($b) => $b->external_reference ?: $b->reference)->implode(' / ');
    $row = fn ($k, $v) => $v !== null && $v !== ''
        ? '<tr><td style="padding:4px 14px 4px 0;color:#666;vertical-align:top;white-space:nowrap">'.$k.'</td><td style="padding:4px 0;color:#111">'.e($v).'</td></tr>'
        : '';
@endphp
<!DOCTYPE html>
<html>
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body style="margin:0;background:#f2f1ee;font-family:Arial,Helvetica,sans-serif;color:#111;line-height:1.5">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f2f1ee;padding:20px 0">
<tr><td align="center">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#fff;border-radius:12px;overflow:hidden">

    {{-- Brand header --}}
    <tr><td style="padding:22px" align="center">
        <div style="background:#0b0b0b;color:#fff;font-weight:700;letter-spacing:8px;font-size:26px;padding:44px 0;border-radius:8px">CENTRAL</div>
    </td></tr>

    {{-- Cancelled notice --}}
    <tr><td style="padding:22px 26px 0">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#fdecec;border:1px solid #f1b7b7;border-radius:10px">
            <tr><td style="padding:16px 18px">
                <div style="font-size:17px;font-weight:800;color:#8f1f1f;margin-bottom:4px">Your booking has been cancelled</div>
                <div style="font-size:14px;color:#7a2a2a">Booking <strong>{{ $ref }}</strong>@php $l = trim((string) $booking->displayName()); @endphp@if($l !== '' && \App\Models\Booking::normaliseName($l) !== \App\Models\Booking::normaliseName($booking->bookerName())) for <strong>{{ $l }}</strong>@endif has been cancelled.@if($stillBooked->isNotEmpty()) Your other journey on this trip is <strong>still booked</strong>.@endif</div>
            </td></tr>
        </table>
    </td></tr>

    {{-- Greeting --}}
    <tr><td style="padding:18px 26px 0">
        @php
            // The email goes to the BOOKER (directors, 2 Dec 2026: Claire booked for Bill).
            $booker = trim((string) $booking->bookerName()) ?: 'Customer';
            $lead = trim((string) $booking->displayName());
            $forLead = $lead !== '' && \App\Models\Booking::normaliseName($lead) !== \App\Models\Booking::normaliseName($booker);
            $what = $cancelledLegs->count() > 1 ? 'the journeys below' : 'the journey below';
            $what .= $forLead ? ' for '.$lead : '';
            $verb = $cancelledLegs->count() > 1 ? 'have' : 'has';
        @endphp
        <p style="margin:0;font-size:15px">Dear {{ $booker }},</p>
        @if(($tone ?? 'customer') === 'us')
            <p style="margin:10px 0 0;font-size:15px">We're very sorry that we let you down with your transfer. This email confirms that {{ $what }} {{ $verb }} been cancelled{{ ($keptAsCredit ?? false) || $paid > 0 ? '' : ' and that you will not be charged' }}.</p>
        @else
            <p style="margin:10px 0 0;font-size:15px">Thank you for letting us know. This email confirms that {{ $what }} {{ $verb }} been cancelled.</p>
        @endif
    </td></tr>

    {{-- Cancelled journey(s) --}}
    @foreach($cancelledLegs as $leg)
        <tr><td style="padding:14px 26px 0">
            <h2 style="font-size:16px;margin:0 0 8px">Cancelled {{ $leg->is_return_leg ? 'return journey' : 'journey' }}</h2>
            <table role="presentation" cellpadding="0" cellspacing="0" style="font-size:14px">
                {!! $row('Reference:', $leg->external_reference ?: $leg->reference) !!}
                {!! $row('Date &amp; time:', $leg->pickup_at?->format('d/m/Y H:i')) !!}
                {!! $row('Pickup:', $leg->pickup_address) !!}
                {!! $row('Dropoff:', $leg->destination_address) !!}
                {!! $row('Vehicle:', $leg->vehicleLabel()) !!}
            </table>
        </td></tr>
    @endforeach

    {{-- What's still going ahead on the same trip --}}
    @foreach($stillBooked as $leg)
        <tr><td style="padding:14px 26px 0">
            <h2 style="font-size:16px;margin:0 0 8px;color:#1f7a44">&#10003; Still booked — {{ $leg->is_return_leg ? 'return journey' : 'outbound journey' }}</h2>
            <table role="presentation" cellpadding="0" cellspacing="0" style="font-size:14px">
                {!! $row('Reference:', $leg->external_reference ?: $leg->reference) !!}
                {!! $row('Date &amp; time:', $leg->pickup_at?->format('d/m/Y H:i')) !!}
                {!! $row('Pickup:', $leg->pickup_address) !!}
                {!! $row('Dropoff:', $leg->destination_address) !!}
            </table>
        </td></tr>
    @endforeach

    {{-- Refund / account credit --}}
    <tr><td style="padding:18px 26px 0">
        @if(($keptAsCredit ?? false) && ($creditAmount ?? 0) > 0)
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef7f0;border:1px solid #cfe6d8;border-radius:10px">
                <tr><td style="padding:14px 16px">
                    <div style="font-size:15px;font-weight:800;color:#1f7a44;margin-bottom:3px">£{{ number_format($creditAmount, 2) }} kept as credit on your account</div>
                    <div style="font-size:13.5px;color:#2f5d43">As agreed, we've kept your payment of <strong>£{{ number_format($creditAmount, 2) }}</strong> as credit on your account instead of refunding it. It will come off your next booking with us. There's nothing you need to do.</div>
                </td></tr>
            </table>
        @elseif($paid > 0)
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef7f0;border:1px solid #cfe6d8;border-radius:10px">
                <tr><td style="padding:14px 16px">
                    <div style="font-size:15px;font-weight:800;color:#1f7a44;margin-bottom:3px">Refund of £{{ number_format($paid, 2) }}</div>
                    <div style="font-size:13.5px;color:#2f5d43">We will process a refund of <strong>£{{ number_format($paid, 2) }}</strong> to your original payment method. Please allow a few working days for it to appear, depending on your bank.</div>
                </td></tr>
            </table>
        @else
            <p style="margin:0;font-size:14px;color:#444">No payment had been taken for {{ $cancelledLegs->count() > 1 ? 'these journeys' : 'this booking' }}, so there is nothing to refund{{ $stillBooked->isNotEmpty() ? ' — your other journey stays as booked' : '' }}.</p>
        @endif
    </td></tr>

    <tr><td style="padding:18px 26px 4px">
        @if(($tone ?? 'customer') === 'us')
            <p style="margin:0;font-size:14px;color:#444">Once again, we apologise for the inconvenience. If there's anything else we can do, just reply to this email or call us.</p>
        @else
            <p style="margin:0;font-size:14px;color:#444">If you’d like to rebook, or if you believe this cancellation was made in error, just reply to this email or call us and we’ll be glad to help.</p>
        @endif
    </td></tr>

    {{-- Footer --}}
    <tr><td style="padding:18px 26px 26px;background:#f6f5f2;color:#555;font-size:12.5px;text-align:center">
        <strong style="color:#111">{{ $company['name'] ?? 'Central Executive Transfers' }}</strong> &nbsp;|&nbsp; Tel: 0114 399 8242<br>
        Email: {{ $contactEmail }} &nbsp;|&nbsp; Website: https://centralexecutivetransfers.co.uk/
    </td></tr>

</table>
</td></tr>
</table>
</body>
</html>
