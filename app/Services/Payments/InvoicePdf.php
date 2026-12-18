<?php

namespace App\Services\Payments;

use App\Models\Booking;
use App\Models\Invoice;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;

/**
 * Renders a corporate VAT invoice to a PDF using dompdf and stores it on the
 * local disk. The stored path is recorded on the invoice for emailing/download.
 */
class InvoicePdf
{
    /** Absolute path to the bundled Inter TTFs used by the invoice template. */
    private function fontPath(): string
    {
        return base_path('resources/fonts');
    }

    /**
     * A dompdf configured to embed our bundled Inter font: a writable cache dir
     * under storage (shared hosting's vendor dir isn't writable) and a chroot that
     * lets it read the TTFs from resources/fonts.
     */
    private function makeDompdf(): Dompdf
    {
        $cache = storage_path('app/dompdf-fonts');
        if (! is_dir($cache)) {
            @mkdir($cache, 0775, true);
        }

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->setChroot([base_path(), sys_get_temp_dir(), $cache]);
        $options->set('fontDir', $cache);
        $options->set('fontCache', $cache);

        return new Dompdf($options);
    }

    public function render(Invoice $invoice): string
    {
        $invoice->loadMissing(['corporateAccount', 'items.booking.vehicleType', 'items.booking.customer']);

        $dompdf = $this->makeDompdf();
        $dompdf->setPaper('A4');
        // Unpaid and no card link yet (e.g. made before links existed): make one now.
        if ($invoice->isOutstanding() && blank($invoice->payment_link)) {
            app(InvoiceService::class)->ensurePaymentLink($invoice);
        }
        $acctBank = array_filter((array) config('cet.account_bank'));

        $dompdf->loadHtml(View::make('pdf.invoice', [
            'invoice' => $invoice,
            'logo' => $this->logoDataUri(),
            'fontDir' => $this->fontPath(),
            'company' => \App\Support\InvoiceProfile::company(),
            // The business-account bank the directors gave (18 Dec 2026), else Settings.
            'bank' => (! empty($acctBank['sort_code']) && ! empty($acctBank['account_number'])) ? $acctBank : \App\Support\InvoiceProfile::bank(),
            'footerNote' => \App\Support\InvoiceProfile::footerNote(),
        ])->render());
        $dompdf->render();
        // Page numbers on a multi-page invoice, so a long month reads in order.
        $canvas = $dompdf->getCanvas();
        if ($canvas->get_page_count() > 1) {
            $font = $dompdf->getFontMetrics()->getFont('Helvetica');
            $canvas->page_text($canvas->get_width() - 110, $canvas->get_height() - 28, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 8, [0.45, 0.45, 0.45]);
        }

        return $dompdf->output();
    }

    /**
     * Render a single-booking receipt (or VAT invoice, for account / VAT-invoice
     * jobs) to a PDF. Reuses the company/bank profile so it matches the corporate
     * invoices. Returns the raw PDF bytes.
     */
    /**
     * One combined invoice to an operator for SEVERAL cover jobs — a line per
     * booking with its own amount, then a grand total. Used when we've covered
     * multiple jobs for another company and bill them all on one invoice.
     *
     * @param  \Illuminate\Support\Collection<int, Booking>  $bookings
     */
    /**
     * The invoicing company for a combined cover invoice. A non-VAT cover invoice
     * is billed by the sister company Central Executive Transfers PVT LTD; a VAT
     * one by Central Executive Transfers Ltd. When $pvt is null it's derived from
     * the payment link already created for this invoice (a Stripe link => PVT LTD),
     * so the invoice's business name matches how the operator is being charged.
     *
     * @return array<string, string>
     */
    public function coverInvoiceCompany(?Booking $anchor, ?bool $pvt = null): array
    {
        $pvt ??= (($anchor?->meta['cover_payment_link']['provider'] ?? null) === 'stripe');

        return $pvt
            ? \App\Support\InvoiceProfile::companyFor(false) // PVT LTD, non-VAT
            : \App\Support\InvoiceProfile::company();         // Central Executive Transfers Ltd
    }

    /**
     * @param  bool|null  $pvt  Whether this is a NON-VAT cover invoice, billed by
     *   the sister company Central Executive Transfers PVT LTD. Null (default) =>
     *   derive it from the payment link the office created for this invoice: a
     *   Stripe link means non-VAT/PVT, anything else means the VAT company (Ltd).
     */
    public function renderCombinedCoverInvoice($bookings, ?bool $pvt = null): string
    {
        $bookings = $bookings->values();
        $first = $bookings->first();
        $operator = $first?->coverFor();

        // Match the invoice's business name to how it's being billed.
        $company = $this->coverInvoiceCompany($first, $pvt);

        $lines = $bookings->map(function (Booking $b) {
            $b->loadMissing('vehicleType');
            $amount = (float) ($b->coverForAmount() ?? 0);

            // Head each line with the PASSENGER name so the operator we're billing
            // can see exactly which of their jobs we covered.
            $title = 'Cover transfer — '.($b->displayName() ?: 'passenger');
            if (($w = $b->coverWaitingCharge()) > 0) {
                $title .= ' (incl. waiting £'.number_format($w, 2).')';
            }

            return ['title' => $title, 'detail' => $this->legDetail($b),
                'net' => $amount, 'vat' => 0.0, 'total' => $amount, 'paid' => false];
        })->all();

        $total = round(collect($lines)->sum('total'), 2);

        // A card payment link created for this cover invoice (stored on the anchor
        // booking), so the operator can pay the whole invoice online.
        $link = $first?->meta['cover_payment_link'] ?? null;
        $payLink = (is_array($link) && ($link['url'] ?? null)) ? $link['url'] : null;
        $invoiceNumber = (is_array($link) && ($link['reference'] ?? null)) ? $link['reference'] : 'CVR-'.now()->format('ymd-Hi');

        $dompdf = $this->makeDompdf();
        $dompdf->setPaper('A4');
        $dompdf->loadHtml(View::make('pdf.receipt', [
            'booking' => $first,
            'logo' => $this->logoDataUri(),
            'fontDir' => $this->fontPath(),
            'isCover' => true,
            'isVat' => false,
            'ratePercent' => 0,
            'lines' => $lines,
            'netTotal' => $total,
            'vatTotal' => 0.0,
            'grossTotal' => $total,
            'paymentsReceived' => 0.0,
            'balanceDue' => $total,
            'payLink' => $payLink,
            'attn' => null,
            'billedTo' => $operator['name'] ?? 'Operator',
            'customerEmail' => $operator['email'] ?? null,
            'customerPhone' => $operator['phone'] ?? null,
            'invoiceNumber' => $invoiceNumber,
            'issueDate' => now(),
            'paymentDue' => now()->addDays(14),
            'company' => $company,
            'footerNote' => \App\Support\InvoiceProfile::footerNote(),
        ])->render());
        $dompdf->render();

        return $dompdf->output();
    }

    public function renderReceipt(Booking $booking): string
    {
        $booking->loadMissing(['customer', 'vehicleType']);
        $cover = $booking->coverFor();
        $vat = app(\App\Services\Payments\VatService::class);
        $isVat = ! $cover && $booking->vatInvoiceRequested();
        $rate = $isVat ? $vat->rate() : 0.0;

        // Which journeys this invoice covers — the booking, its paired return leg,
        // and any bookings manually combined onto one invoice (addToInvoiceGroup),
        // so a return trip or a batch of jobs for one client reads as several lines.
        $legs = $booking->invoiceGroupBookings();
        if ($legs->isEmpty()) {
            $legs = collect([$booking]);
        }

        // Build a net/VAT/total line for each journey.
        $lines = $legs->map(function (Booking $b) use ($legs, $rate) {
            $net = (float) ($b->fareGross() ?? 0);
            $vatAmt = round($net * $rate, 2);
            $isReturn = $legs->count() > 1 && ($b->is_return_leg || ($legs->count() > 1 && $legs->last()->is($b)));
            $title = $legs->count() > 1 ? ($isReturn ? 'Return transfer' : 'Outbound transfer') : 'Transfer';

            return [
                'title' => $title,
                'detail' => $this->legDetail($b),
                'net' => $net,
                'vat' => $vatAmt,
                'total' => round($net + $vatAmt, 2),
                'paid' => $b->fareIsPaid(),
            ];
        })->all();

        $netTotal = round(collect($lines)->sum('net'), 2);
        $vatTotal = round(collect($lines)->sum('vat'), 2);
        $grossTotal = round($netTotal + $vatTotal, 2);
        // Paid legs are counted as having paid their NET (the standard price); the
        // VAT is then the outstanding balance on a VAT invoice — until the VAT is
        // settled (webhook / office), when it's counted as received too and the
        // invoice reads paid in full.
        $netPaid = round(collect($lines)->filter(fn ($l) => $l['paid'])->sum('net'), 2);
        // What was ACTUALLY taken online across the trip (15 Nov 2026: a web customer paid
        // £264 incl. VAT and the invoice said "£220 paid, £44 VAT due"). The online pay
        // link charges the VAT-inclusive amount, so honour the real figure. A return
        // records the whole-trip total on one leg; summing then capping at the invoice
        // total never double-counts.
        $onlinePaid = round($legs->sum(fn (Booking $b) => $b->onlinePaidTotal()), 2);
        $paymentsReceived = max($netPaid, $onlinePaid);
        if ($isVat && $booking->vatSettled()) {
            $paymentsReceived = max($paymentsReceived, round($netPaid + $vatTotal, 2));
        }
        $paymentsReceived = min($paymentsReceived, $grossTotal);

        if ($cover) {
            // A cover job is a simple invoice to the operator for the agreed amount.
            $amount = (float) ($booking->coverForAmount() ?? 0);
            $lines = [[
                'title' => 'Cover transfer'.(($w = $booking->coverWaitingCharge()) > 0 ? ' (incl. waiting £'.number_format($w, 2).')' : ''),
                'detail' => $this->legDetail($booking),
                'net' => $amount, 'vat' => 0.0, 'total' => $amount, 'paid' => false,
            ]];
            $netTotal = $amount;
            $vatTotal = 0.0;
            $grossTotal = $amount;
            $paymentsReceived = 0.0;
            $billedTo = $cover['name'];
            $billedEmail = $cover['email'];
        } else {
            // Bill the BOOKER (who paid), not the lead passenger. A corporate
            // account is still billed to the company. The lead passenger, when
            // different, appears as "Attn:" via $attn below. Contact details are the
            // booker's too (not the passenger's) so the invoice reaches who pays.
            $billedTo = $booking->customer?->corporateAccount?->name ?: $booking->bookerName();
            $billedEmail = $booking->bookerEmail();
        }

        // VAT invoice to a business → bill it to the business the customer gave on
        // the form (name / address / VAT number), so the invoice is reclaimable.
        $billToAddress = null;
        $billToVat = null;
        // The company details live on whichever leg the customer booked from — use them
        // for every leg's invoice (the return leg's invoice was billing the passenger).
        $vdLeg = $legs->first(fn (Booking $b) => is_array($b->meta['vat_details'] ?? null));
        if (! $cover && $isVat && $vdLeg) {
            $vd = $vdLeg->meta['vat_details'];
            $billedTo = trim((string) ($vd['name'] ?? '')) ?: $billedTo;
            $billToAddress = trim((string) ($vd['address'] ?? '')) ?: null;
            $billToVat = trim((string) ($vd['vat_number'] ?? '')) ?: null;
        }
        // The office's "Name on invoice" wins over every stored name.
        if (! $cover && filled($booking->meta['invoice_name'] ?? null)) {
            $billedTo = trim((string) $booking->meta['invoice_name']);
        }

        $dompdf = $this->makeDompdf();
        $dompdf->setPaper('A4');
        $dompdf->loadHtml(View::make('pdf.receipt', [
            'booking' => $booking,
            'logo' => $this->logoDataUri(),
            'fontDir' => $this->fontPath(),
            'isCover' => (bool) $cover,
            'isVat' => $isVat,
            'ratePercent' => (int) round($rate * 100),
            'lines' => $lines,
            'netTotal' => $netTotal,
            'vatTotal' => $vatTotal,
            'grossTotal' => $grossTotal,
            'paymentsReceived' => $paymentsReceived,
            'balanceDue' => round($grossTotal - $paymentsReceived, 2),
            'attn' => $cover ? null : $booking->displayName(),
            'billedTo' => $billedTo,
            'billToAddress' => $billToAddress,
            'billToVat' => $billToVat,
            'customerEmail' => $billedEmail,
            // Shown recognised to its country (e.g. +353 … for Ireland), not the raw
            // "00353…" the customer typed.
            'customerPhone' => \App\Support\Phone::display($cover ? ($cover['phone'] ?? null) : $booking->bookerPhone()),
            'invoiceNumber' => $booking->external_reference ?: $booking->reference,
            'issueDate' => now(),
            'paymentDue' => now()->addDays(14),
            // A VAT invoice is issued by the VAT-registered Ltd; a non-VAT customer
            // invoice is issued by the sister company (PVT LTD). Cover invoices to
            // operators stay on the main company.
            'company' => $cover
                ? \App\Support\InvoiceProfile::company()
                : \App\Support\InvoiceProfile::companyFor($isVat),
            'footerNote' => \App\Support\InvoiceProfile::footerNote(),
        ])->render());
        $dompdf->render();

        return $dompdf->output();
    }

    /** The CET logo as a base64 data URI for the PDF (embedded, no remote fetch). */
    private function logoDataUri(): ?string
    {
        foreach (['images/cet-logo.jpg', 'images/cet-logo.png'] as $rel) {
            $path = public_path($rel);
            if (is_file($path) && ($data = @file_get_contents($path)) !== false) {
                $mime = str_ends_with($rel, '.png') ? 'image/png' : 'image/jpeg';

                return 'data:'.$mime.';base64,'.base64_encode($data);
            }
        }

        return null;
    }

    /**
     * One journey's detail for the invoice line — compact (3 short lines) so a
     * return trip or a batch still fits on one page: reference + date, the route,
     * then vehicle / passengers / flight / meet & greet on one line.
     */
    private function legDetail(Booking $b): string
    {
        $ref = $b->external_reference ?: $b->reference;
        $date = $b->pickup_at?->format('d/m/Y H:i');
        $pickup = trim((string) $b->displayPickupAddress());
        $dropoff = trim((string) $b->displayDropoffAddress());

        // Keep the operator invoice line tight so a multi-job invoice fits one
        // page: reference + time, the route, and the vehicle only (flight / meet &
        // greet detail isn't needed to bill another operator).
        $pax = (int) $b->passengerCount();
        $extras = collect([
            $b->vehicleLabel(),
            $pax > 0 ? $pax.' '.($pax === 1 ? 'passenger' : 'passengers') : null,
        ])->filter()->implode(' · ');

        return collect([
            'Ref '.$ref.($date ? '  ·  '.$date : ''),
            ($pickup || $dropoff) ? $pickup.'  →  '.$dropoff : null,
            $extras ?: null,
        ])->filter()->implode("\n");
    }

    /** Render and store the PDF, returning the storage-relative path. */
    public function store(Invoice $invoice): string
    {
        $path = "invoices/{$invoice->invoice_number}.pdf";
        Storage::disk('local')->put($path, $this->render($invoice));
        $invoice->update(['pdf_path' => $path]);

        return $path;
    }
}
