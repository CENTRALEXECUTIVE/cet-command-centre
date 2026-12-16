<?php

namespace App\Mail;

use App\Models\Booking;
use App\Services\Payments\InvoicePdf;
use App\Services\Payments\VatService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Confirmation / receipt email to a CUSTOMER who booked through our own booking
 * system, in the shape ETO used: journey + customer + reservation + payment
 * status, the "important information" block, and a VAT invoice PDF attached.
 *
 * Only ever used for web bookings (source='web'), dispatched from the public
 * booking flow — never sent to ETO/imported customers.
 */
class BookingConfirmationMail extends Mailable
{
    use \App\Mail\Concerns\PinsMailer, Queueable, SerializesModels;

    public function __construct(
        public Booking $booking,
        public bool $paid = false,
        public ?string $payUrl = null,
        // An office-sent "your booking has been updated" copy (after an edit or
        // re-price) — same email, an "Updated" subject and banner. Never automatic.
        public bool $updated = false,
        // Unsaved legs for the New Booking form's preview (nothing is in the DB
        // yet), so a return previews as the same combined email it will send.
        public ?\Illuminate\Support\Collection $previewLegs = null,
        // The office's own pick of which legs say UPDATED (tick-boxes by the send
        // button). When given it wins over any detection: [] = tag nothing.
        ?array $markLegIds = null,
    ) {
        // The PVT LTD company sends through its own mailer, kept separate.
        if ($name = $booking->pvtMailer()) {
            $this->pinMailer($name);
        }
        // Which legs changed since the customer was last emailed, worked out NOW: the
        // send then saves a fresh snapshot, and a queued/late render must not lose it.
        if ($updated && ! $previewLegs) {
            $legs = $booking->tripBookings();
            // One email covers the whole trip, so the trip was last emailed at the
            // latest stamp on ANY leg (some paths only stamped the leg they were sent from).
            $tripSent = $legs->map(fn ($l) => $l->meta['customer_email_sent'] ?? null)->filter()->max();
            // The office's own edits say exactly which leg changed (set on save, cleared
            // on send): when any leg carries that mark, ONLY the marked legs are UPDATED.
            $marked = $legs->filter(fn ($l) => filled($l->meta['changed_for_customer'] ?? null));
            foreach ($legs as $leg) {
                if ($marked->isNotEmpty()) {
                    $this->legChanged[$leg->id] = $marked->contains(fn ($m) => $m->is($leg));
                } elseif (filled($snap = $leg->meta['customer_email_fingerprint'] ?? null)) {
                    $this->legChanged[$leg->id] = $snap !== $leg->customerFacingFingerprint();
                } elseif ($tripSent) {
                    // Emailed before snapshots: check the edit history since that email.
                    $this->legChanged[$leg->id] = $leg->customerFacingChangedSince(\Illuminate\Support\Carbon::parse($tripSent)->timezone(config('app.timezone')));
                }
            }
            if ($markLegIds !== null) {
                $ids = array_map('intval', $markLegIds);
                foreach ($legs as $leg) {
                    $this->legChanged[$leg->id] = in_array((int) $leg->id, $ids, true);
                }
            }
        }
    }

    /** Whether this leg will show UPDATED (also used to pre-tick the boxes on the booking page). */
    public function legIsChanged(Booking $b): bool
    {
        if (! $this->updated) {
            return false;
        }
        if (array_key_exists($b->id, $this->legChanged)) {
            return $this->legChanged[$b->id];
        }
        $lastSent = $b->meta['customer_email_sent'] ?? null;

        return filled($b->meta['last_edited_at'] ?? null)
            && (! $lastSent || \Illuminate\Support\Carbon::parse($b->meta['last_edited_at'])->gt(\Illuminate\Support\Carbon::parse($lastSent)));
    }

    /** @var array<int, bool> leg id => changed since the last customer email */
    public array $legChanged = [];

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new \Illuminate\Mail\Mailables\Address($this->booking->senderAddress(), $this->booking->senderName()),
            subject: (! $this->paid && ! $this->payUrl && ! empty($this->booking->meta['quote_request']) && (float) ($this->booking->quoted_price ?? 0) <= 0
                ? 'Central Executive Transfers quote request received '
                : ($this->updated ? 'Updated: Central Executive Transfers booking confirmation ' : 'Central Executive Transfers booking confirmation '))
                .($this->booking->external_reference ?: $this->booking->reference),
        );
    }

    public function content(): Content
    {
        $tipsLive = app(\App\Services\Payments\SquareTipService::class)->enabled();
        // VAT only when the office selected a VAT invoice. Otherwise the booking is
        // the sister company, Central Executive Transfers PVT LTD (NOT VAT
        // registered) — so no VAT number, no VAT split, just the price.
        $isVat = $this->booking->vatInvoiceRequested();

        // On a return trip the pay link charges the WHOLE trip (both legs) in one go,
        // even though this confirmation shows just this leg's fare — so pass the trip
        // total to explain the button ("covers your full return trip — £220").
        $group = $this->previewLegs ?? $this->booking->tripBookings();
        // A journey that's already FINISHED never appears in a new confirmation
        // (directors, 10 Dec 2026: a return added to a completed job is confirmed on
        // its own — the customer gets just the return's details and price).
        if (! $this->previewLegs && $this->booking->status !== \App\Enums\BookingStatus::Complete) {
            $group = $group->reject(fn ($b) => ! $b->is($this->booking) && $b->status === \App\Enums\BookingStatus::Complete)->values();
        }
        $tripPayTotal = null;
        if (! $this->paid && $this->payUrl && $group->count() > 1) {
            $outstanding = round($group->sum(fn ($b) => (float) ($b->transactionsAmountDue() ?? $b->amountPayable() ?? 0)), 2);
            $own = (float) ($this->booking->transactionsAmountDue() ?? $this->booking->amountPayable() ?? 0);
            $tripPayTotal = $outstanding > $own + 0.01 ? $outstanding : null;
        }

        // A return / multi-leg trip: show EVERY live journey (date order, the same
        // whichever leg it's sent from) and the TRIP money — each leg, total, paid,
        // remaining, VAT. Cancelled legs are listed apart and never charged.
        $trip = null;
        $all = $this->previewLegs ?? $this->booking->invoiceGroupBookings();
        $cancelledLegs = $all->count() > 1
            ? $all->filter(fn ($b) => in_array($b->status, [\App\Enums\BookingStatus::Cancelled, \App\Enums\BookingStatus::NoShow], true))->values()
            : collect();
        if ($group->count() > 1) {
            $legs = $group->sortBy(fn ($b) => $b->pickup_at?->timestamp ?? 0)->values();
            $isPair = $legs->count() === 2 && $legs->contains(fn ($b) => $b->is_return_leg);
            $title = fn ($b, $i) => $isPair ? ($b->is_return_leg ? 'Return journey' : 'Outbound journey') : 'Journey '.($i + 1);
            // "UPDATED" marks only the legs that changed: see legIsChanged().
            $vatNet = 0.0;
            $vatAmt = 0.0;
            foreach ($legs as $leg) {
                if ($leg->vatInvoiceRequested() && ($v = $leg->fareVatBreakdown())) {
                    $vatNet += (float) $v['net'];
                    $vatAmt += (float) $v['vat'];
                }
            }
            // VAT trips list each journey EX-VAT, then VAT, then the total (directors,
            // 11 Nov 2026: "£300 and £290, then VAT, then the total").
            $vatSvc = app(VatService::class);
            $stopRate = (float) (\App\Support\Surcharges::rates()['stopover'] ?? 0);
            $lineAmount = fn ($b) => (float) ($b->amountPayable() ?? 0);
            $lineNet = fn ($b) => $b->vatInvoiceRequested() ? (float) $vatSvc->fromGross($lineAmount($b))['net'] : $lineAmount($b);
            $trip = [
                'refs' => $legs->map(fn ($b) => $b->external_reference ?: $b->reference)->implode(' / '),
                'legs' => $legs->map(fn ($b, $i) => ['booking' => $b, 'title' => $title($b, $i), 'changed' => $this->legIsChanged($b)])->all(),
                'lines' => $legs->map(fn ($b, $i) => [
                    'label' => ($isPair ? ($b->is_return_leg ? 'Return' : 'Outbound') : 'Journey '.($i + 1)).' — '.($b->pickup_at?->format('D d M, H:i') ?? 'time not set'),
                    'amount' => $vatAmt > 0 ? $lineNet($b) : $lineAmount($b),
                    // Say what the price includes (4 Dec 2026: an added stop showed only as a bigger number).
                    'note' => ($n = count($b->viaStops())) && $stopRate > 0
                        ? 'incl. '.($n === 1 ? 'extra stop' : $n.' extra stops').' £'.number_format($n * $stopRate, 2).($vatAmt > 0 ? ' + VAT' : '')
                        : null,
                ])->all(),
                'total' => round($legs->sum(fn ($b) => (float) ($b->amountPayable() ?? 0)), 2),
                'due' => $due = round($legs->sum(fn ($b) => (float) ($b->transactionsAmountDue() ?? 0)), 2),
                'vat' => $vatAmt > 0 ? ['vat' => round($vatAmt, 2), 'net' => round($vatNet, 2)] : null,
            ];
            // Paid = total − what's still owed, so the three figures always add up
            // (summing each leg's ledger showed £295 paid on a £318 trip paid in full).
            $trip['paid'] = round(max(0.0, $trip['total'] - $due), 2);
            if ($trip['vat']) {
                // Subtotal = the ex-VAT lines; VAT = the rest, so the three always add up.
                $trip['subtotal'] = round(array_sum(array_column($trip['lines'], 'amount')), 2);
                $trip['vat_line'] = round($trip['total'] - $trip['subtotal'], 2);
                $trip['vat_rate'] = rtrim(rtrim(number_format($vatSvc->rate() * 100, 1), '0'), '.');
            }
        }

        return new Content(view: 'emails.booking-confirmation', with: [
            'trip' => $trip,
            'cancelledLegs' => $cancelledLegs,
            'booking' => $this->booking,
            'paid' => $this->paid,
            'payUrl' => $this->payUrl,
            'updated' => $this->updated,
            'tripPayTotal' => $tripPayTotal,
            'vat' => $isVat ? $this->booking->fareVatBreakdown() : null,
            'vatNumber' => $isVat ? app(VatService::class)->number() : null,
            'company' => \App\Support\InvoiceProfile::companyFor($isVat),
            'tipUrl' => $tipsLive ? $this->booking->tipUrl() : null,
        ]);
    }

    /**
     * Attach the invoice PDF ONLY once the booking is paid — a pending booking
     * gets just the confirmation + Pay now link, no invoice. (ETO only invoiced
     * after payment too.)
     */
    public function attachments(): array
    {
        if (! $this->paid) {
            return [];
        }

        $ref = $this->booking->external_reference ?: $this->booking->reference;

        // The premium Inter-set invoice (pdf.receipt) — the same design used for
        // the office copy and corporate invoices, so the customer's attachment
        // looks like a proper VAT/invoice document, not the old plain receipt.
        try {
            $pdf = app(InvoicePdf::class)->renderReceipt($this->booking);
        } catch (\Throwable) {
            return []; // never let a PDF hiccup block the confirmation email
        }

        return [
            Attachment::fromData(fn () => $pdf, 'Central Executive Transfers - Invoice '.$ref.'.pdf')
                ->withMime('application/pdf'),
        ];
    }
}
