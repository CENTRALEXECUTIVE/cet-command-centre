<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Directors, 18 Dec 2026: some drivers work for another company (Silverline: Naveed,
 * and his son Hamza Mazhar, both in an EQS). Their pay is settled with that company,
 * less what the company owes us for cover jobs. The directory gets a Company box.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('cover_drivers', 'company')) {
            Schema::table('cover_drivers', fn (Blueprint $t) => $t->string('company', 120)->nullable()->after('vehicle'));
        }
        if (app()->environment('testing')) {
            return;
        }

        // Only when exactly one directory entry matches, so the wrong driver is never moved.
        foreach ([['naveed%', null], ['%mazhar%', 'hamza%']] as [$like, $also]) {
            $q = DB::table('cover_drivers')->whereRaw('LOWER(name) LIKE ?', [$like]);
            if ($also) {
                $q->whereRaw('LOWER(name) LIKE ?', [$also]);
            }
            $ids = $q->pluck('id');
            if ($ids->count() === 1) {
                DB::table('cover_drivers')->where('id', $ids->first())->update(['company' => 'Silverline', 'vehicle' => 'Mercedes EQS', 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('cover_drivers', 'company')) {
            Schema::table('cover_drivers', fn (Blueprint $t) => $t->dropColumn('company'));
        }
    }
};
