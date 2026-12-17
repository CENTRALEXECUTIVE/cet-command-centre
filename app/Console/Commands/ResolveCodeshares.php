<?php

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Services\Flight\FlightStatusClient;
use Illuminate\Console\Command;

/**
 * Find the real (operating) flight behind codeshare flight numbers, so the
 * Flightradar24 button opens the right plane: DL5980 is sold by Delta but flown by
 * Virgin as VS128, and Flightradar24 only knows VS128 (directors, 17 Dec 2026).
 * One lookup per flight number per booking (the free flight-data plan allows
 * ~100 a month); a no-op until a flight API key is saved in Settings.
 */
class ResolveCodeshares extends Command
{
    protected $signature = 'cet:resolve-codeshares {--limit=15 : most lookups per run}';

    protected $description = 'Look up the operating flight for upcoming codeshare flight numbers';

    public function handle(FlightStatusClient $flights): int
    {
        if (! $flights->configured()) {
            $this->line('No flight API key — skipped.');

            return self::SUCCESS;
        }

        $done = 0;
        $limit = (int) $this->option('limit');
        Booking::query()
            ->whereNotIn('status', [BookingStatus::Cancelled->value, BookingStatus::Complete->value, BookingStatus::NoShow->value])
            ->whereBetween('pickup_at', [now()->subHours(3), now()->addDays(3)])
            ->orderBy('pickup_at')
            ->get()
            ->each(function (Booking $b) use ($flights, &$done, $limit) {
                if ($done >= $limit) {
                    return false;
                }
                $fn = Booking::cleanFlightCode($b->displayFlightNumber());
                if ($fn === '' || (($b->meta['codeshare']['for'] ?? null) === $fn)) {
                    return; // no flight, or already looked up for this number
                }
                $lookup = $flights->operatingFlight($fn);
                if ($lookup === false) {
                    return; // API error / quota: try again next run
                }
                $b->recordCodeshare($lookup);
                $done++;
                if ($lookup) {
                    $this->line("{$b->reference}: {$fn} is flown as {$lookup}");
                }
            });

        $this->info("Looked up {$done} flight(s).");

        return self::SUCCESS;
    }
}
