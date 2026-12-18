<?php

namespace App\Services\Payments;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Mail\InvoiceMail;
use App\Models\Booking;
use App\Models\CorporateAccount;
use App\Models\Invoice;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Generates VAT invoices for corporate account bookings. Completed account
 * journeys in a period that have not yet been invoiced are grouped per account
 * into a single invoice with line items, subtotal, VAT and total.
 */
class InvoiceService
{
    /**
     * Generate one invoice per account for completed, un-invoiced account
     * bookings within the period.
     *
     * @return Collection<int, Invoice>
     */
    public function generateForPeriod(CarbonInterface $start, CarbonInterface $end)
    {
        return CorporateAccount::where('is_active', true)->get()
            ->map(fn (CorporateAccount $account) => $this->generateForAccount($account, $start, $end))
            ->filter()
            ->values();
    }

    public function generateForAccount(CorporateAccount $account, CarbonInterface $start, CarbonInterface $end): ?Invoice
    {
        $bookings = Booking::where('corporate_account_id', $account->id)
            ->where('payment_method', PaymentMethod::Account->value)
            // Every account journey in the month (directors, 18 Dec 2026), not only ones a
            // driver tapped Complete on: a job left open still happened and must be billed.
            // Cancelled jobs are left off. No-shows stay on (chargeable under our terms).
            ->where('status', '!=', BookingStatus::Cancelled->value)
            // Never bill a job twice: not already on an invoice (marked paid included).
            ->whereNotIn('payment_status', ['invoiced', 'paid'])
            ->whereNotIn('id', \App\Models\InvoiceItem::query()->select('booking_id'))
            ->whereBetween('pickup_at', [$start, $end])
            ->get();

        if ($bookings->isEmpty()) {
            return null;
        }

        return DB::transaction(function () use ($account, $bookings, $start, $end) {
            // Corporate fares are stored NET; VAT is added on top (VatService is
            // the single place VAT is worked out, shared with public receipts).
            $subtotal = (float) $bookings->sum(fn (Booking $b) => (float) ($b->final_price ?? $b->quoted_price ?? 0));
            // Account credit already used on these jobs (a cancelled trip kept as credit,
            // 2 Dec 2026) is taken off, so the account is never billed for it twice.
            $vat = app(\App\Services\Payments\VatService::class);
            $credits = $bookings->mapWithKeys(fn (Booking $b) => [$b->id => \App\Services\Accounts\CustomerAccount::creditOn($b)])->filter(fn ($c) => $c > 0);
            $subtotal = max(0.0, $subtotal - $credits->sum(fn ($c) => $vat->fromGross($c)['net']));
            $totals = app(\App\Services\Payments\VatService::class)->fromNet($subtotal);

            $invoice = Invoice::create([
                'invoice_number' => $this->nextNumber(),
                'corporate_account_id' => $account->id,
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'subtotal' => $totals['net'],
                'vat_amount' => $totals['vat'],
                'total' => $totals['gross'],
                'status' => 'issued',
                'issued_at' => now()->toDateString(),
                'due_at' => now()->addDays($account->payment_terms_days ?? 30)->toDateString(),
            ]);

            foreach ($bookings as $booking) {
                $invoice->items()->create([
                    'booking_id' => $booking->id,
                    // The date has its own column on the invoice: not repeated here.
                    'description' => "{$booking->reference} — "
                        ."{$booking->pickup_address} to {$booking->destination_address}",
                    'cost_code' => $booking->cost_code,
                    'amount' => (float) ($booking->final_price ?? $booking->quoted_price ?? 0),
                ]);

                if ($c = $credits->get($booking->id)) {
                    $invoice->items()->create([
                        'booking_id' => $booking->id,
                        'description' => "{$booking->reference} — less account credit used (£".number_format($c, 2).' incl. VAT)',
                        'cost_code' => $booking->cost_code,
                        'amount' => -$vat->fromGross($c)['net'],
                    ]);
                }

                $booking->update(['payment_status' => 'invoiced']);
            }

            $this->ensurePaymentLink($invoice);
            $this->email($invoice->load(['corporateAccount', 'items']));

            return $invoice;
        });
    }

    /**
     * The invoice's card payment link, made once: titled "Invoice CET-2027-0001 ·
     * Account ACC59582 · 01 Feb 2027". Only for an unpaid invoice; silent when Square
     * isn't connected (the invoice still shows bank details).
     */
    public function ensurePaymentLink(Invoice $invoice): ?string
    {
        if (filled($invoice->payment_link ?? null) || ! $invoice->isOutstanding() || (float) $invoice->total <= 0) {
            return $invoice->payment_link ?? null;
        }
        $invoice->loadMissing('corporateAccount');
        $title = 'Invoice '.$invoice->invoice_number
            .($invoice->corporateAccount?->account_code ? ' · Account '.$invoice->corporateAccount->account_code : '')
            .' · '.($invoice->issued_at ?? now())->format('d M Y');
        try {
            $url = app(SquareBookingPaymentService::class)->createAccountInvoiceUrl((float) $invoice->total, $invoice->invoice_number, $title);
            if ($url) {
                $invoice->forceFill(['payment_link' => $url])->save();
            }

            return $url;
        } catch (\Throwable) {
            return null; // never block an invoice over the card link
        }
    }

    /** Auto-email the VAT invoice (with PDF attached) to the account. */
    public function email(Invoice $invoice): void
    {
        // Always render and store the PDF, even if there is no billing email.
        app(InvoicePdf::class)->store($invoice);

        $to = $invoice->corporateAccount?->billing_email;
        if (blank($to)) {
            return;
        }

        Mail::to($to)->send(new InvoiceMail($invoice->fresh()));
        $invoice->update(['emailed_at' => now()]);
    }

    private function nextNumber(): string
    {
        $year = now()->format('Y');
        $count = Invoice::whereYear('created_at', $year)->count() + 1;

        return sprintf('CET-%s-%04d', $year, $count);
    }
}
