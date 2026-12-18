<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The card payment link printed at the foot of a monthly account invoice (18 Dec 2026). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('invoices', 'payment_link')) {
            Schema::table('invoices', fn (Blueprint $t) => $t->string('payment_link', 500)->nullable()->after('pdf_path'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('invoices', 'payment_link')) {
            Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn('payment_link'));
        }
    }
};
