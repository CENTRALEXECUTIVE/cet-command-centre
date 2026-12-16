<?php

use App\Models\Booking;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * ONE-OFF data fix (7 Dec 2026): Claire Green paid the £12 balance on CET-2B85BB by
 * card (stop added after £126 was paid from account credit), but the ledger never
 * counted it, so the job kept showing £12 owed. Put the payment in the ledger and mark
 * it paid. The emails for this payment count as already sent: directors asked that
 * nothing more goes to the customer or the office for it. Calendar untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing') || ! Schema::hasTable('bookings')) {
            return;
        }
        $b = Booking::where('reference', 'CET-2B85BB')->first();
        $pid = $b?->meta['square_payment']['id'] ?? null;
        if (! $b || ! $pid) {
            return;
        }
        $now = now()->toIso8601String();
        $b->forceFill(['meta' => array_merge($b->meta ?? [], [
            'paid_email_sent' => $b->meta['paid_email_sent'] ?? $now,
            'paid_email_for' => $pid,
            'office_email_paid_sent' => $b->meta['office_email_paid_sent'] ?? $now,
            'office_email_paid_for' => $pid,
            'payment_alert_for' => $pid,
        ])])->save();
        $b->fresh()->reconcileLedgerFromFarePaid();
    }

    public function down(): void
    {
    }
};
