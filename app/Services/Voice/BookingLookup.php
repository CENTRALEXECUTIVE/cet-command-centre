<?php

namespace App\Services\Voice;

use App\Enums\BookingStatus;
use App\Models\Booking;
use Illuminate\Support\Str;

/**
 * "Questions about my booking" for the AI phone agent (directors, 4 Dec 2026): what
 * time is my pickup, who is my driver, is it paid. The agent can READ a caller's own
 * upcoming booking and pass on change/cancel requests; it never changes anything.
 *
 * Privacy: a booking is only matched on the caller's own number, OR the booking
 * reference plus surname, OR the surname plus the pickup date. Never phone numbers,
 * registrations or other people's bookings.
 */
class BookingLookup
{
    /**
     * @param  array{reference?:string, surname?:string, pickup_date?:string}  $in
     * @return array<string, mixed>
     */
    public function find(array $in, ?string $callerId): array
    {
        $digits = fn ($n) => substr(preg_replace('/\D/', '', (string) $n), -9);
        $norm = fn ($v) => Str::lower(trim(preg_replace('/\s+/', ' ', (string) $v)));
        $caller = $digits($callerId);
        $ref = strtoupper(preg_replace('/\s+/', '', (string) ($in['reference'] ?? '')));
        $surname = $norm($in['surname'] ?? '');
        $date = null;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) ($in['pickup_date'] ?? '')))) {
            $date = trim((string) $in['pickup_date']);
        }

        $live = Booking::with(['customer', 'driver', 'vehicleType'])
            ->whereNotIn('status', [BookingStatus::Complete->value, BookingStatus::Cancelled->value, BookingStatus::NoShow->value])
            ->whereBetween('pickup_at', [now()->subHours(6), now()->addDays(120)])
            ->orderBy('pickup_at')->get();

        $matches = $live->filter(function (Booking $b) use ($digits, $norm, $caller, $ref, $surname, $date) {
            $numbers = array_filter([$b->customerContactNumber(), $b->customer?->phone]);
            $byNumber = strlen($caller) === 9 && in_array($caller, array_map($digits, $numbers), true);
            $names = $norm(implode(' ', array_filter([$b->displayCustomerName(), $b->customer?->name, $b->meta['lead_name'] ?? null, $b->meta['booked_by'] ?? null])));
            $nameOk = strlen($surname) >= 3 && str_contains($names, $surname);
            $refOk = $ref !== '' && in_array($ref, array_map('strtoupper', array_filter([$b->reference, $b->external_reference])), true);
            $dateOk = $date && $b->pickup_at && $b->pickup_at->copy()->timezone(config('app.timezone'))->format('Y-m-d') === $date;

            return $byNumber || ($refOk && $nameOk) || ($nameOk && $dateOk);
        })->values();

        if ($matches->isEmpty()) {
            return ['found' => false, 'say' => 'No booking matches yet. Ask for the booking reference and surname, or the surname and the date of the journey. If it still does not match, take a message or transfer.'];
        }

        return [
            'found' => true,
            'count' => $matches->count(),
            'bookings' => $matches->take(4)->map(fn (Booking $b) => $this->describe($b))->values()->all(),
            'note' => $matches->count() > 1 ? 'More than one booking: ask which journey they mean (by date).' : null,
        ];
    }

    /** What the agent may say about one booking. No numbers, no registrations. */
    public function describe(Booking $b): array
    {
        $tz = config('app.timezone');
        $short = fn ($a) => Str::limit(trim((string) preg_replace('/,\s*UK$/', '', (string) $a)), 70);
        $soon = $b->pickup_at && $b->pickup_at->lte(now()->addDay());
        $due = $b->unpaidCardAmount();

        return [
            'booking_key' => $b->id,
            'reference' => $b->external_reference ?: $b->reference,
            'pickup_date' => $b->pickup_at?->copy()->timezone($tz)->format('l j F Y'),
            'pickup_time' => $b->pickup_at?->copy()->timezone($tz)->format('H:i'),
            'pickup' => $short($b->pickup_address),
            'destination' => $short($b->destination_address),
            'vehicle' => $b->vehicleType?->name,
            'passengers' => $b->passengers,
            'flight' => $b->flight_number,
            'is_return_leg' => (bool) $b->is_return_leg,
            'status' => $b->trackingMessage(),
            // Driver first name only, and only close to the day (it can still change).
            'driver_first_name' => $soon ? $b->driverPublicName() : null,
            'driver_note' => $soon ? null : 'Driver details are sent before pickup; they can change until then.',
            'payment' => $due ? 'A balance of '.number_format($due, 2).' pounds is still to pay by card; the office sends a secure payment link.' : 'Nothing to pay before the journey.',
        ];
    }
}
