@extends('layouts.app')
@section('title', 'Invoices')

@section('content')
    <h1 class="page-title">Corporate invoices</h1>
    <p class="page-sub">Monthly VAT invoices for your <strong>corporate account clients</strong> (companies billed once a month for all their jobs — JELD-WEN, LB Foster, Forged Solutions, etc.). For a one-off customer use the <strong>receipt on the booking</strong>; for jobs you covered for another operator use <strong>Cover invoices</strong>.</p>

    @if(session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif

    @if(auth()->user()->isAdmin())
        <div class="card" style="margin-bottom:16px">
            <strong>Generate a month's invoices</strong>
            <p class="hint" style="margin:6px 0 10px">Rolls every account journey in the month (any status except cancelled; no-shows included) into one invoice per company. Jobs already invoiced are never added again. Runs automatically on the 1st — use this to invoice a month on demand.</p>
            <form method="POST" action="{{ route('invoices.generate') }}" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin:0">
                @csrf
                <input type="month" name="month" value="{{ now()->subMonthNoOverflow()->format('Y-m') }}" style="padding:8px 10px;border:1px solid var(--line);border-radius:8px">
                <button class="btn btn-primary" style="padding:8px 16px">Generate invoices</button>
            </form>
        </div>
    @endif

    @if(auth()->user()->isAdmin())
        <div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:12px">
            <div class="card" style="margin:0;padding:12px 16px"><div class="muted" style="font-size:12px">Outstanding</div><strong style="font-size:18px">£{{ number_format($outstandingTotal, 2) }}</strong> <span class="muted" style="font-size:12px">({{ $outstandingCount }})</span></div>
            <div class="card" style="margin:0;padding:12px 16px;{{ $overdueCount ? 'border-color:#b32020' : '' }}"><div class="muted" style="font-size:12px">Overdue</div><strong style="font-size:18px;{{ $overdueCount ? 'color:#b32020' : '' }}">£{{ number_format($overdueTotal, 2) }}</strong> <span class="muted" style="font-size:12px">({{ $overdueCount }})</span></div>
        </div>
        <div class="toolbar" style="margin-bottom:12px;display:flex;gap:6px;flex-wrap:wrap">
            @foreach(['all' => 'All', 'outstanding' => 'Outstanding', 'overdue' => 'Overdue', 'paid' => 'Paid'] as $k => $label)
                <a href="{{ route('invoices.index', $k === 'all' ? [] : ['show' => $k]) }}" class="btn {{ $show === $k ? 'btn-primary' : 'btn-ghost' }}" style="padding:6px 12px;font-size:13px">{{ $label }}</a>
            @endforeach
        </div>
    @endif

    <div class="card">
        @if($invoices->isEmpty())
            <p class="muted" style="margin:0">No corporate invoices yet. They appear here once generated — pick a month above and press <strong>Generate invoices</strong>, or wait for the automatic monthly run. If nothing generates, there were no corporate-account bookings that month (one-off and cash jobs aren't billed here).</p>
        @else
            <table>
                <thead><tr><th>Number</th><th>Account</th><th>Period</th><th>Total</th><th>Status</th><th>Due</th>@if(auth()->user()->isAdmin())<th></th>@endif</tr></thead>
                <tbody>
                    @foreach($invoices as $invoice)
                        <tr>
                            <td><a href="{{ route('invoices.show', $invoice) }}" class="mono">{{ $invoice->invoice_number }}</a></td>
                            <td>{{ $invoice->corporateAccount?->name }}</td>
                            <td>{{ $invoice->period_start?->format('M Y') }}</td>
                            <td>£{{ number_format($invoice->total, 2) }}</td>
                            @php $late = $invoice->isOverdue(); @endphp
                            <td><span class="badge badge-{{ $invoice->status === 'paid' ? 'complete' : ($late ? 'cancelled' : 'allocated') }}">{{ $late ? 'Overdue · '.$invoice->daysOverdue().'d' : ucfirst($invoice->status) }}</span>
                                @if($invoice->status === 'paid' && $invoice->paid_at)<span class="muted" style="font-size:12px">{{ $invoice->paid_at->format('d M') }}</span>@endif</td>
                            <td>{{ $invoice->due_at?->format('d M Y') }}</td>
                            @if(auth()->user()->isAdmin())
                                <td class="right">
                                    @if($invoice->isOutstanding())
                                        <form method="POST" action="{{ route('invoices.mark-paid', $invoice) }}" style="margin:0" onsubmit="return confirm('Mark {{ $invoice->invoice_number }} paid (£{{ number_format($invoice->total, 2) }})?')">@csrf
                                            <button class="btn btn-primary" style="padding:4px 10px;font-size:12px">✅ Mark paid</button></form>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div style="margin-top:16px">{{ $invoices->links() }}</div>
        @endif
    </div>
@endsection
