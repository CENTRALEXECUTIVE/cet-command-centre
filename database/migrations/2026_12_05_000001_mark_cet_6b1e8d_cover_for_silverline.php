<?php

use App\Models\Booking;
use Illuminate\Database\Migrations\Migration;

/**
 * CET-6B1E8D (5 Dec 2026, Hogg Hall → S17 → S10) is a cover job for Silverline Ltd: the
 * passengers paid Silverline; Silverline owes us £60 (cover invoice). Booked through the
 * Claude API, which can't set the cover operator, so it's set here. Contact details are
 * copied from the last Silverline cover job, if any.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }
        $b = Booking::where('reference', 'CET-6B1E8D')->first();
        if (! $b || ! empty($b->meta['cover_for'])) {
            return;
        }
        $prev = Booking::whereNotNull('meta->cover_for')->where('id', '!=', $b->id)->latest('id')->get()
            ->first(fn ($x) => stripos((string) ($x->meta['cover_for']['name'] ?? ''), 'silverline') !== false);
        $meta = $b->meta ?? [];
        $meta['cover_for'] = array_filter([
            'name' => $prev->meta['cover_for']['name'] ?? 'Silverline Ltd',
            'email' => $prev->meta['cover_for']['email'] ?? null,
            'phone' => $prev->meta['cover_for']['phone'] ?? null,
            'amount' => 60,
        ], fn ($v) => $v !== null);
        $b->forceFill(['meta' => $meta])->save();
    }

    public function down(): void {}
};
