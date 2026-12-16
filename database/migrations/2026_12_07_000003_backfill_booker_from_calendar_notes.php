<?php

use App\Models\Booking;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * ONE-OFF data fix (7 Dec 2026, directors): many older jobs were filed with the LEAD
 * PASSENGER as the customer (e.g. Guillaume) while a PA (Claire, Jackie…) booked and
 * paid. Where the calendar notes say "Booked by X" and no booker is stored, store X as
 * the booker and the customer as the lead passenger, so invoices and payment alerts
 * name the person who pays. The customer record, prices, payments and the calendar
 * are NOT changed. Each fixed booking is marked meta['booker_backfilled']. No schema change.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing') || ! Schema::hasTable('bookings')) {
            return;
        }
        $fixed = 0;
        Booking::with(['calendarEvent', 'customer'])->whereHas('calendarEvent')->chunkById(200, function ($bookings) use (&$fixed) {
            foreach ($bookings as $b) {
                $meta = (array) $b->meta;
                if (filled($meta['booked_by'] ?? null) || filled($meta['booker_name'] ?? null)) {
                    continue;
                }
                $booker = self::bookerFrom((string) $b->calendarEvent?->description);
                $customer = trim((string) $b->customer?->name);
                if ($booker === null || $customer === '' || Booking::normaliseName($booker) === Booking::normaliseName($customer)) {
                    continue;
                }
                $meta['booked_by'] = $booker;
                $meta['lead_name'] = $meta['lead_name'] ?? $customer;
                $meta['booker_backfilled'] = true;
                $b->forceFill(['meta' => $meta])->saveQuietly();
                $fixed++;
            }
        });
        Log::info('Booker backfill from calendar notes', ['fixed' => $fixed]);
    }

    /** "Booked by Claire Green." → "Claire Green"; null unless it is clearly a name. */
    public static function bookerFrom(string $description): ?string
    {
        if (! preg_match('/booked\s+by[:\s]+([^\n,(*.·]+)/iu', $description, $m)) {
            return null;
        }
        $name = trim(preg_replace('/\s+/u', ' ', $m[1]));

        // "Booked by phone / email / the office" is how, not who.
        if (preg_match('/^(phone|telephone|email|e-mail|web|website|online|whatsapp|text|sms|office|the office|eto|admin|app|call)$/i', $name)) {
            return null;
        }

        return preg_match("/^[\\p{L}][\\p{L}' -]{1,58}$/u", $name) ? $name : null;
    }

    public function down(): void
    {
    }
};
