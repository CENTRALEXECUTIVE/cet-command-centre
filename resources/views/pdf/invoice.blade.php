<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
@php $fontDir = $fontDir ?? base_path('resources/fonts'); @endphp
{{-- Monthly business-account VAT invoice. Same look as the booking invoice (directors,
     18 Dec 2026: "keep it looking like this"), with bank details and a card pay link. --}}
<style>
  /* Inter (the brand font), embedded as TTF so the PDF looks the same everywhere.
     Modern, clean, lots of air — a light-weight wordmark, tight uppercase micro-
     labels, hairline dividers and a soft grey totals panel. No bright accent bars.
     Primary text stays near-black for readability. */
  @font-face { font-family:'Inter'; font-weight:300; font-style:normal; src:url('{{ $fontDir }}/Inter-Light.ttf') format('truetype'); }
  @font-face { font-family:'Inter'; font-weight:400; font-style:normal; src:url('{{ $fontDir }}/Inter-Regular.ttf') format('truetype'); }
  @font-face { font-family:'Inter'; font-weight:600; font-style:normal; src:url('{{ $fontDir }}/Inter-SemiBold.ttf') format('truetype'); }
  @font-face { font-family:'Inter'; font-weight:700; font-style:normal; src:url('{{ $fontDir }}/Inter-Bold.ttf') format('truetype'); }
  @page { margin: 40px 46px; }
  * { font-family:'Inter', Helvetica, Arial, sans-serif; }
  body { color:#161616; font-size:10px; margin:0; line-height:1.55; font-weight:400; }
  table { border-collapse:collapse; }

  .top { width:100%; }
  .top td { vertical-align:top; }
  .logo { width:60px; height:60px; }
  .company { margin-top:9px; font-size:14px; font-weight:700; color:#111; letter-spacing:-.1px; }
  .company .reg { font-size:8.5px; font-weight:400; color:#707070; margin-top:4px; letter-spacing:.2px; }

  .doc { text-align:right; }
  .doc .kind { font-size:34px; font-weight:300; letter-spacing:8px; color:#111; text-transform:uppercase; }
  .metatab { font-size:9.5px; margin-top:16px; margin-left:auto; }
  .metatab td { padding:2.5px 0; }
  .metatab .k { text-align:right; padding-right:16px; color:#8a8a8a; text-transform:uppercase; font-size:7.5px; font-weight:600; letter-spacing:.12em; }
  .metatab .v { text-align:right; font-weight:600; color:#161616; }

  .hr { border-bottom:1px solid #e6e6e6; margin:16px 0 18px; }

  .parties { width:100%; }
  .parties td { vertical-align:top; width:50%; padding-right:22px; }
  .plabel { font-size:7.5px; text-transform:uppercase; letter-spacing:.16em; color:#9a9a9a; font-weight:600; margin-bottom:7px; }
  .pname { font-weight:600; font-size:12px; color:#111; margin-bottom:2px; }
  .parties div { color:#333; }

  table.items { width:100%; margin-top:22px; font-size:11px; }
  table.items tr { page-break-inside:avoid; }
  table.items td { padding:6px 11px; }
  table.items .title { margin-bottom:2px; }
  table.items th { text-align:left; padding:0 11px 9px; font-size:7.5px; text-transform:uppercase; letter-spacing:.14em; color:#9a9a9a; border-bottom:1px solid #161616; font-weight:600; }
  table.items th.num, table.items td.num { text-align:right; white-space:nowrap; }
  table.items td { padding:10px 11px; border-bottom:1px solid #eeeeee; vertical-align:top; color:#333; }
  table.items .title { font-weight:600; font-size:11.5px; color:#111; margin-bottom:4px; }
  table.items .det { color:#444; font-size:10px; line-height:1.45; }
  table.items .num { color:#161616; font-weight:400; }

  .summary { width:100%; margin-top:18px; }
  .summary td { vertical-align:top; }
  table.vatsum { font-size:9px; width:100%; }
  table.vatsum th, table.vatsum td { padding:6px 0; border-bottom:1px solid #f0f0f0; text-align:right; color:#333; }
  table.vatsum th { color:#9a9a9a; font-weight:600; text-transform:uppercase; font-size:7px; letter-spacing:.1em; border-bottom:1px solid #d9d9d9; }
  table.vatsum th:first-child, table.vatsum td:first-child { text-align:left; }

  .totalbox { background:#f6f6f4; border-radius:8px; padding:16px 18px; }
  .totals { width:100%; font-size:10.5px; }
  .totals td { padding:5px 0; }
  .totals .k { text-align:left; color:#6a6a6a; }
  .totals .v { text-align:right; white-space:nowrap; font-weight:600; color:#161616; }
  .totals .due td { font-size:13px; font-weight:700; color:#111; border-top:1px solid #dcdcd7; padding-top:11px; }
  .totals .due .k { color:#111; font-weight:700; }

  .paysum { margin-top:22px; font-size:9.5px; color:#333; border-top:1px solid #eee; padding-top:12px; }
  .paysum .h { font-weight:600; color:#111; margin-bottom:3px; letter-spacing:.2px; }
  .foot { margin-top:22px; font-size:8px; color:#8a8a8a; border-top:1px solid #eee; padding-top:11px; letter-spacing:.3px; }
  .foot b { font-weight:600; color:#555; }

  /* Compact mode for a combined cover invoice (several jobs) — tightens the
     vertical rhythm so a multi-line-item invoice stays on a single page. */
  body.cover .hr { margin:11px 0 12px; }
  body.cover table.items { margin-top:14px; }
  body.cover table.items th { padding-bottom:7px; }
  body.cover table.items td { padding:6px 11px; }
  body.cover table.items .title { font-size:10px; margin-bottom:2px; }
  body.cover table.items .det { font-size:8.5px; line-height:1.45; }
  body.cover .summary { margin-top:12px; }
  body.cover .paysum { margin-top:13px; padding-top:9px; }
  body.cover .foot { margin-top:14px; padding-top:9px; }
</style>
</head>
<body>
  @php
      $acct = $invoice->corporateAccount;
      $rate = (int) round((float) config('cet.vat_rate') * 100);
      $paid = $invoice->status === 'paid';
      $vatOf = fn ($net) => round((float) $net * $rate / 100, 2);
  @endphp
  <table class="top">
    <tr>
      <td>
        @if($logo ?? null)<img src="{{ $logo }}" class="logo" alt="">@endif
        <div class="company">{{ $company['name'] ?: 'Central Executive Transfers Ltd' }}
          <div class="reg">
            @if($company['number'])Company No. {{ $company['number'] }}@endif
            @if($company['vat_number']) &nbsp;·&nbsp; VAT {{ $company['vat_number'] }}@endif
          </div>
        </div>
      </td>
      <td class="doc">
        <div class="kind">VAT Invoice</div>
        <table class="metatab">
          <tr><td class="k">Invoice No.</td><td class="v">{{ $invoice->invoice_number }}</td></tr>
          @if($acct?->account_code)<tr><td class="k">Account No.</td><td class="v">{{ $acct->account_code }}</td></tr>@endif
          <tr><td class="k">Issue date</td><td class="v">{{ $invoice->issued_at?->format('d M Y') }}</td></tr>
          <tr><td class="k">Period</td><td class="v">{{ $invoice->period_start?->format('d M') }} – {{ $invoice->period_end?->format('d M Y') }}</td></tr>
          <tr><td class="k">Payment due</td><td class="v">{{ $invoice->due_at?->format('d M Y') }}</td></tr>
        </table>
      </td>
    </tr>
  </table>
  <div class="hr"></div>

  <table class="parties">
    <tr>
      <td>
        <div class="plabel">From</div>
        <div class="pname">{{ $company['name'] ?: 'Central Executive Transfers Ltd' }}</div>
        @if($company['vat_number'])<div>VAT Reg. No. {{ $company['vat_number'] }}</div>@endif
        @if($company['address'])<div>{!! nl2br(e($company['address'])) !!}</div>@endif
        @php $contact = trim(implode(' · ', array_filter([$company['phone'] ?? '', $company['email'] ?? '']))); @endphp
        @if($contact)<div>{{ $contact }}</div>@endif
      </td>
      <td>
        <div class="plabel">Bill to</div>
        <div class="pname">{{ $acct?->name }}</div>
        @if($acct?->billing_address)<div>{!! nl2br(e($acct->billing_address)) !!}</div>@endif
        @if($acct?->vat_number)<div>VAT Reg. No. {{ $acct->vat_number }}</div>@endif
        @if($acct?->billing_email)<div>{{ $acct->billing_email }}</div>@endif
      </td>
    </tr>
  </table>

  <table class="items">
    <thead>
      <tr><th>Description</th><th class="num">Net</th><th class="num">VAT</th><th class="num">Total</th></tr>
    </thead>
    <tbody>
      @foreach($invoice->items as $item)
        @php $b = $item->booking; $net = (float) $item->amount; $v = $vatOf($net); @endphp
        <tr>
          <td>
            <div class="title">{{ $net < 0 ? 'Account credit' : 'Transfer' }}</div>
            <div class="det">
              {{ $item->description }}<br>
              @if($b?->pickup_at){{ $b->pickup_at->format('D d/m/Y H:i') }}@endif
              @if($b?->vehicleType) · {{ $b->vehicleType->name }}@endif
              @if($b?->passengers) · {{ $b->passengers }} {{ $b->passengers === 1 ? 'passenger' : 'passengers' }}@endif
              @if($b && filled($b->meta['lead_name'] ?? null)) · {{ $b->meta['lead_name'] }}@elseif($b?->customer?->name) · {{ $b->customer->name }}@endif
              @if($item->cost_code) · PO {{ $item->cost_code }}@endif
            </div>
          </td>
          <td class="num">£{{ number_format($net, 2) }}</td>
          <td class="num">£{{ number_format($v, 2) }}</td>
          <td class="num">£{{ number_format($net + $v, 2) }}</td>
        </tr>
      @endforeach
    </tbody>
  </table>

  <table class="summary">
    <tr>
      <td style="width:50%;padding-right:26px">
        <table class="vatsum">
          <thead><tr><th>VAT rate</th><th>Net</th><th>VAT</th><th>Gross</th></tr></thead>
          <tbody><tr><td>{{ $rate }}%</td><td>£{{ number_format($invoice->subtotal, 2) }}</td><td>£{{ number_format($invoice->vat_amount, 2) }}</td><td>£{{ number_format($invoice->total, 2) }}</td></tr></tbody>
        </table>
      </td>
      <td style="width:50%">
        <div class="totalbox">
          <table class="totals">
            <tr><td class="k">Subtotal (net)</td><td class="v">£{{ number_format($invoice->subtotal, 2) }}</td></tr>
            <tr><td class="k">VAT ({{ $rate }}%)</td><td class="v">£{{ number_format($invoice->vat_amount, 2) }}</td></tr>
            <tr><td class="k">Total incl. VAT</td><td class="v">£{{ number_format($invoice->total, 2) }}</td></tr>
            @if($paid)<tr><td class="k">Paid{{ $invoice->paid_at ? ' '.$invoice->paid_at->format('d M Y') : '' }}</td><td class="v">−£{{ number_format($invoice->total, 2) }}</td></tr>@endif
            <tr class="due"><td class="k">{{ $paid ? 'Paid in full' : 'Amount due' }}</td><td class="v">£{{ number_format($paid ? 0 : $invoice->total, 2) }}</td></tr>
          </table>
        </div>
      </td>
    </tr>
  </table>

  @unless($paid)
    <table style="width:100%;margin-top:18px;page-break-inside:avoid;border-top:1px solid #eee" class="payblock">
      <tr>
        <td style="width:50%;vertical-align:top;padding:12px 22px 0 0;font-size:10.5px;color:#333">
          <div style="font-weight:600;color:#111;margin-bottom:4px">Pay by bank transfer</div>
          Due by <b>{{ $invoice->due_at?->format('d M Y') }}</b> · reference <b>{{ $invoice->invoice_number }}</b>
          @if(!empty($bank))
            <table style="margin-top:6px;font-size:9.5px">
              @if(!empty($bank['name']))<tr><td style="padding:1px 14px 1px 0;color:#8a8a8a">Account name</td><td><b>{{ $bank['name'] }}</b></td></tr>@endif
              <tr><td style="padding:1px 14px 1px 0;color:#8a8a8a">Sort code</td><td><b>{{ $bank['sort_code'] }}</b></td></tr>
              <tr><td style="padding:1px 14px 1px 0;color:#8a8a8a">Account number</td><td><b>{{ $bank['account_number'] }}</b></td></tr>
            </table>
          @endif
        </td>
        <td style="width:50%;vertical-align:top;padding:12px 0 0;font-size:10.5px;color:#333">
          @if($invoice->payment_link)
            <div style="font-weight:600;color:#111;margin-bottom:4px">Or pay online by card</div>
            Invoice {{ $invoice->invoice_number }}@if($acct?->account_code) · Account {{ $acct->account_code }}@endif · {{ $invoice->issued_at?->format('d M Y') }}<br>
            <a href="{{ $invoice->payment_link }}" style="color:#000;text-decoration:underline;word-break:break-all">{{ $invoice->payment_link }}</a>
          @endif
        </td>
      </tr>
    </table>
  @endunless

  @if($footerNote)<div class="paysum">{!! nl2br(e($footerNote)) !!}</div>@endif

  <div class="foot">
    <b>{{ $company['name'] ?: 'Central Executive Transfers Ltd' }}</b>
    @if($company['operator_licence']) · Operator Licence {{ $company['operator_licence'] }}@endif
    @if($company['website']) · {{ $company['website'] }}@endif
    @if(config('cet.ico_registration_number')) · ICO {{ config('cet.ico_registration_number') }}@endif
  </div>
</body>
</html>
