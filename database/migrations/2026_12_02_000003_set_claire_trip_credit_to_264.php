<?php

use App\Models\Booking;
use App\Models\CustomerBalanceEntry;
use Illuminate\Database\Migrations\Migration;

/**
 * One-off (directors, 2 Dec 2026): the JELD-WEN return CET-14053A/B cost £220 + VAT
 * = £264 and was kept as credit, but £402 went on the account. Brings the trip's
 * credit to exactly £264 with a visible correction line. Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }
        try {
            $legs = Booking::whereIn('reference', ['CET-14053A', 'CET-14053B'])
                ->orWhereIn('external_reference', ['CET-14053A', 'CET-14053B'])->get();
            $first = $legs->sortBy('id')->first();
            if (! $first || ! $first->customer) {
                return;
            }
            $credited = (float) CustomerBalanceEntry::whereIn('booking_id', $legs->pluck('id'))
                ->where('reason', 'like', 'Credit from cancelled%')->sum('amount');
            $extra = round($credited - 264, 2);
            if ($extra > 0.009) {
                CustomerBalanceEntry::create([
                    'customer_id' => $first->customer_id,
                    'amount' => -$extra,
                    'reason' => 'Credit from cancelled CET-14053A and CET-14053B: correction, trip cost £264 (£220 + VAT)',
                    'booking_id' => $first->id,
                ]);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Claire credit fix skipped: '.$e->getMessage());
        }
    }

    public function down(): void {}
};
