<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\Payments\InvoicePdf;
use App\Services\Payments\InvoiceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Corporate VAT invoices. Admins see all; corporate clients see only their own
 * account's invoices (Phase 4 portal foundation).
 */
class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $user->isCorporateClient(), 403);

        $query = Invoice::with('corporateAccount')->orderByDesc('issued_at');

        if ($user->isCorporateClient()) {
            $query->whereIn('corporate_account_id', $user->corporateAccounts->pluck('id'));
        }

        $show = in_array($request->query('show'), ['outstanding', 'overdue', 'paid'], true) ? $request->query('show') : 'all';
        $scoped = clone $query;
        match ($show) {
            'outstanding' => $query->outstanding(),
            'overdue' => $query->overdue(),
            'paid' => $query->where('status', 'paid'),
            default => null,
        };

        return view('invoices.index', [
            'invoices' => $query->paginate(20)->withQueryString(),
            'show' => $show,
            'outstandingTotal' => (float) (clone $scoped)->outstanding()->sum('total'),
            'outstandingCount' => (clone $scoped)->outstanding()->count(),
            'overdueTotal' => (float) (clone $scoped)->overdue()->sum('total'),
            'overdueCount' => (clone $scoped)->overdue()->count(),
        ]);
    }

    /**
     * Mark a monthly account invoice paid (directors, 18 Dec 2026). Its jobs show as paid
     * too. Office-only, and nobody is emailed.
     */
    public function markPaid(Request $request, Invoice $invoice): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate(['paid_on' => ['nullable', 'date', 'before_or_equal:today']]);
        if (! $invoice->isOutstanding()) {
            return back()->with('error', 'Invoice '.$invoice->invoice_number.' isn\'t outstanding.');
        }
        $invoice->update(['status' => 'paid', 'paid_at' => $data['paid_on'] ?? today()->toDateString()]);
        // Query-builder update: no booking events, so no "paid" emails fire.
        \App\Models\Booking::whereIn('id', $invoice->items()->pluck('booking_id'))
            ->where('payment_status', 'invoiced')->update(['payment_status' => 'paid']);

        return back()->with('status', 'Invoice '.$invoice->invoice_number.' marked paid (£'.number_format((float) $invoice->total, 2).').');
    }

    /** Undo a mistaken "Mark paid". */
    public function markUnpaid(Request $request, Invoice $invoice): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        if ($invoice->status !== 'paid') {
            return back();
        }
        $overdue = $invoice->due_at && $invoice->due_at->lt(today());
        $invoice->update(['status' => $overdue ? 'overdue' : 'issued', 'paid_at' => null]);
        \App\Models\Booking::whereIn('id', $invoice->items()->pluck('booking_id'))
            ->where('payment_status', 'paid')->update(['payment_status' => 'invoiced']);

        return back()->with('status', 'Invoice '.$invoice->invoice_number.' is unpaid again.');
    }

    /** Generate the monthly corporate VAT invoices for a chosen month, on demand. */
    public function generate(Request $request, InvoiceService $service): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = ! empty($data['month'])
            ? Carbon::createFromFormat('Y-m', $data['month'])->startOfMonth()
            : now()->subMonthNoOverflow()->startOfMonth();

        $generated = $service->generateForPeriod($month->copy()->startOfMonth(), $month->copy()->endOfMonth());

        return back()->with('status', $generated->count() > 0
            ? 'Generated '.$generated->count().' invoice(s) for '.$month->format('F Y').'.'
            : 'No corporate-account bookings to invoice for '.$month->format('F Y').' — nothing generated.');
    }

    public function show(Request $request, Invoice $invoice): View
    {
        $this->authoriseAccess($request, $invoice);
        $invoice->load(['corporateAccount', 'items.booking']);

        return view('invoices.show', compact('invoice'));
    }

    public function download(Request $request, Invoice $invoice, InvoicePdf $pdf): Response
    {
        $this->authoriseAccess($request, $invoice);

        return response($pdf->render($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=Invoice-{$invoice->invoice_number}.pdf",
        ]);
    }

    private function authoriseAccess(Request $request, Invoice $invoice): void
    {
        $user = $request->user();
        // Company invoices are for the office and that company only, never drivers.
        abort_unless($user->isAdmin() || $user->isCorporateClient(), 403);
        if ($user->isCorporateClient()
            && ! $user->corporateAccounts->pluck('id')->contains($invoice->corporate_account_id)) {
            abort(403);
        }
    }
}
