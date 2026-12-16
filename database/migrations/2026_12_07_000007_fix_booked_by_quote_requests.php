<?php

use App\Models\Booking;
use App\Models\BookingAttempt;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * ONE-OFF data fix (7 Dec 2026): the 'Booked by' correction from the booking log covered
 * confirmed website bookings only; QUOTE REQUESTS had the same fault (CET-34EEF9: Oscar
 * Cetnarowski typed his own name, the job said "Booked by Marty Neese"). Same rule: the
 * name actually typed wins, on every leg. Customer records, prices, calendar untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing') || ! Schema::hasTable('booking_attempts')) {
            return;
        }
        BookingAttempt::where('outcome', 'quote_request')->whereNotNull('booking_id')->whereNotNull('customer_name')
            ->orderBy('id')->chunkById(200, function ($rows) {
                foreach ($rows as $a) {
                    $typed = trim((string) $a->customer_name);
                    $main = Booking::find($a->booking_id);
                    if (! $main || $typed === '') {
                        continue;
                    }
                    $legs = collect([$main])->merge($main->linked_booking_id ? [Booking::find($main->linked_booking_id)] : [])
                        ->merge(Booking::where('linked_booking_id', $main->id)->get())->filter()->unique('id');
                    foreach ($legs as $b) {
                        $meta = (array) $b->meta;
                        $old = trim((string) ($meta['booked_by'] ?? ''));
                        if ($old === '' || strcasecmp($old, $typed) === 0) {
                            continue;
                        }
                        $meta['booked_by'] = $typed;
                        if (isset($meta['driver_notes'])) {
                            $meta['driver_notes'] = str_replace('Booked by '.$old, 'Booked by '.$typed, (string) $meta['driver_notes']);
                        }
                        $b->forceFill([
                            'meta' => $meta,
                            'special_requests' => $b->special_requests !== null
                                ? str_replace('Booked by '.$old, 'Booked by '.$typed, (string) $b->special_requests) : null,
                        ])->saveQuietly();
                    }
                }
            });
    }

    public function down(): void
    {
    }
};
