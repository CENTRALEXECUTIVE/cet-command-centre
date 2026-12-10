<?php

use App\Models\PricingZone;
use App\Services\Pricing\QuoteService;
use Illuminate\Database\Migrations\Migration;

/**
 * Directors, 10 Dec 2026: "add S36 to the Sheffield zone, and everything I need in
 * there" (so Maj can check and edit on Settings → Zones). Every built-in zone is
 * present with at least its built-in postcodes. Merge only: postcodes the office
 * added stay, nothing is removed, no fare is touched. Skipped under testing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }

        foreach (QuoteService::zoneDefinitions() as $slug => $def) {
            $zone = PricingZone::firstOrNew(['slug' => $slug]);
            $have = array_map(fn ($p) => strtoupper(trim((string) $p)), (array) ($zone->postcode_prefixes ?? []));
            $merged = array_values(array_unique(array_merge($have, $def['prefixes'])));
            $zone->fill([
                'name' => $zone->exists ? $zone->name : $def['name'],
                'postcode_prefixes' => $merged,
                'is_active' => $zone->exists ? $zone->is_active : true,
            ])->save();
        }
    }

    public function down(): void
    {
        // Non-destructive.
    }
};
