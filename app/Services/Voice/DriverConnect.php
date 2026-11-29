<?php

namespace App\Services\Voice;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Support\Phone;
use Illuminate\Support\Str;

/**
 * "Find my driver" for the AI phone agent (directors, 29 Nov 2026). A passenger
 * rang the masked line six times from a phone that wasn't on the booking and only
 * heard "could not connect". Now the agent finds today's booking from what the
 * caller tells it and puts them through to the driver.
 *
 * Privacy: a booking is only matched on the caller's own number, the booking
 * reference, or a name PLUS one more detail (flight, pickup place). The agent is
 * told the driver's first name, the pickup time and the status, never a number.
 */
class DriverConnect
{
    /** Live jobs a caller could be ringing about: not finished, pickup in the window. */
    private function liveBookings()
    {
        return Booking::with(['customer', 'driver'])
            ->whereNotIn('status', [BookingStatus::Complete->value, BookingStatus::Cancelled->value, BookingStatus::NoShow->value])
            ->whereBetween('pickup_at', [now()->subHours(8), now()->addHours(12)])
            ->orderBy('pickup_at')
            ->get();
    }

    /**
     * @param  array{name?:string, flight_number?:string, reference?:string, pickup_place?:string, pickup_time?:string}  $in
     * @return array<string, mixed>
     */
    public function find(array $in, ?string $callerId): array
    {
        $digits = fn ($n) => substr(preg_replace('/\D/', '', (string) $n), -9);
        $norm = fn ($v) => Str::lower(trim(preg_replace('/\s+/', ' ', (string) $v)));
        $caller = $digits($callerId);
        $name = $norm($in['name'] ?? '');
        $flight = strtoupper(preg_replace('/\s+/', '', (string) ($in['flight_number'] ?? '')));
        $ref = strtoupper(preg_replace('/\s+/', '', (string) ($in['reference'] ?? '')));
        $place = $norm($in['pickup_place'] ?? '');
        // "About twenty past eight": callers often don't know the flight number, but
        // always know roughly when they're being picked up. Within 45 minutes counts.
        $time = null;
        if (preg_match('/^(\d{1,2}):(\d{2})$/', trim((string) ($in['pickup_time'] ?? '')), $m)) {
            $time = now()->timezone(config('app.timezone'))->setTime((int) $m[1], (int) $m[2]);
        }

        $matches = $this->liveBookings()->filter(function (Booking $b) use ($digits, $norm, $caller, $name, $flight, $ref, $place, $time) {
            $numbers = array_filter([$b->customerContactNumber(), $b->customer?->phone, $b->calendarField('Contact No')]);
            $byNumber = strlen($caller) === 9 && in_array($caller, array_map($digits, $numbers), true);
            $byRef = $ref !== '' && in_array($ref, array_map('strtoupper', array_filter([$b->reference, $b->external_reference])), true);

            $names = $norm(implode(' ', array_filter([$b->displayCustomerName(), $b->customer?->name, $b->meta['lead_name'] ?? null, $b->meta['booked_by'] ?? null])));
            $byName = $name !== '' && collect(explode(' ', $name))->filter(fn ($w) => strlen($w) >= 3)
                ->contains(fn ($w) => str_contains($names, $w));
            $byFlight = $flight !== '' && strtoupper(preg_replace('/\s+/', '', (string) $b->flight_number)) === $flight;
            $byPlace = $place !== '' && strlen($place) >= 3 && str_contains($norm($b->pickup_address), $place);

            $byTime = $time && $b->pickup_at && abs($b->pickup_at->diffInMinutes($time, false)) <= 45;

            return $byNumber || $byRef || ($byName && ($byFlight || $byPlace || $byTime));
        })->values();

        if ($matches->isEmpty()) {
            return ['found' => false, 'say' => 'No live booking matches yet. Ask for the lead passenger\'s surname and either where they are being collected from or roughly what time. The flight number also works if they have it. If it still does not match, transfer to a director.'];
        }
        if ($matches->count() > 1) {
            return ['found' => false, 'several' => $matches->count(), 'say' => 'More than one booking matches. Ask for the flight number or the pickup place to narrow it down.'];
        }

        return $this->describe($matches->first());
    }

    /** What the agent may say about a matched booking. No phone numbers. */
    public function describe(Booking $b): array
    {
        $tz = config('app.timezone');

        return [
            'found' => true,
            'booking_key' => $b->id,
            'passenger_first_name' => Str::before(trim((string) $b->displayCustomerName()), ' '),
            'pickup_time' => $b->pickup_at?->copy()->timezone($tz)->format('H:i'),
            'pickup' => Str::limit((string) $b->pickup_address, 60),
            'status' => $b->trackingMessage(),
            'driver_first_name' => $b->driverPublicName(),
            'can_connect_to_driver' => $this->driverNumber($b) !== null,
        ];
    }

    /** The driver's real number in dialable form, or null. */
    public function driverNumber(Booking $b): ?string
    {
        return Phone::e164((string) $b->driverRealPhone()) ?: null;
    }

    /** Find a live booking by its key (only ever one the agent matched on this call). */
    public function booking(?int $key): ?Booking
    {
        return $key ? $this->liveBookings()->firstWhere('id', $key) : null;
    }
}
