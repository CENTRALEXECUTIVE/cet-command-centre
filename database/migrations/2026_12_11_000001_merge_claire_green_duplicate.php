<?php

use App\Models\Customer;
use App\Services\Accounts\CustomerMerger;
use Illuminate\Database\Migrations\Migration;

/**
 * Directors, 11 Dec 2026: Claire Green (JELD-WEN) was on two records — #614 with her
 * email and #340 with no email or phone (old ETO import), so the duplicate finder
 * couldn't pair them. Merge #340 into #614 with the normal merger (bookings and credit
 * move across, #340 is retired, never deleted). Only runs if both records still look
 * exactly as checked; otherwise it does nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }
        $keep = Customer::find(614);
        $dup = Customer::find(340);
        if (! $keep || ! $dup
            || strtolower(trim((string) $keep->email)) !== 'cgreen@jeldwen.com'
            || trim((string) $dup->name) !== 'Claire Green'
            || filled($dup->email) || filled($dup->phone)) {
            return;
        }
        app(CustomerMerger::class)->mergeInto($keep, [$dup]);
    }

    public function down(): void
    {
        // Merges are not undone automatically.
    }
};
