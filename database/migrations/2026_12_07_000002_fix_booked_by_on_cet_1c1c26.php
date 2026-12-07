<?php

use App\Models\Booking;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * ONE-OFF data fix (7 Dec 2026): CET-1C1C26 was booked on the website by Abi Atkin
 * (LB Foster PA) for Jason Bowlin, but her email sits on TJ Curran's customer record,
 * so the job said "Booked by TJ Curran". The booking stays on that account record;
 * only the booker name is corrected. Calendar untouched. No schema change.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing') || ! Schema::hasTable('bookings')) {
            return;
        }
        $b = Booking::where('reference', 'CET-1C1C26')->first();
        if (! $b) {
            return;
        }
        $meta = (array) $b->meta;
        $meta['booked_by'] = 'Abi Atkin';
        if (isset($meta['driver_notes'])) {
            $meta['driver_notes'] = str_replace('Booked by TJ Curran', 'Booked by Abi Atkin', (string) $meta['driver_notes']);
        }
        $b->meta = $meta;
        $b->special_requests = str_replace('Booked by TJ Curran', 'Booked by Abi Atkin', (string) $b->special_requests);
        $b->save();
    }

    public function down(): void
    {
    }
};
