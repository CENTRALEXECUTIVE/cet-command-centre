@php
    $ref = ! empty($trip['refs']) ? $trip['refs'] : ($booking->external_reference ?: $booking->reference);
    $gross = $vat['gross'] ?? ($booking->fareGross() ?? 0);
    $isCash = $booking->isCashCollectJob();
    $isAccount = ($booking->payment_method?->value ?? null) === 'account';
    // A card booking that isn't paid yet is ON HOLD — reserved but NOT confirmed
    // until the customer pays. Cash/account jobs are confirmed on creation; a paid
    // booking is confirmed. When there's no pay link it's a price-on-request enquiry.
    $awaitingPayment = ! $paid && ! $isCash && ! $isAccount && ! empty($payUrl);
    $isEnquiry = ! $paid && ! $isCash && ! $isAccount && empty($payUrl);
    // A QUOTE REQUEST (no price yet, e.g. the Rolls-Royce or a far-away trip): the
    // customer gets every detail like a confirmation, clearly marked "quote requested"
    // with the vehicle they asked for, and no payment or "confirmed" wording (27 Nov 2026).
    $isQuote = ! $paid && ! empty($booking->meta['quote_request']) && (float) ($booking->quoted_price ?? 0) <= 0 && ! $payUrl;
    if ($isQuote) { $awaitingPayment = false; $isEnquiry = false; }
    $contactEmail = $company['email'] ?? 'admin@centralexecutivetransfers.co.uk';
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

    {{-- "Booking updated" copy (office-sent after an edit / re-price) --}}
    @if(!empty($updated))
        <tr><td style="padding:22px 26px 0">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef5ff;border:1px solid #b9d3f5;border-radius:10px">
                <tr><td style="padding:14px 18px">
                    <div style="font-size:16px;font-weight:800;color:#12558c;margin-bottom:4px">&#128260; Your booking has been updated</div>
                    <div style="font-size:14px;color:#2b4a6b">This replaces any earlier confirmation for ref <strong>{{ $ref }}</strong>. Please check the details below and contact us if anything is wrong.</div>
                </td></tr>
            </table>
        </td></tr>
    @endif

    {{-- On hold (unpaid card) vs confirmed (paid / cash / account) vs enquiry --}}
    @if($isQuote)
        <tr><td style="padding:22px 26px 0">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f8ff;border:1px solid #c9daf5;border-radius:10px">
                <tr><td style="padding:16px 18px">
                    <div style="font-size:17px;font-weight:800;color:#12558c;margin-bottom:4px">&#128172; Quote request received</div>
                    <div style="font-size:14px;color:#2b4a6b">Thank you. We've received your quote request for a <strong>{{ $booking->vehicleLabel() }}</strong> (ref <strong>{{ $ref }}</strong>). Your journey details are below. Our office will email you a price shortly. <strong>This is not a confirmed booking yet</strong> and no payment has been taken.</div>
                </td></tr>
            </table>
        </td></tr>
    @elseif($awaitingPayment)
        <tr><td style="padding:22px 26px 0">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#fff6e5;border:1px solid #f1d79a;border-radius:10px">
                <tr><td style="padding:16px 18px">
                    <div style="font-size:17px;font-weight:800;color:#8a5a00;margin-bottom:4px">⏳ Your booking is on hold</div>
                    <div style="font-size:14px;color:#6b5420">We've reserved your journey (ref <strong>{{ $ref }}</strong>), but it is <strong>not confirmed yet</strong>. Please complete payment below to lock it in — your booking is only confirmed once payment is made.</div>
                </td></tr>
            </table>
        </td></tr>
    @elseif($isEnquiry)
        <tr><td style="padding:22px 26px 0">
            <p style="margin:0;font-size:15px"><strong>Request received.</strong> Thanks — we've got your journey details (ref <strong>{{ $ref }}</strong>). Our office will confirm the price and get back to you shortly to take payment and lock it in.</p>
        </td></tr>
    @else
        <tr><td style="padding:22px 26px 0">
            <p style="margin:0;font-size:15px"><strong>Booking Confirmation:</strong> Thank you for booking with Central Executive Transfers. Your reservation number is <strong>{{ $ref }}</strong>.</p>
        </td></tr>
    @endif

    {{-- Journey(s). A return / multi-leg trip shows EVERY journey in date order,
         the same whichever leg the email is sent from; cancelled legs are listed
         separately and left out of the money. --}}
    @if(! empty($trip))
        @foreach($trip['legs'] as $tl)
            @include('emails._journey', ['leg' => $tl['booking'], 'title' => $tl['title'], 'changed' => $tl['changed'], 'showRef' => true])
        @endforeach
    @else
        @include('emails._journey', ['leg' => $booking, 'title' => 'Journey'])
    @endif
    @foreach(($cancelledLegs ?? []) as $cl)
        <tr><td style="padding:14px 26px 0">
            <p style="margin:0;font-size:14px;color:#8a1c1c"><strong>Cancelled:</strong> {{ $cl->is_return_leg ? 'return journey' : 'journey' }} {{ $cl->external_reference ?: $cl->reference }} on {{ $cl->pickup_at?->format('D d M, H:i') }} — not charged on this trip.</p>
        </td></tr>
    @endforeach

    {{-- Pickup postcode missing: ask for it (directors, 3 Dec 2026). --}}
    @if($booking->pickupPostcodeMissing())
        <tr><td style="padding:16px 26px 0">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#fff8e1;border:1px solid #f3d27a;border-radius:10px">
                <tr><td style="padding:12px 16px">
                    <div style="font-size:15px;font-weight:800;color:#7a5a00;margin-bottom:3px">&#128205; Pickup postcode needed</div>
                    <div style="font-size:13.5px;color:#5c4a12">We couldn't find a postcode for <strong>{{ $booking->pickup_address }}</strong>. Please reply to this email with it, so your driver can find you easily on the day.</div>
                </td></tr>
            </table>
        </td></tr>
    @endif

    {{-- Customer --}}
    <tr><td style="padding:18px 26px 0">
        <h2 style="font-size:17px;margin:0 0 8px">Customer</h2>
        <table role="presentation" cellpadding="0" cellspacing="0" style="font-size:14px">
            @php
                // Booked for someone else (directors, 2 Dec 2026): the email goes to the BOOKER,
                // so Name is the booker and the traveller is listed as the lead passenger.
                $cBooker = trim((string) $booking->bookerName());
                $cLead = trim((string) $booking->displayName());
                $cForOther = $cBooker !== '' && $cLead !== '' && \App\Models\Booking::normaliseName($cBooker) !== \App\Models\Booking::normaliseName($cLead);
            @endphp
            {!! $row('Name:', $cForOther ? $cBooker : ($cLead ?: $booking->customer?->name)) !!}
            @if($cForOther){!! $row('Lead passenger:', $cLead) !!}@endif
            @php
                // VAT invoice to a business: show the company too, so the email matches the invoice.
                $vatCompany = $booking->vatInvoiceRequested()
                    ? trim((string) ($booking->invoiceGroupBookings()->map(fn ($b) => $b->meta['vat_details']['name'] ?? null)->filter()->first() ?? ''))
                    : '';
            @endphp
            @if($vatCompany !== '')
                {!! $row('Company:', $vatCompany) !!}
            @endif
            {!! $row('Phone number:', \App\Support\Phone::display($booking->customer?->phone)) !!}
            {!! $row('Email:', $booking->customer?->email) !!}
        </table>
    </td></tr>

    {{-- Reservation --}}
    <tr><td style="padding:18px 26px 0">
        <h2 style="font-size:17px;margin:0 0 8px">Reservation</h2>
        <table role="presentation" cellpadding="0" cellspacing="0" style="font-size:14px">
            {!! $row('Reference number:', $ref) !!}
            {!! $row('Booking date:', ($booking->created_at ?? now())->format('d/m/Y H:i')) !!}
        </table>

        {{-- Payment: what they've just paid + total / paid / remaining, with a line per payment --}}
        <div style="margin-top:14px">
            @if($isQuote)
                <p style="margin:0;font-size:15px"><strong>Price:</strong> to be confirmed by our office. No payment has been taken.</p>
            @elseif($paid)
                @php
                    // The REAL payment the customer made: the latest online card payment
                    // recorded on this booking (a trip's one payment covers every leg),
                    // else the latest paid ledger line.
                    // On a return, the ONE card payment can be recorded on either leg (each leg
                    // may hold only its own share, e.g. £138 of £264) — so look across every leg
                    // and take the full payment, never a share (15 Nov 2026).
                    $cands = [];
                    foreach ((! empty($trip) ? $booking->invoiceGroupBookings() : collect([$booking])) as $leg) {
                        $h = $leg->meta['square_payment']['history'] ?? [];
                        $c = $h ? end($h) : (! empty($leg->meta['square_payment']['amount']) ? $leg->meta['square_payment'] : null);
                        if ($c) { $cands[] = $c; }
                    }
                    $lastOnline = null;
                    if ($cands) {
                        // Same payment split across legs → add the shares; a later payment
                        // (e.g. a balance) → just that one. Never more than the trip's paid total.
                        // The other leg's share of a trip payment is recorded as "<id>-L<leg>",
                        // so group on the base id: one card payment = one figure (27 Nov 2026:
                        // a £264 return showed "Payment received: £138" — one leg's share).
                        $baseId = fn ($c) => preg_replace('/-L\d+$/', '', (string) ($c['id'] ?? ''));
                        $byId = collect($cands)->groupBy($baseId);
                        $latestId = $baseId(collect($cands)->sortByDesc(fn ($c) => (string) ($c['at'] ?? ''))->first() ?? []);
                        $group = $byId->get((string) $latestId, collect([$cands[0]]));
                        $lastOnline = $group->first();
                        $lastOnline['amount'] = round($group->sum(fn ($c) => (float) ($c['amount'] ?? 0)), 2);
                        if (! empty($trip) && (float) $trip['paid'] > 0) {
                            $lastOnline['amount'] = min($lastOnline['amount'], (float) $trip['paid']);
                        }
                    }
                    $lastPaid = $booking->payments->where('status', 'paid')->sortByDesc('paid_at')->first();
                    $isManual = $lastOnline && str_starts_with((string) ($lastOnline['id'] ?? ''), 'MANUAL-');
                @endphp
                @if($lastOnline && ! $isManual)
                    <p style="margin:0 0 10px;font-size:15px;color:#1f7a44;font-weight:700">&#10003; Payment received: £{{ number_format((float) $lastOnline['amount'], 2) }} by card</p>
                @elseif($lastPaid)
                    @php
                        // The whole trip's payment, not one leg's line; say HOW (2 Dec 2026:
                        // a £264 trip paid from account credit read "£138 received by card").
                        $paidRows = (! empty($trip) ? $booking->invoiceGroupBookings() : collect([$booking]))
                            ->flatMap(fn ($l) => $l->payments->where('status', 'paid')->reject(fn ($p) => $p->isExtraCharge()));
                        $paidAmt = ! empty($trip) && (float) $trip['paid'] > 0 ? (float) $trip['paid'] : (float) $lastPaid->amount;
                        $how = $paidRows->isNotEmpty() && $paidRows->every(fn ($p) => ! empty($p->meta['credit'])) ? ' from your account credit'
                            : ($paidRows->isNotEmpty() && $paidRows->every(fn ($p) => $p->method === 'card') ? ' by card' : '');
                    @endphp
                    <p style="margin:0 0 10px;font-size:15px;color:#1f7a44;font-weight:700">&#10003; Payment received: £{{ number_format($paidAmt, 2) }}{{ $how }}</p>
                @endif
                @php
                    // Money handed back after a change (e.g. V-Class → Executive), on any leg
                    // of the trip — shown so the updated confirmation explains the refund
                    // (directors, 21 Nov 2026, CET-B3411F).
                    $refundLegs = $booking->linked_booking_id || ! empty($trip) ? $booking->invoiceGroupBookings() : collect();
                    $refunds = collect($refundLegs->isNotEmpty() ? $refundLegs : [$booking])
                        ->flatMap(fn ($leg) => $leg->liveRefunds())->values();
                @endphp
                @foreach($refunds as $r)
                    <p style="margin:0 0 10px;font-size:15px;color:#12558c;font-weight:700">&#8617; Refunded: £{{ number_format((float) $r['amount'], 2) }}{{ ($r['how'] ?? '') === 'manual' ? '' : ' to your card' }}
                        <span style="display:block;font-size:13px;font-weight:400;color:#555">{{ \Illuminate\Support\Carbon::parse($r['at'])->timezone(config('app.timezone'))->format('j M Y') }}{{ ! empty($r['reason']) ? ' · '.$r['reason'] : '' }}{{ ($r['how'] ?? '') === 'manual' ? '' : ' · usually back on your card within 3–5 working days' }}</span></p>
                @endforeach
            @elseif($isCash)
                @php $cashLeft = ! empty($trip) ? (float) $trip['due'] : (float) ($booking->transactionsAmountDue() ?? 0); @endphp
                <p style="margin:0 0 10px;font-size:15px;color:#b9770a;font-weight:700">{{ $cashLeft > 0.009 ? 'Pay the driver £'.number_format($cashLeft, 2).' in cash on the day' : 'Pay the driver on the day (cash)' }}</p>
            @elseif($isAccount)
                <p style="margin:0 0 10px;font-size:15px;color:#12558c;font-weight:700">Billed to your business account</p>
            @else
                <p style="margin:0 0 10px;font-size:15px;color:#b9770a;font-weight:700">Awaiting payment — booking on hold</p>
            @endif
            @if(! empty($trip))
                {{-- Whole-trip money: each journey, the total, paid and what's left. --}}
                <table role="presentation" cellpadding="0" cellspacing="0" style="font-size:14px;width:100%;max-width:380px">
                    @foreach($trip['lines'] as $line)
                        <tr><td style="padding:4px 14px 4px 0;color:#666">{{ $line['label'] }}</td><td style="padding:4px 0;color:#111;text-align:right">£{{ number_format($line['amount'], 2) }}</td></tr>
                    @endforeach
                    @if(! empty($trip['vat']))
                        <tr><td style="padding:6px 14px 4px 0;color:#666;border-top:1px solid #eee">Subtotal (excl. VAT):</td><td style="padding:6px 0 4px;color:#111;text-align:right;border-top:1px solid #eee">£{{ number_format($trip['subtotal'], 2) }}</td></tr>
                        <tr><td style="padding:4px 14px 4px 0;color:#666">VAT ({{ $trip['vat_rate'] }}%):</td><td style="padding:4px 0;color:#111;text-align:right">£{{ number_format($trip['vat_line'], 2) }}</td></tr>
                    @endif
                    <tr><td style="padding:6px 14px 4px 0;color:#111;font-weight:700;border-top:1px solid #eee">Total (whole trip):</td><td style="padding:6px 0 4px;color:#111;font-weight:700;text-align:right;border-top:1px solid #eee">£{{ number_format($trip['total'], 2) }}</td></tr>
                    <tr><td style="padding:4px 14px 4px 0;color:#666">Paid:</td><td style="padding:4px 0;color:#1f7a44;font-weight:700;text-align:right">£{{ number_format($trip['paid'], 2) }}</td></tr>
                    <tr><td style="padding:4px 14px 4px 0;color:#666">{{ $trip['due'] > 0.001 ? 'Remaining:' : 'Balance:' }}</td>
                        <td style="padding:4px 0;font-weight:700;text-align:right;color:{{ $trip['due'] > 0.001 ? '#b9770a' : '#1f7a44' }}">{{ $trip['due'] > 0.001 ? '£'.number_format($trip['due'], 2) : 'Paid in full' }}</td></tr>
                </table>
            @else
                @include('emails._payments', ['vatSplit' => $booking->vatInvoiceRequested() ? $vat : null])
            @endif
            @if(! $paid && ! $isCash && ! $isAccount && $payUrl)
                <p style="margin:12px 0 0"><a href="{{ $payUrl }}" style="display:inline-block;background:#1f7a44;color:#fff;text-decoration:none;padding:11px 22px;border-radius:7px;font-weight:800">Complete payment{{ ! empty($trip) && $trip['due'] > 0.001 ? ' — £'.number_format($trip['due'], 2) : '' }} &rarr;</a></p>
                @if(! empty($trip))
                    <p style="margin:7px 0 0;font-size:12.5px;color:#666">One payment covers every journey on this trip.</p>
                @endif
                @if(($tripPayTotal ?? null) && empty($trip))
                    <p style="margin:7px 0 0;font-size:12.5px;color:#666">This secures your <strong>whole return trip</strong> — the payment covers both the outbound and the return (£{{ number_format($tripPayTotal, 2) }} total). You only pay once.</p>
                @endif
            @endif
        </div>
    </td></tr>

    {{-- Important info --}}
    <tr><td style="padding:22px 26px 8px">
        <h3 style="font-size:14px;margin:0 0 8px">Important information for your reservation:</h3>
        <ul style="font-size:13px;color:#333;margin:0;padding-left:18px">
            <li>If you wish to cancel, make changes, or pay by debit/credit card, please contact us.</li>
            <li>Bookings made directly with the driver are illegal and, in case of an accident, you will not be covered by insurance.</li>
            <li>For airport pickups, the driver will be waiting in the terminal (meeting point) with a sign showing your name (please switch on your mobile once you land).</li>
            <li>For address pickups, the driver will be waiting in front of the door. If there are parking restrictions, they will be waiting near the pickup location (the closest spot).</li>
        </ul>
    </td></tr>

    {{-- Tip the driver --}}
    @if(!empty($tipUrl))
    <tr><td style="padding:6px 26px 4px">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#fffdf5;border:1px solid #FBBA2A;border-radius:10px">
            <tr><td style="padding:16px 18px;text-align:center">
                <div style="font-size:15px;font-weight:700;margin-bottom:4px">Look after your driver 🌟</div>
                <div style="font-size:13.5px;color:#555;margin-bottom:12px">Happy with your journey? You can leave a tip securely any time — <strong>100% goes to your driver</strong>.</div>
                <a href="{{ $tipUrl }}" style="display:inline-block;background:#0b0b0b;color:#fff;text-decoration:none;padding:11px 22px;border-radius:8px;font-weight:800;font-size:14px">Add a tip</a>
            </td></tr>
        </table>
    </td></tr>
    @endif

    {{-- Footer --}}
    <tr><td style="padding:18px 26px 26px;background:#f6f5f2;color:#555;font-size:12.5px;text-align:center">
        <strong style="color:#111">{{ $company['name'] ?? 'Central Executive Transfers' }}</strong> &nbsp;|&nbsp; Tel: 0114 399 8242<br>
        Email: {{ $contactEmail }} &nbsp;|&nbsp; Website: https://centralexecutivetransfers.co.uk/
        @if($vatNumber)<br>VAT No: {{ $vatNumber }}@endif
    </td></tr>

</table>
</td></tr>
</table>
</body>
</html>
