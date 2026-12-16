@extends('layouts.app')
@section('title', 'VAT report')

@php
    $s = $start->format('Y-m-d');
    $e = $end->format('Y-m-d');
    $money = 'font-variant-numeric:tabular-nums;font-weight:700;white-space:nowrap';
    // Quick quarter presets (UK calendar quarters) for the current year.
    $yr = now()->year;
    $quarters = [
        'Q1 (Jan–Mar)' => [$yr.'-01-01', $yr.'-03-31'],
        'Q2 (Apr–Jun)' => [$yr.'-04-01', $yr.'-06-30'],
        'Q3 (Jul–Sep)' => [$yr.'-07-01', $yr.'-09-30'],
        'Q4 (Oct–Dec)' => [$yr.'-10-01', $yr.'-12-31'],
    ];
@endphp

@section('content')
    <h1 class="page-title" style="margin-bottom:2px">🧾 VAT report</h1>
    <p class="page-sub">Everything that landed in Central Executive Transfers Ltd's account for bookings that came through in the period (by booking date), from every customer, and the VAT inside it. Use it for the VAT return (check the figures with your accountant).</p>

    <div class="card" style="margin:10px 0;padding:12px 16px">
        <form method="GET" action="{{ route('reports.vat') }}" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap">
            <div>
                <label class="muted" style="font-size:12px;display:block;margin-bottom:3px">From</label>
                <input type="date" name="start" value="{{ $s }}" style="width:auto">
            </div>
            <div>
                <label class="muted" style="font-size:12px;display:block;margin-bottom:3px">To</label>
                <input type="date" name="end" value="{{ $e }}" style="width:auto">
            </div>
            <button type="submit" class="btn btn-primary" style="padding:8px 16px">Show</button>
            <a href="{{ route('reports.vat', ['start' => $s, 'end' => $e, 'csv' => 1]) }}" class="btn btn-ghost" style="padding:8px 16px">⬇ CSV</a>
        </form>
        <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:10px">
            @foreach($quarters as $label => $range)
                <a href="{{ route('reports.vat', ['start' => $range[0], 'end' => $range[1]]) }}" class="btn btn-ghost" style="padding:5px 10px;font-size:12px">{{ $label }}</a>
            @endforeach
        </div>
    </div>

    {{-- Totals --}}
    <div class="card" style="margin-bottom:16px">
        <div style="display:flex;gap:18px;flex-wrap:wrap">
            <div><div class="muted" style="font-size:12px">Money into the Ltd</div><div style="{{ $money }};font-size:20px">£{{ number_format($data['received'], 2) }}</div></div>
            <div><div class="muted" style="font-size:12px">VAT to pay (inside it)</div><div style="{{ $money }};font-size:22px;font-weight:800;color:#1f7a44">£{{ number_format($data['vat_received'], 2) }}</div></div>
            <div><div class="muted" style="font-size:12px">From VAT-invoice customers</div><div style="{{ $money }};font-size:20px">£{{ number_format($data['received_vat_customers'], 2) }}</div></div>
            <div><div class="muted" style="font-size:12px">From other customers</div><div style="{{ $money }};font-size:20px">£{{ number_format($data['received_other_customers'], 2) }}</div></div>
            <div><div class="muted" style="font-size:12px">VAT on money still to come</div><div style="{{ $money }};font-size:20px;color:#b32020">£{{ number_format($data['vat_outstanding'], 2) }}</div></div>
        </div>
        <p class="hint" style="margin:10px 0 0">VAT is owed on everything that landed in the Ltd's account: card payments the Ltd took (Square / Tide link), invoice and bank payments, deposits, and jobs marked paid. It's 1/6 of the money (at 20%). Not counted: money the PVT LTD took (Stripe), cash the driver collected, and account credit.
            @if($data['absorbed_count'] > 0)
                <br><strong>{{ $data['absorbed_count'] }}</strong> VAT {{ $data['absorbed_count'] === 1 ? 'customer' : 'customers' }} paid without the VAT added (£{{ number_format($data['absorbed'], 2) }} short): the VAT comes out of what they paid.
            @endif
            @if($data['by_hand_count'] > 0)
                <br>⚠ <strong>{{ $data['by_hand_count'] }}</strong> {{ $data['by_hand_count'] === 1 ? 'job was' : 'jobs were' }} marked paid by hand: check how they paid (cash to the driver doesn't count) and correct the payment on the booking if needed.
            @endif
        </p>
    </div>

    <div class="card">
        @if($data['rows']->isEmpty())
            <p class="muted" style="margin:0">Nothing landed in the Ltd in this period.</p>
        @else
            <div style="overflow-x:auto">
                <table style="width:100%;border-collapse:collapse;font-size:14px">
                    <thead>
                        <tr style="text-align:left;border-bottom:2px solid var(--line)">
                            <th style="padding:6px 8px">Booked</th>
                            <th style="padding:6px 8px">Ref</th>
                            <th style="padding:6px 8px">Customer</th>
                            <th style="padding:6px 8px">How paid</th>
                            <th style="padding:6px 8px;text-align:right">Price</th>
                            <th style="padding:6px 8px;text-align:right">Into the Ltd</th>
                            <th style="padding:6px 8px;text-align:right">VAT to pay</th>
                            <th style="padding:6px 8px">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($data['rows'] as $r)
                            <tr style="border-bottom:1px solid var(--line)">
                                <td style="padding:6px 8px;white-space:nowrap">{{ $r['date']?->timezone(config('app.timezone'))->format('d/m/Y') }}<div class="muted" style="font-size:11px">journey {{ $r['journey']?->timezone(config('app.timezone'))->format('d/m') }}</div></td>
                                <td style="padding:6px 8px;white-space:nowrap"><a href="{{ route('bookings.show', $r['id']) }}">{{ $r['reference'] }}</a></td>
                                <td style="padding:6px 8px">{{ $r['company'] }}@if($r['vat_invoice']) <span class="badge">VAT invoice</span>@endif</td>
                                <td style="padding:6px 8px">{{ $r['how'] }}@if($r['by_hand']) <span title="Marked paid by hand: check how they paid">⚠</span>@endif</td>
                                <td style="padding:6px 8px;text-align:right;{{ $money }}">£{{ number_format($r['gross'], 2) }}</td>
                                <td style="padding:6px 8px;text-align:right;{{ $money }}">£{{ number_format($r['received'], 2) }}</td>
                                <td style="padding:6px 8px;text-align:right;{{ $money }};color:#1f7a44">£{{ number_format($r['vat_due'], 2) }}</td>
                                <td style="padding:6px 8px;white-space:nowrap">
                                    @switch($r['status'])
                                        @case('paid')<span class="badge" style="background:#1f7a44;color:#fff">✓ Paid with VAT</span>@break
                                        @case('paid_no_vat')<span class="badge" style="background:#a86b00;color:#fff">Paid without VAT (−£{{ number_format($r['absorbed'], 2) }})</span>@break
                                        @case('no_vat_invoice')<span class="badge" style="background:#5a5a66;color:#fff">VAT taken from payment</span>@break
                                        @case('part')<span class="badge" style="background:#b32020;color:#fff">Part paid · £{{ number_format($r['still_owed'], 2) }} to come</span>@break
                                        @default<span class="badge" style="background:#b32020;color:#fff">Not paid yet</span>
                                    @endswitch
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
