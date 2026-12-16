<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VehicleType extends Model
{
    protected $fillable = [
        'name', 'slug', 'passenger_capacity', 'luggage_capacity',
        'affects_rotation', 'uses_third_party_driver', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'affects_rotation' => 'boolean',
            'uses_third_party_driver' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Where a vehicle type is offered (ETO-style, set per vehicle in Settings → Vehicles):
     *  - 'both'    = Frontend & backend: customers (website/widget) AND the office.
     *  - 'backend' = Backend only: the office booking screens, never customers.
     *  - 'off'     = hidden everywhere.
     * Customers only ever see is_active types, so 'both' = is_active. Backend-only is
     * stored in the vehicle_meta Setting (no migration). Estate defaults to backend-only
     * when switched off and never set (directors, 11 Nov 2026).
     */
    public const AVAILABILITY = [
        'both' => 'Frontend & backend (customers and office)',
        'backend' => 'Backend only (office)',
        'off' => 'Off (hidden everywhere)',
    ];

    public function availability(): string
    {
        if ($this->is_active) {
            return 'both';
        }
        $set = $this->metaOverrides()['availability'] ?? null;

        return in_array($set, ['backend', 'off'], true) ? $set : ($this->slug === 'estate' ? 'backend' : 'off');
    }

    /** Slugs the office can book although customers can't (Backend only). @return list<string> */
    public static function backendOnlySlugs(): array
    {
        return static::where('is_active', false)->get()
            ->filter(fn (self $vt) => $vt->availability() === 'backend')
            ->pluck('slug')->values()->all();
    }

    /**
     * What the ADMIN booking screens offer: Frontend & backend types plus the Backend
     * only ones. Customers (and corporate clients) keep the plain is_active list.
     */
    public function scopeForOffice(Builder $q, bool $isAdmin = true): Builder
    {
        $backend = $isAdmin ? self::backendOnlySlugs() : [];

        return $q->where(function (Builder $w) use ($backend) {
            $w->where('is_active', true);
            if ($backend) {
                $w->orWhereIn('slug', $backend);
            }
        });
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    /**
     * Office-editable overrides (tagline, hand luggage) stored in one Setting so
     * staff can change them from the Vehicles admin with no code or migration.
     *
     * @return array<string, mixed>
     */
    public function metaOverrides(): array
    {
        $all = (array) \App\Models\Setting::get('vehicle_meta', []);

        return (array) ($all[$this->slug] ?? []);
    }

    /** Max hand luggage shown on the booking cards — office override, else config, else 2. */
    public function handLuggageCapacity(): int
    {
        $override = $this->metaOverrides()['hand_luggage'] ?? null;
        if ($override !== null && $override !== '') {
            return max(0, (int) $override);
        }
        $map = (array) config('cet.hand_luggage_capacity', []);

        return (int) ($map[$this->slug] ?? 2);
    }

    /**
     * Bag "space" the car holds, counting a suitcase as 1.5 carry-ons. The E-Class
     * (2 suitcases + 2 carry-ons) = 5, so 0 suitcases + 5 carry-ons fits, and so do
     * 1 suitcase + 3 carry-ons and 2 + 2 (directors, 20 Nov 2026).
     */
    public function luggageSpace(): float
    {
        return (int) $this->luggage_capacity * 1.5 + $this->handLuggageCapacity();
    }

    /** Do these bags fit? Never more suitcases than the car takes; spare suitcase room holds carry-ons. */
    public function fitsLuggage(int $suitcases, int $carryOns): bool
    {
        return $suitcases <= (int) $this->luggage_capacity
            && ($suitcases * 1.5 + $carryOns) <= $this->luggageSpace() + 1e-9;
    }

    /**
     * Marketing photo for the public booking page, if one has been dropped in at
     * public/images/fleet/{slug}.{webp|png|jpg}. Returns null when there isn't
     * one yet, so the page falls back to a clean car silhouette.
     */
    public function photoUrl(): ?string
    {
        foreach (['webp', 'png', 'jpg', 'jpeg'] as $ext) {
            $rel = 'images/fleet/'.$this->slug.'.'.$ext;
            $path = public_path($rel);
            if (is_file($path)) {
                // Cache-bust on the file's mtime so a replaced photo shows at once.
                return asset($rel).'?v='.@filemtime($path);
            }
        }

        return null;
    }

    /** A van/minibus-shaped vehicle (for the silhouette + ribbons pricing). */
    public function isLargeVehicle(): bool
    {
        return str_starts_with((string) $this->slug, 'minibus') || $this->slug === 'v-class';
    }

    /** Whether this class is quote-only (Rolls/Luxury) rather than instant-priced. */
    public function isQuoteOnly(): bool
    {
        return in_array($this->slug, ['rolls-royce-ghost', 's-class'], true) || str_contains(strtolower($this->name), 'luxury');
    }

    /**
     * Mercedes S-Class (directors, 14 Dec 2026): OFFICE ONLY — customers never see
     * it (Backend only). Priced by hand (quote-only), allocated by hand (no rotation).
     * Never overrides an availability the office has since set in Settings → Vehicles.
     */
    public static function ensureSClass(): self
    {
        $vt = static::firstOrCreate(['slug' => 's-class'], [
            'name' => 'S Class', 'passenger_capacity' => 3, 'luggage_capacity' => 2,
            'affects_rotation' => false, 'uses_third_party_driver' => false, 'is_active' => false,
            'sort_order' => ((int) static::max('sort_order')) + 1,
        ]);
        $meta = (array) \App\Models\Setting::get('vehicle_meta', []);
        if (! isset($meta['s-class']['availability'])) {
            $meta['s-class'] = array_merge((array) ($meta['s-class'] ?? []), ['availability' => 'backend']);
            \App\Models\Setting::set('vehicle_meta', $meta, 'json', 'fleet');
        }

        return $vt;
    }

    /** Short marketing subtitle under the name on the booking cards. */
    public function tagline(): ?string
    {
        $override = $this->metaOverrides()['tagline'] ?? null;
        if (is_string($override) && trim($override) !== '') {
            return trim($override);
        }

        return match ($this->slug) {
            'executive' => 'Mercedes E-Class or similar',
            'estate' => 'Mercedes E-Class Estate or similar',
            'minibus-8' => 'Ford Tourneo, Mercedes Vito or similar',
            'minibus-8-xl' => 'Ford Tourneo, Mercedes Vito or similar',
            'v-class' => 'Mercedes V-Class',
            'rolls-royce-ghost' => 'Rolls-Royce',
            's-class' => 'Mercedes S-Class',
            default => null,
        };
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
