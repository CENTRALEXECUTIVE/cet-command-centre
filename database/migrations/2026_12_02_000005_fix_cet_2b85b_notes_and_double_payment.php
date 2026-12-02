<?php

use App\Models\Booking;
use Illuminate\Database\Migrations\Migration;

/**
 * One-off (directors, 2 Dec 2026), CET-2B85BA / CET-2B85BB (Claire Green for Guillaume):
 *  - the notes become an office-only note (not on the customer email or driver job);
 *  - the automatic card line was ticked "paid" although account credit paid the fare,
 *    showing £276 paid on £138. Remove that unpaid-in-reality card line.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }
        try {
            foreach (Booking::with('payments')->whereIn('reference', ['CET-2B85BA', 'CET-2B85BB'])->get() as $b) {
                if (filled($b->special_requests)) {
                    $b->forceFill([
                        'meta' => array_merge($b->meta ?? [], ['office_note' => $b->special_requests]),
                        'special_requests' => null,
                    ])->save();
                }
                $credit = (float) $b->payments->where('status', 'paid')->filter(fn ($p) => ! empty($p->meta['credit']))->sum('amount');
                if ($credit + 0.01 >= (float) $b->amountPayable()) {
                    $b->payments->where('method', 'card')->filter(fn ($p) => blank($p->tide_reference) && empty($p->meta['online_seed']) && empty($p->meta['name']))
                        ->each->delete();
                }
                $b->fresh('payments')->reconcilePaymentStatusFromTransactions();
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('CET-2B85B fix skipped: '.$e->getMessage());
        }
    }

    public function down(): void {}
};
