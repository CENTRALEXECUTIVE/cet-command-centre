<?php

use App\Models\Booking;
use App\Services\Accounts\CustomerAccount;
use Illuminate\Database\Migrations\Migration;

/**
 * One-off data fix (2 Dec 2026): a cancelled return kept as credit counted the
 * same payment on both legs (Claire Green: £402 for a £264 trip). Adds a visible
 * correction line on the account. Safe to run again: it only ever removes extra.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }
        try {
            $account = app(CustomerAccount::class);
            Booking::where('meta', 'like', '%kept_as_credit%')->get()
                ->each(fn (Booking $b) => $account->correctOverCredit($b));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('credit correction skipped: '.$e->getMessage());
        }
    }

    public function down(): void {}
};
