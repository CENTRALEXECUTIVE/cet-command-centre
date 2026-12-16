<?php

namespace App\Services\Tracking;

use App\Models\Booking;
use App\Models\DriverLocation;
use App\Support\Geo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * What the customer's tracking page says instead of a frozen dot (directors,
 * 4 Dec 2026): "Your driver is about 12 minutes away · updated 2 min ago", or
 * when GPS has dropped, "on the way · last seen near Glossop at 14:32".
 *
 * Free: the minutes are a straight-line estimate from the last ping (road factor
 * + average speed, no paid directions call); the place name comes from the free
 * postcodes.io reverse lookup, cached.
 */
class ArrivalEstimate
{
    public const STALE_MINUTES = 3;

    private const ROAD_FACTOR = 1.3;

    /** @return array{eta_minutes:?int, age_minutes:?int, stale:bool, near:?string, heading_to:?string, seen_at:?string} */
    public function for(Booking $booking, ?DriverLocation $ping): array
    {
        $out = ['eta_minutes' => null, 'age_minutes' => null, 'stale' => false, 'near' => null, 'heading_to' => null, 'seen_at' => null];
        if (! $ping) {
            return $out;
        }
        $age = (int) floor($ping->captured_at->diffInSeconds(now(), true) / 60);
        $out['age_minutes'] = $age;
        $out['seen_at'] = $ping->captured_at->copy()->timezone(config('app.timezone'))->format('H:i');
        $out['stale'] = $age >= self::STALE_MINUTES;

        $status = $booking->status->value;
        $target = $status === 'en_route' ? $booking->pickupCoords() : ($status === 'collected' ? $booking->dropoffCoords() : null);
        $out['heading_to'] = $status === 'en_route' ? 'pickup' : ($status === 'collected' ? 'dropoff' : null);

        if ($target && ! $out['stale']) {
            $miles = Geo::haversineMeters((float) $ping->latitude, (float) $ping->longitude, $target[0], $target[1]) / 1609.344 * self::ROAD_FACTOR;
            // Town driving is slower than motorway: ~20 mph under 3 miles, ~40 mph beyond.
            $mph = $miles < 3 ? 20 : 40;
            $out['eta_minutes'] = max(1, (int) round($miles / $mph * 60));
        }
        if ($out['stale']) {
            $out['near'] = $this->placeNear((float) $ping->latitude, (float) $ping->longitude);
        }

        return $out;
    }

    /** Town / area name for a point (postcodes.io, free, cached 6h by ~1km square). */
    public function placeNear(float $lat, float $lng): ?string
    {
        $key = 'track-near:'.round($lat, 2).','.round($lng, 2);

        return Cache::remember($key, now()->addHours(6), function () use ($lat, $lng) {
            try {
                $r = Http::timeout(3)->get('https://api.postcodes.io/postcodes', ['lon' => $lng, 'lat' => $lat, 'limit' => 1, 'radius' => 2000]);
                $p = $r->ok() ? ($r->json('result.0') ?? null) : null;
                if (! $p) {
                    return null;
                }
                $parish = (string) ($p['parish'] ?? '');
                if ($parish !== '' && ! str_contains(strtolower($parish), 'unparished')) {
                    return preg_replace('/,.*$/', '', $parish);
                }

                // A ward alone ("Howard Town") is hard to place: add the district ("High Peak").
                $ward = (string) ($p['admin_ward'] ?? '');
                $district = (string) ($p['admin_district'] ?? '');

                return trim($ward !== '' && $district !== '' && $ward !== $district ? $ward.', '.$district : ($ward ?: $district)) ?: null;
            } catch (\Throwable) {
                return null;
            }
        });
    }
}
