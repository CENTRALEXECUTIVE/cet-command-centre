@extends('layouts.app')
@section('title', 'Invoice ' . $invoice->invoice_number)

@section('content')
    <h1 class="page-title">Invoice <span class="mono">{{ $invoice->invoice_number }}</span></h1>
    <p class="page-sub">{{ $invoice->corporateAccount?->name }} ·
        {{ $invoice->period_start?->format('d M Y') }} – {{ $invoice->period_end?->format('d M Y') }}
        · Due {{ $invoice->due_at?->format('d M Y') ?? '—' }}
        · @if($invoice->status === 'paid')<span class="badge badge-complete">Paid {{ $invoice->paid_at?->format('d M Y') }}</span>
          @elseif($invoice->isOverdue())<span class="badge badge-cancelled">Overdue · {{ $invoice->daysOverdue() }} days</span>
          @else<span class="badge badge-allocated">{{ ucfirst($invoice->status) }}</span>@endif</p>
    @if(session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if(auth()->user()->isAdmin())
        <div style="margin-bottom:12px">
            @if($invoice->isOutstanding())
                <form method="POST" action="{{ route('invoices.mark-paid', $invoice) }}" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin:0">@csrf
                    <label style="font-size:13px">Paid on <input type="date" name="paid_on" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}"></label>
                    <button class="btn btn-primary" style="padding:6px 14px">✅ Mark paid</button>
                    <span class="muted" style="font-size:12px">Nobody is emailed.</span>
                </form>
            @elseif($invoice->status === 'paid')
                <form method="POST" action="{{ route('invoices.mark-unpaid', $invoice) }}" style="margin:0" onsubmit="return confirm('Mark it unpaid again?')">@csrf
                    <button class="btn btn-ghost" style="padding:4px 10px;font-size:12px">Undo — mark unpaid</button></form>
            @endif
        </div>
    @endif

    <div class="card">
        <table>
            <thead><tr><th>Booking</th><th>Cost code</th><th class="right">Amount</th></tr></thead>
            <tbody>
                @foreach($invoice->items as $item)
                    <tr>
                        <td>{{ $item->description }}</td>
                        <td>{{ $item->cost_code ?? '—' }}</td>
                        <td class="right">£{{ number_format($item->amount, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <table style="margin-top:16px;max-width:320px;margin-left:auto">
            <tr><th>Subtotal</th><td class="right">£{{ number_format($invoice->subtotal, 2) }}</td></tr>
            <tr><th>VAT ({{ (int) (config('cet.vat_rate') * 100) }}%)</th><td class="right">£{{ number_format($invoice->vat_amount, 2) }}</td></tr>
            <tr><th>Total</th><td class="right"><strong>£{{ number_format($invoice->total, 2) }}</strong></td></tr>
        </table>
    </div>

    <a href="{{ route('invoices.pdf', $invoice) }}" target="_blank" class="btn btn-primary">Download PDF</a>
    <a href="{{ route('invoices.index') }}" class="btn btn-ghost">← All invoices</a>
@endsection
