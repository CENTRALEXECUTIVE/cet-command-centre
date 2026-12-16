<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\Customer;
use App\Support\Phone;
use Illuminate\Console\Command;

/**
 * READ-ONLY. Lists stored international numbers that were saved in a broken form
 * before 16 Dec 2026 — chiefly "+353 (0)85…" style, which kept the 0 after the
 * country code for every country but the UK (+3530850…), so it can't be dialled or
 * WhatsApp'd. Shows what each should be; changes nothing. The office corrects them
 * by hand from the booking / customer page.
 *
 * Usage: php artisan cet:phone-audit
 */
class PhoneAudit extends Command
{
    protected $signature = 'cet:phone-audit';

    protected $description = 'List stored phone numbers saved in a broken international form (read-only)';

    public function handle(): int
    {
        $rows = [];

        Customer::query()->whereNotNull('phone')->select(['id', 'name', 'phone'])
            ->chunkById(500, function ($customers) use (&$rows) {
                foreach ($customers as $c) {
                    if ($fix = $this->fixFor($c->phone)) {
                        $rows[] = ['Customer #'.$c->id, $c->name, $c->phone, $fix];
                    }
                }
            });

        Booking::query()->where('meta', 'like', '%phone%')->select(['id', 'reference', 'meta'])
            ->chunkById(500, function ($bookings) use (&$rows) {
                foreach ($bookings as $b) {
                    foreach (['lead_phone', 'booker_phone', 'contact_override'] as $key) {
                        $v = $b->meta[$key] ?? null;
                        if (is_string($v) && ($fix = $this->fixFor($v))) {
                            $rows[] = ['Booking '.$b->reference, $key, $v, $fix];
                        }
                    }
                }
            });

        if ($rows === []) {
            $this->info('No stored numbers need correcting.');

            return self::SUCCESS;
        }

        $this->table(['Where', 'Name / field', 'Stored', 'Should be'], $rows);
        $this->warn(count($rows).' number(s) to check and correct by hand. Nothing was changed.');

        return self::SUCCESS;
    }

    /** The correct E.164 for a stored "+…" / "00…" number that differs from what's stored. */
    private function fixFor(?string $stored): ?string
    {
        $raw = trim((string) $stored);
        if (! preg_match('/^(\+|00)/', $raw)) {
            return null; // national / bare forms are read the same way they always were
        }
        $digits = preg_replace('/\D/', '', $raw);
        $asStored = '+'.(str_starts_with($raw, '00') ? substr($digits, 2) : $digits);
        $right = Phone::e164($raw);

        return $right !== null && $right !== $asStored ? $right : null;
    }
}
