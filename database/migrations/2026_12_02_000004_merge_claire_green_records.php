<?php

use App\Services\Accounts\CustomerMerger;
use Illuminate\Database\Migrations\Migration;

/**
 * One-off (directors, 2 Dec 2026): Claire Green (JELD-WEN) had two records because her
 * passengers' numbers (Bill's, then Guillaume's) were saved as hers. Join them into the
 * record holding her £264 credit and drop the passenger's number from it; each booking
 * keeps the number it was using.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }
        try {
            app(CustomerMerger::class)->mergeByEmail('cgreen@jeldwen.com', clearPhone: true);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Claire merge skipped: '.$e->getMessage());
        }
    }

    public function down(): void {}
};
