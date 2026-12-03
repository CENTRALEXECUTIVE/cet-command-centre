<?php

use App\Models\Prospect;
use Illuminate\Database\Migrations\Migration;

/**
 * Directors, 3 Dec 2026: councils and public-sector passenger transport are not our
 * market. Close every such prospect not yet emailed so it's never sent anything.
 * Ones that already replied are left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }
        try {
            Prospect::where('status', 'new')->get()->filter->isNotTarget()->each(function (Prospect $p) {
                $p->forceFill(['status' => 'not_interested', 'next_action_at' => null,
                    'notes' => trim(($p->notes ? $p->notes."\n" : '').'Not our target market (councils / public passenger transport / care companies), directors 3 Dec 2026.')])->save();
            });
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('council prospects skipped: '.$e->getMessage());
        }
    }

    public function down(): void {}
};
