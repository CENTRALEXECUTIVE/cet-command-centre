<?php

use App\Models\Booking;
use App\Models\VehicleType;
use Illuminate\Database\Migrations\Migration;

/**
 * CET-E193A5 (8 Dec 2026 09:00, SMP S4 7UR → Manchester T2, 5 pax, minibus) is a cover job
 * for Silverline Ltd: the passengers are Silverline's, Silverline owes us £130 (cover
 * invoice), and the driver gets the full £130. Booked through the Claude API, which can't
 * set the cover operator, driver pay or payment type; the API's "account" choice also added
 * VAT (£156), so it's set back to the agreed £130 here. The flight line moves from the
 * driver-visible special requests to the office note. Nothing is sent to anyone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }
        $b = Booking::where('reference', 'CET-E193A5')->first();
        if (! $b || ! empty($b->meta['cover_for'])) {
            return;
        }
        $prev = Booking::whereNotNull('meta->cover_for')->where('id', '!=', $b->id)->latest('id')->get()
            ->first(fn ($x) => stripos((string) ($x->meta['cover_for']['name'] ?? ''), 'silverline') !== false);
        $meta = $b->meta ?? [];
        $meta['cover_for'] = array_filter([
            'name' => $prev->meta['cover_for']['name'] ?? 'Silverline Ltd',
            'email' => $prev->meta['cover_for']['email'] ?? null,
            'phone' => $prev->meta['cover_for']['phone'] ?? null,
            'amount' => 130,
        ], fn ($v) => $v !== null);
        $meta['payroll'] = array_merge($meta['payroll'] ?? [], ['pay' => 130]);
        unset($meta['vat_invoice_requested']);
        // The flight line is for the office only, not the driver's notes (directors, 7 Dec 2026).
        $special = trim((string) $b->special_requests);
        if ($special !== '' && stripos($special, 'EZY2229') !== false) {
            $meta['office_note'] = trim(($meta['office_note'] ?? '').' '.$special);
            $b->special_requests = null;
        }
        $minibus = VehicleType::where('slug', 'minibus-8')->value('id');
        $b->forceFill(array_filter([
            'meta' => $meta,
            'payment_method' => 'card',
            'quoted_price' => 130,
            'final_price' => 130,
            'vehicle_type_id' => $minibus,
        ], fn ($v) => $v !== null))->save();
        // Silverline / this job is NON-VAT (directors, 7 Dec 2026): bill it from PVT LTD.
        $b->fresh()->setVatInvoiceRequested(false);
    }

    public function down(): void {}
};
