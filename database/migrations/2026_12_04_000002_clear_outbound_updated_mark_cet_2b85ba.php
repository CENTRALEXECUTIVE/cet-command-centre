<?php

use App\Models\Booking;
use Illuminate\Database\Migrations\Migration;

/**
 * CET-2B85BA (outbound) was marked UPDATED in the customer's email although only the
 * return was edited (4 Dec 2026). Clear that mark; the return keeps its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }
        $b = Booking::where('reference', 'CET-2B85BA')->first();
        if ($b && isset($b->meta['last_edited_at'])) {
            $meta = $b->meta;
            unset($meta['last_edited_at']);
            $b->forceFill(['meta' => $meta])->save();
        }
    }

    public function down(): void {}
};
