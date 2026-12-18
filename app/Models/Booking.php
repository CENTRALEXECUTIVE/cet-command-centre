<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Booking extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    /** Per-instance memo for the paired airport-return lookup (see pairedAirportReturn). */
    private bool $pairedReturnLoaded = false;

    private ?self $pairedReturnCache = null;

    /** Per-instance memo for the ETO A/B return sibling (see etoSibling). */
    private bool $etoSiblingLoaded = false;

    private ?self $etoSiblingCache = null;

    protected $fillable = [
        'reference', 'customer_id', 'corporate_account_id', 'cost_code', 'corporate_reference',
        'vehicle_type_id', 'airport_id', 'journey_type', 'is_return_leg', 'linked_booking_id',
        'pickup_at', 'pickup_address', 'pickup_postcode', 'destination_address', 'destination_postcode',
        'flight_number', 'passengers', 'luggage', 'special_requests',
        'status', 'driver_id', 'vehicle_id', 'affected_rotation',
        'quoted_price', 'final_price', 'payment_method', 'payment_status',
        'source', 'source_system', 'external_reference', 'created_by', 'meta',
    ];

    /**
     * Saving a booking's meta from an instance loaded before an email was logged
     * must not wipe that history (see BookingEmailLog::preserve).
     */
    protected static function booted(): void
    {
        // A customer who owes us (or has credit) books: tell the office straight away (2 Dec 2026).
        static::created(function (self $booking) {
            try {
                $c = $booking->customer_id ? \App\Models\Customer::find($booking->customer_id) : null;
                $bal = $c ? $c->accountBalance() : 0.0;
                if (abs($bal) >= 0.01) {
                    $ref = $booking->reference;
                    [$title, $sev] = $bal < 0
                        ? ['⚠ '.$c->name.' owes £'.number_format(-$bal, 2).' and has booked '.$ref.'. Don\'t carry out the job until it\'s paid', 'critical']
                        : ['💷 '.$c->name.' has £'.number_format($bal, 2).' credit: use it on '.$ref, 'info'];
                    app(\App\Services\Watchdog\AdminAlerts::class)->notifyDirectors('customer_balance', $title, $title, $sev, $booking, null);
                }
            } catch (\Throwable $e) {
                // Never let an alert stop a booking being saved.
            }
        });

        // A moved pickup must move its queued reminder too (edited in the app OR
        // changed on the calendar) — never leave it on the old day.
        static::updated(function (self $booking) {
            if ($booking->wasChanged('pickup_at')) {
                try {
                    app(\App\Services\Messaging\BookingNotifier::class)->retimeQueuedReminders($booking);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('[reminders] retime failed: '.$e->getMessage());
                }
            }
        });

        static::saving(function (self $booking) {
            if ($booking->exists && $booking->isDirty('meta')) {
                \App\Support\BookingEmailLog::preserve($booking);
            }

            // Re-priced (or VAT toggled) after an online payment: the headline must
            // follow what's actually owed now — a £55-paid job raised to £100 is
            // part-paid (pending, £45 due), and lowering it back reads paid again.
            // A "VAT received" tick belongs to the OLD price's VAT. Once the job is
            // re-priced it's stale — keeping it credits VAT that was never taken on
            // the new price (CET-007A2C: £216 due, £151.20 paid, read £28.80 not
            // £64.80). The office re-ticks it if the new VAT really came in.
            if ($booking->exists && $booking->isDirty(['final_price', 'quoted_price'])
                && ! empty($booking->meta['vat_paid'])) {
                $meta = $booking->meta;
                unset($meta['vat_paid']);
                $booking->meta = $meta;
            }

            if ($booking->exists && $booking->onlinePaidTotal() > 0
                && in_array($booking->payment_status, ['paid', 'pending'], true)) {
                $vatBefore = (bool) (($booking->getOriginal('meta') ?? [])['vat_invoice_requested'] ?? false);
                $vatNow = (bool) ($booking->meta['vat_invoice_requested'] ?? false);
                if ($booking->isDirty(['final_price', 'quoted_price']) || $vatBefore !== $vatNow) {
                    $due = $booking->transactionsAmountDue();
                    $booking->payment_status = ($due === null || $due <= 0.009) ? 'paid' : 'pending';
                }
            }
        });
    }

    protected function casts(): array
    {
        return [
            'pickup_at' => 'datetime',
            'is_return_leg' => 'boolean',
            'masking_disabled' => 'boolean',
            'affected_rotation' => 'boolean',
            'passengers' => 'integer',
            'luggage' => 'integer',
            'quoted_price' => 'decimal:2',
            'final_price' => 'decimal:2',
            'status' => BookingStatus::class,
            'payment_method' => PaymentMethod::class,
            'meta' => 'array',
        ];
    }

    // ----- Relationships -------------------------------------------------

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function corporateAccount(): BelongsTo
    {
        return $this->belongsTo(CorporateAccount::class);
    }

    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class);
    }

    public function airport(): BelongsTo
    {
        return $this->belongsTo(Airport::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function linkedBooking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'linked_booking_id');
    }

    /** This booking's rotation-allocation log entries (whose turn, who did it, why). */
    public function rotationLogs(): HasMany
    {
        return $this->hasMany(\App\Models\RotationLog::class)->latest('id');
    }

    public function stops(): HasMany
    {
        return $this->hasMany(BookingStop::class)->orderBy('sequence');
    }

    /**
     * A hash of what the customer's confirmation shows for THIS leg. Saved when the
     * customer is emailed, so the "UPDATED" tag only marks a leg whose details really
     * differ from what they were sent (14 Dec 2026: editing only the return tagged the
     * untouched outbound UPDATED too).
     */
    public function customerFacingFingerprint(): string
    {
        $m = $this->meta ?? [];

        return md5(json_encode([
            $this->pickup_at?->copy()->timezone(config('app.timezone'))->format('Y-m-d H:i'),
            trim((string) $this->pickup_address), trim((string) $this->destination_address), $this->viaStops(),
            strtoupper(trim((string) $this->flight_number)), (int) $this->vehicle_type_id, (int) ($m['vehicle_count'] ?? 1),
            $this->passengerCount() ?? $this->passengers, $this->displaySuitcases(), $this->displayHandLuggage(),
            (int) ($m['child_seats'] ?? 0), (int) ($m['booster_seats'] ?? 0), (int) ($m['infant_seats'] ?? 0),
            ! empty($m['meet_greet']) || ! empty($m['meet_and_greet']),
            $this->fareAmount() !== null ? round((float) $this->fareAmount(), 2) : null,
            $this->payment_method?->value, trim((string) $this->displayCustomerName()),
            trim((string) $this->special_requests), $this->hourlyHours(),
        ]));
    }

    /**
     * For a leg emailed before snapshots existed: did anything the customer sees
     * change after $since? Read from the edit history (audit log), ignoring the
     * internal stamps that live in meta.
     */
    public function customerFacingChangedSince(\Carbon\CarbonInterface $since): bool
    {
        $cols = ['pickup_at', 'pickup_address', 'destination_address', 'flight_number', 'vehicle_type_id', 'passengers',
            'quoted_price', 'final_price', 'payment_method', 'special_requests', 'customer_id', 'journey_type'];
        $metaKeys = ['meet_greet', 'meet_and_greet', 'child_seats', 'booster_seats', 'infant_seats', 'vehicle_count', 'lead_name', 'hours'];
        $decode = fn ($v) => is_array($v) ? $v : (json_decode((string) $v, true) ?: []);
        // Compare VALUES, not formats: "110.00" = 110, '1' = true, null = 0 = '' (a re-save
        // of the edit form rewrites these without changing anything the customer sees).
        $norm = function ($v) {
            if (is_bool($v) || $v === null || $v === '' || $v === '0' || $v === '1' || $v === 0 || $v === 1) {
                return (bool) $v ? '1' : '';
            }
            if (is_numeric($v)) {
                return (string) round((float) $v, 2);
            }
            if (is_array($v)) {
                return json_encode($v);
            }
            $t = trim((string) $v);
            // Datetimes: compare to the minute.
            if (preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/', $t)) {
                return substr(str_replace('T', ' ', $t), 0, 16);
            }

            return $t;
        };

        foreach ($this->auditLogs()->where('action', 'updated')->where('created_at', '>=', $since)->get() as $log) {
            $old = (array) $log->old_values;
            $new = (array) $log->new_values;
            foreach ($cols as $c) {
                if (array_key_exists($c, $new) && $norm($old[$c] ?? null) !== $norm($new[$c] ?? null)) {
                    return true;
                }
            }
            if (array_key_exists('meta', $new)) {
                $om = $decode($old['meta'] ?? null);
                $nm = $decode($new['meta']);
                foreach ($metaKeys as $k) {
                    if ($norm($om[$k] ?? null) !== $norm($nm[$k] ?? null)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /** Note the customer was emailed now, with what this leg said at the time. */
    public function markCustomerEmailed(?string $sentAt = null): void
    {
        $meta = array_merge($this->meta ?? [], [
            'customer_email_sent' => $sentAt ?? now()->toIso8601String(),
            'customer_email_fingerprint' => $this->customerFacingFingerprint(),
        ]);
        unset($meta['changed_for_customer']);
        $this->forceFill(['meta' => $meta])->save();
    }

    /**
     * The office changed something the customer sees on THIS leg (edit / re-price).
     * The next "updated" email tags exactly these legs; sending clears it.
     */
    public function markChangedForCustomer(): void
    {
        $this->forceFill(['meta' => array_merge($this->meta ?? [], [
            'changed_for_customer' => now()->toIso8601String(),
        ])])->save();
    }

    /**
     * Intermediate stops (via points) for this journey — the places the driver
     * must travel to BETWEEN pickup and drop-off. Taken from the stops table
     * (structured) or, failing that, ETO's free-text "Via" field. Returns the
     * addresses in order.
     *
     * @return array<int, string>
     */
    public function viaStops(): array
    {
        $fromTable = $this->stops->pluck('address')
            ->map(fn ($a) => trim((string) $a))->filter()->values()->all();

        // THE OFFICE IS THE BOSS: once via stops have been edited in the app, the
        // office's list is authoritative — even when it's now empty (a via removed).
        // Never fall back to the calendar/import for it, so an edit can't be undone.
        if ($this->fieldEdited('via_stops')) {
            return $fromTable;
        }

        // 1) Structured stops from the booking form (the stops table).
        if ($fromTable) {
            return $fromTable;
        }

        // 2) Intake paths (Outlook / ETO email, paste-a-booking, the calendar
        //    description) store stops as a plain list in meta['stops'].
        $fromMeta = array_values(array_filter(array_map(
            fn ($s) => trim((string) (is_array($s) ? ($s['address'] ?? '') : $s)),
            (array) ($this->meta['stops'] ?? []),
        )));
        if ($fromMeta) {
            return $fromMeta;
        }

        // 3) The calendar event's own words — the operator's source of truth for a
        //    calendar/ETO booking that was never edited in the app. A via stop
        //    lives ONLY on the calendar ("• *Via:* …" or "• *Stop 1:* …" lines);
        //    read it straight from the description so the driver sees it without
        //    it having to be duplicated into a column first. The live calendar
        //    ranks ABOVE the old ETO import text: if both exist, the calendar (the
        //    thing the operator actually maintains) wins.
        if ($fromCalendar = $this->calendarViaStops()) {
            return $fromCalendar;
        }

        // 4) The ETO CSV import's free-text "Via" field (one or more, joined) —
        //    the last-resort fallback when there's no calendar event to read.
        $via = trim((string) ($this->meta['eto_via'] ?? ''));
        if ($via !== '') {
            return array_values(array_filter(array_map('trim', preg_split('/\s*[;\n]\s*/', $via))));
        }

        return [];
    }

    /**
     * Via stops parsed out of the linked calendar event's description — the
     * "Via" line (one or more places, ; or newline separated) and any numbered
     * "Stop N" lines, in order. Empty when there's no event or no such lines.
     *
     * @return array<int, string>
     */
    private function calendarViaStops(): array
    {
        $desc = (string) ($this->calendarEvent?->description ?? '');
        if ($desc === '') {
            return [];
        }

        $stops = [];

        // "• *Via:* A; B" — one line, possibly several places.
        if (preg_match('/Via\s*:\*?\s*([^\n]+)/i', $desc, $m)) {
            foreach (preg_split('/\s*;\s*/', trim(rtrim(trim($m[1]), '*'))) as $place) {
                $place = trim($place);
                if ($place !== '') {
                    $stops[] = $place;
                }
            }
        }

        // "• *Stop 1:* …" — numbered lines, kept in order.
        if (preg_match_all('/Stop\s*\d+\s*:\*?\s*([^\n]+)/i', $desc, $mm)) {
            foreach ($mm[1] as $place) {
                $place = trim(rtrim(trim($place), '*'));
                if ($place !== '') {
                    $stops[] = $place;
                }
            }
        }

        return $stops;
    }

    public function hasViaStops(): bool
    {
        return count($this->viaStops()) > 0;
    }

    /** How many via stops the driver has already reached (tapped through). */
    public function stopsReached(): int
    {
        return max(0, (int) ($this->meta['stops_reached'] ?? 0));
    }

    /** The next via stop the driver should travel to, or null if all are done. */
    public function nextViaStop(): ?string
    {
        return $this->viaStops()[$this->stopsReached()] ?? null;
    }

    /** True once every via stop has been reached (so drop-off/Complete is next). */
    public function allViaStopsReached(): bool
    {
        return $this->stopsReached() >= count($this->viaStops());
    }

    /** Advance the "reached" counter by one stop (capped at the total). */
    public function markStopReached(): void
    {
        $meta = $this->meta ?? [];
        $meta['stops_reached'] = min(count($this->viaStops()), $this->stopsReached() + 1);
        $this->forceFill(['meta' => $meta])->save();
    }

    /* ---- Per-stop arrive → wait → pick-up ----------------------------------
     * For a stop that's a PICK-UP on the way, the driver taps "Arrived at stop"
     * (starts a waiting clock) and later "Picked up" (stops it, advances). Both
     * timestamps are kept in meta['stop_events'][index] so the office can see how
     * long each stop took. */

    /**
     * A via stop on a RETURN leg is a drop-off, not a pick-up — so the second tap
     * (and the office record) reads "Dropped off" rather than "Picked up". The
     * arrive → wait → leave flow and the recorded times are identical either way.
     */
    public function stopIsDropOff(): bool
    {
        return (bool) $this->is_return_leg;
    }

    /** The verb for the second stop tap / record: "Dropped off" or "Picked up". */
    public function stopActionVerb(): string
    {
        return $this->stopIsDropOff() ? 'Dropped off' : 'Picked up';
    }

    /** The recorded events for one via stop (arrived_at / picked_up_at). */
    public function stopEvent(int $i): array
    {
        return (array) ($this->meta['stop_events'][$i] ?? []);
    }

    public function stopArrivedAt(int $i): ?\Illuminate\Support\Carbon
    {
        $at = $this->stopEvent($i)['arrived_at'] ?? null;

        return $at ? \Illuminate\Support\Carbon::parse($at) : null;
    }

    public function stopPickedUpAt(int $i): ?\Illuminate\Support\Carbon
    {
        $at = $this->stopEvent($i)['picked_up_at'] ?? null;

        return $at ? \Illuminate\Support\Carbon::parse($at) : null;
    }

    /** The stop the driver is currently working — the first not-yet-picked-up stop, or null when all done. */
    public function currentStopIndex(): ?int
    {
        foreach ($this->viaStops() as $i => $stop) {
            if ($this->stopPickedUpAt($i) === null) {
                return $i;
            }
        }

        return null;
    }

    /** Record the driver arriving at stop $i — starts its waiting clock. Idempotent. */
    public function markStopArrived(int $i, bool $gpsVerified = false): void
    {
        if ($this->stopArrivedAt($i)) {
            return;
        }
        $meta = $this->meta ?? [];
        $meta['stop_events'][$i]['arrived_at'] = now()->toIso8601String();
        $meta['stop_events'][$i]['arrived_gps'] = $gpsVerified;
        $this->forceFill(['meta' => $meta])->save();
    }

    /** Was the arrival at stop $i confirmed by GPS (vs. an unverified manual tap)? */
    public function stopArrivalGpsVerified(int $i): bool
    {
        return (bool) ($this->stopEvent($i)['arrived_gps'] ?? false);
    }

    /**
     * Check a driver's GPS against the PICKUP for marking "Arrived":
     *   'ok'          — within the (generous, 1-mile) arrival radius → allow,
     *   'far'         — location known and clearly miles away → BLOCK,
     *   'no_location' — the driver shared no GPS fix (location off/denied) → BLOCK
     *                   for a driver (they must turn location on to prove it),
     *   'unknown'     — OUR side couldn't geocode the pickup → allow (not the
     *                   driver's fault; don't punish them for our failure).
     *
     * Geocodes the pickup lazily and caches it in meta['geo']['pickup']. The
     * phone's own accuracy is added to the radius so a poor fix can't false-block.
     */
    public function checkDriverAtPickup(?float $lat, ?float $lng, ?float $accuracy = null): string
    {
        if ($lat === null || $lng === null) {
            return 'no_location'; // no fix → a driver can't prove they're here
        }

        $coords = $this->resolveEndCoords('pickup', $this->pickup_address);
        if ($coords === null) {
            return 'unknown'; // couldn't geocode the pickup → can't verify → allow
        }

        $radius = self::geofenceRadius($this->displayPickupAddress() ?: $this->pickup_address);
        $metres = \App\Support\Geo::haversineMeters($lat, $lng, $coords[0], $coords[1]);
        // Forgive a little GPS error, but CAP it at the radius so a wildly
        // imprecise fix (IP/cell-level accuracy of tens of km — location half-off)
        // can't make a faraway spot pass, e.g. completing at the airport when the
        // drop-off is Sheffield. A real driver at the point has good GPS.
        $slack = min((float) ($accuracy ?? 0), $radius);

        return $metres <= $radius + $slack ? 'ok' : 'far';
    }

    /**
     * How close the driver must be to an end to mark it. Normally the arrival
     * radius (1.5 mi); an AIRPORT gets a wider one (default 2.5 mi) because the
     * address geocodes to one point while terminals sit miles apart — "Heathrow"
     * vs dropping at Terminal 5 (Nov 2026: a driver couldn't complete). Still far
     * too tight to complete mid-route.
     */
    public static function geofenceRadius(?string $address): float
    {
        $radius = (float) config('cet.arrival_radius_metres', 2414);
        if ($address && \App\Support\AirportMatcher::isAirport($address)) {
            $radius = max($radius, (float) config('cet.airport_radius_metres', 4023));
        }

        return $radius;
    }

    /**
     * Same check for the DROP-OFF — used to stop a driver marking a job COMPLETE
     * miles from where it actually ends (e.g. mid-route). Returns 'no_location' /
     * 'far' / 'ok' / 'unknown' exactly like checkDriverAtPickup. Geocodes the
     * drop-off lazily into meta['geo']['dropoff'] and adds the phone's accuracy to
     * the radius so a poor fix can't false-block a genuine completion. Fails OPEN
     * (allows) when we can't geocode the drop-off — never the driver's fault.
     */
    public function checkDriverAtDropoff(?float $lat, ?float $lng, ?float $accuracy = null): string
    {
        if ($lat === null || $lng === null) {
            return 'no_location';
        }

        $coords = $this->resolveEndCoords('dropoff', $this->displayDropoffAddress() ?: $this->destination_address);
        if ($coords === null) {
            return 'unknown'; // couldn't geocode the drop-off → can't verify → allow
        }

        $radius = self::geofenceRadius($this->displayDropoffAddress() ?: $this->destination_address);
        $metres = \App\Support\Geo::haversineMeters($lat, $lng, $coords[0], $coords[1]);
        // Forgive a little GPS error, but CAP it at the radius so a wildly
        // imprecise fix (IP/cell-level accuracy of tens of km — location half-off)
        // can't make a faraway spot pass, e.g. completing at the airport when the
        // drop-off is Sheffield. A real driver at the point has good GPS.
        $slack = min((float) ($accuracy ?? 0), $radius);

        return $metres <= $radius + $slack ? 'ok' : 'far';
    }

    /**
     * Tell the office (via the alerts feed) that a driver was blocked from a
     * location-gated tap — so you can see who's trying to mark a job without
     * being there / without location on. Deduped so a mashed button can't spam.
     */
    /** What the driver's phone reports about location for this job. */
    public const LOC_STATES = ['granted', 'prompt', 'denied', 'off', 'unsupported'];

    /**
     * Record what the driver's phone says about location for this job (directors,
     * 17 Dec 2026: "how do I know if Zee declined it or already had it off?").
     * granted = allowed; prompt = not answered yet; denied = declined / blocked for
     * the site (the link can NEVER ask again: the phone's settings must change);
     * off = the phone's own location is switched off; unsupported = this browser
     * can't share location. The office is alerted when it turns denied/off/
     * unsupported on a live job (once per change).
     */
    public function recordLocationState(string $state): void
    {
        if (! in_array($state, self::LOC_STATES, true)) {
            return;
        }
        $was = $this->meta['loc_state']['state'] ?? null;
        $this->forceFill(['meta' => array_merge($this->meta ?? [], [
            'loc_state' => ['state' => $state, 'at' => now()->toIso8601String()],
        ])])->save();

        if ($state === $was || ! in_array($state, ['denied', 'off', 'unsupported'], true) || $this->status->isTerminal()) {
            return;
        }
        // Location is plainly working if this phone sent a GPS fix in the last 10 minutes
        // (directors, 18 Dec 2026: Tayyab set off, then got 'declined location'). A phone
        // reports a permission error when the page goes into the background; that's not
        // a decline, so no alert.
        $recentFix = \App\Models\DriverLocation::query()
            ->where(fn ($q) => $q->where('booking_id', $this->id)->when($this->driver_id, fn ($w) => $w->orWhere('driver_id', $this->driver_id)))
            ->where('captured_at', '>=', now()->subMinutes(10))->exists();
        if ($recentFix && $state === 'denied') {
            return;
        }
        $driver = $this->driver?->name ?? ($this->meta['driver_details']['name'] ?? 'The driver');
        [$title, $body] = match ($state) {
            'denied' => ['🚫 '.$driver.' has declined location for this job',
                'Location is blocked for the job link on their phone. The link cannot ask again, so it must be allowed in the phone\'s settings (iPhone: Settings → Location Services → Safari Websites → While Using; Android: padlock by the address → Permissions → Location → Allow), then reload the link.'],
            'off' => ['📴 '.$driver.'\'s phone location is switched off',
                'The phone\'s own location (GPS) is off, so nothing can be shared. Ask them to switch location on for the phone, then reload the link.'],
            default => ['⚠️ '.$driver.'\'s browser can\'t share location',
                'The link was opened in a browser that can\'t share location. Ask them to open it in Safari (iPhone) or Chrome (Android).'],
        };
        \App\Models\WatchdogEvent::log('location_blocked', $title, 'warning', $this, body: $body);
        app(\App\Services\Watchdog\AdminAlerts::class)->notify('location_blocked', $title, $body, 'warning', $this);
    }

    /** The office's one-line reading of the driver's location state, or null if none reported. */
    public function locationStateLabel(): ?string
    {
        $s = $this->meta['loc_state'] ?? null;
        if (! is_array($s) || empty($s['state'])) {
            return null;
        }
        $ago = isset($s['at']) ? \Illuminate\Support\Carbon::parse($s['at'])->diffForHumans() : '';

        return match ($s['state']) {
            'granted' => '✅ Location allowed',
            'prompt' => '⏳ Hasn\'t answered the location prompt yet',
            'denied' => '🚫 Declined location: must allow it in the phone\'s settings (the link can\'t ask again)',
            'off' => '📴 Phone location is switched off',
            'unsupported' => '⚠️ Browser can\'t share location: open the link in Safari or Chrome',
            default => null,
        }.($ago ? ' · '.$ago : '');
    }

    public function flagLocationBlocked(string $action, string $reason): void
    {
        $recent = \App\Models\WatchdogEvent::where('booking_id', $this->id)
            ->where('event_type', 'location_blocked')
            ->where('occurred_at', '>=', now()->subMinutes(5))
            ->exists();
        if ($recent) {
            return;
        }

        $driver = $this->driver?->name ?? 'The driver';
        // "Complete" is checked at the DROP-OFF; Arrived/POB at the pickup.
        $atDropoff = stripos($action, 'complete') !== false;
        $place = $atDropoff
            ? ($this->displayDropoffAddress() ?: $this->destination_address)
            : ($this->displayPickupAddress() ?: $this->pickup_address);
        $known = $this->meta['loc_state']['state'] ?? null;
        $why = $reason === 'no_location'
            ? match ($known) {
                'denied' => 'location declined on their phone',
                'off' => 'phone location switched off',
                default => 'location off',
            }
            : 'away from the '.($atDropoff ? 'drop-off' : 'pickup');
        $placeTxt = \Illuminate\Support\Str::limit((string) $place, 60, '');

        $title = '🚫 '.$driver.' blocked from '.$action.' — '.$why;
        $body = $reason === 'no_location'
            ? 'Their location was off, so '.$action.' was blocked. GPS has to be on.'
            : 'GPS put them away from '.$placeTxt.', so '.$action.' was blocked until they’re actually there.';

        // Feed row for the control tower...
        \App\Models\WatchdogEvent::log('location_blocked', $title, 'warning', $this, body: $body);
        // ...and push the office so a blocked driver is noticed in real time, not
        // only if someone's watching the feed. Deduped by the guard above.
        app(\App\Services\Watchdog\AdminAlerts::class)->notify('location_blocked', $title, $body, 'warning', $this);
    }

    /** Geocoded drop-off coordinates [lat, lng] from meta['geo']['dropoff'], or null. */
    public function dropoffCoords(): ?array
    {
        $geo = $this->meta['geo']['dropoff'] ?? null;

        return isset($geo[0], $geo[1]) ? [(float) $geo[0], (float) $geo[1]] : null;
    }

    /* ---- Turn-by-turn nav links (Waze / Google Maps) -----------------------
     * Prefer the EXACT geocoded coordinates so the driver is taken to the right
     * spot — a plain address search can match a same-named place miles away (a
     * different "Whitby's Fish & Chips" branch, say). Fall back to the address
     * text only when we have no coordinates. Uses the DISPLAY address so an
     * edited pickup/drop-off is honoured. */

    public function wazeUrl(string $which = 'pickup'): string
    {
        $coords = $which === 'dropoff' ? $this->dropoffCoords() : $this->pickupCoords();
        if ($coords) {
            return 'https://waze.com/ul?ll='.$coords[0].','.$coords[1].'&navigate=yes';
        }
        $addr = $which === 'dropoff' ? $this->displayDropoffAddress() : $this->displayPickupAddress();

        return 'https://waze.com/ul?q='.rawurlencode(\App\Support\What3Words::strip((string) $addr)).'&navigate=yes';
    }

    public function mapsUrl(string $which = 'pickup'): string
    {
        $coords = $which === 'dropoff' ? $this->dropoffCoords() : $this->pickupCoords();
        $dest = $coords
            ? $coords[0].','.$coords[1]
            : \App\Support\What3Words::strip((string) ($which === 'dropoff' ? $this->displayDropoffAddress() : $this->displayPickupAddress()));

        return 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode($dest);
    }

    /** Free what3words link for the pickup / drop-off, when the customer gave one. */
    public function what3wordsUrl(string $which = 'pickup'): ?string
    {
        return \App\Support\What3Words::url($which === 'dropoff' ? $this->displayDropoffAddress() : $this->displayPickupAddress());
    }

    /* ---- Timeline audit: how far each stamp was, and the set-off ETA -------- */

    /**
     * For a status-history GPS point, how far it was from where that step SHOULD
     * happen (pickup for on-the-way/arrived/POB, drop-off for complete), with a
     * pass/fail for the steps that must be AT the reference point. Null when we
     * have no GPS or no coordinates to compare against.
     *
     * @return array{miles: float, ref: string, expects: bool, far: bool}|null
     */
    public function pinDistanceMiles(?float $lat, ?float $lng, string $toStatus): ?array
    {
        if ($lat === null || $lng === null) {
            return null;
        }
        $atDropoff = $toStatus === 'complete';
        $coords = $atDropoff ? $this->dropoffCoords() : $this->pickupCoords();
        if ($coords === null) {
            return null;
        }

        $metres = \App\Support\Geo::haversineMeters($lat, $lng, $coords[0], $coords[1]);
        // Steps that must physically be AT the reference point.
        $expects = in_array($toStatus, ['arrived', 'collected', 'complete'], true);
        $radius = self::geofenceRadius($atDropoff ? $this->displayDropoffAddress() : $this->displayPickupAddress());

        return [
            'miles' => $metres / 1609.344,
            'ref' => $atDropoff ? 'drop-off' : 'pickup',
            'expects' => $expects,
            'far' => $expects && $metres > $radius,
        ];
    }

    /**
     * Work out the driver's ETA to the pickup at the moment they set off, from
     * their live position, and store it. Uses the free straight-line drive
     * estimate; geocodes the pickup once if needed.
     */
    public function recordEnRouteEta(?float $lat, ?float $lng): void
    {
        if ($lat === null || $lng === null) {
            return;
        }
        $coords = $this->pickupCoords();
        if ($coords === null) {
            $point = app(\App\Services\GeocodingService::class)->coords($this->pickup_address);
            if ($point) {
                $meta = $this->meta ?? [];
                $meta['geo']['pickup'] = $point;
                $this->forceFill(['meta' => $meta])->save();
            }
            $coords = $point;
        }
        if ($coords === null) {
            return;
        }

        $mins = \App\Support\Geo::estimateDriveMinutes($lat, $lng, $coords[0], $coords[1]);
        $meta = $this->meta ?? [];
        $meta['enroute'] = [
            'at' => now()->toIso8601String(),
            'drive_min' => $mins,
            'eta' => now()->addMinutes($mins)->toIso8601String(),
        ];
        $this->forceFill(['meta' => $meta])->save();
    }

    /** The ETA to the pickup computed when the driver set off, or null. */
    public function enRouteEta(): ?\Illuminate\Support\Carbon
    {
        $eta = $this->meta['enroute']['eta'] ?? null;

        return $eta ? \Illuminate\Support\Carbon::parse($eta) : null;
    }

    /** Estimated drive minutes to the pickup at set-off, or null. */
    public function enRouteDriveMinutes(): ?int
    {
        $m = $this->meta['enroute']['drive_min'] ?? null;

        return $m === null ? null : (int) $m;
    }

    /**
     * First time each milestone happened, keyed by status → Carbon.
     *
     * @return array<string, \Illuminate\Support\Carbon>
     */
    public function milestoneTimes(): array
    {
        $out = [];
        foreach ($this->statusHistory->sortBy('created_at') as $h) {
            if (! isset($out[$h->to_status]) && $h->created_at) {
                $out[$h->to_status] = $h->created_at;
            }
        }

        return $out;
    }

    /**
     * A warning when the live statuses look BATCHED (all clicked at the end)
     * rather than updated live — set off, arrived and POB landing within a couple
     * of minutes is physically impossible for a real journey. Null when it looks
     * genuine. This is the catch-all for short local jobs the geofence can't judge.
     */
    public function batchUpdateFlag(): ?string
    {
        $t = $this->milestoneTimes();
        if (! isset($t['en_route'], $t['arrived'], $t['collected'])) {
            return null;
        }
        $span = $t['en_route']->diffInSeconds($t['collected'], true);
        if ($span <= 120) {
            return 'Set off, arrived and passenger-on-board were all logged within 2 minutes — the statuses were likely updated in one go at the end, not live.';
        }

        return null;
    }

    /** Flag a batched-status job to the office feed, once. */
    public function flagBatchUpdate(): void
    {
        $reason = $this->batchUpdateFlag();
        if (! $reason) {
            return;
        }
        if (\App\Models\WatchdogEvent::where('booking_id', $this->id)->where('event_type', 'batch_updates')->exists()) {
            return;
        }
        \App\Models\WatchdogEvent::log(
            'batch_updates',
            '⚠️ '.($this->driver?->name ?? 'The driver').' — statuses look batch-updated, not live',
            'warning',
            $this,
            body: $reason,
        );
    }

    /** Geocoded coordinates [lat, lng] for via stop $i, from meta['geo']['stops'], or null. */
    public function stopCoords(int $i): ?array
    {
        $geo = $this->meta['geo']['stops'][$i] ?? null;

        return isset($geo[0], $geo[1]) ? [(float) $geo[0], (float) $geo[1]] : null;
    }

    /**
     * Check a driver's GPS position against via stop $i:
     *   'ok'      — inside the stop's geofence (safe to record arrival)
     *   'far'     — location known but NOT at the stop (block — this is the bug we
     *               guard against: tapping "arrived" while still at the pickup)
     *   'unknown' — can't verify (no GPS, or the stop couldn't be geocoded) → the
     *               caller falls back to allowing a manual tap.
     *
     * Geocodes the stop lazily via GeocodingService and caches it in meta['geo'].
     */
    public function checkDriverAtStop(int $i, ?float $lat, ?float $lng, ?float $accuracy = null): string
    {
        if ($lat === null || $lng === null) {
            return 'unknown'; // GPS not shared → manual fallback
        }

        $coords = $this->stopCoords($i);
        if ($coords === null) {
            $point = app(\App\Services\GeocodingService::class)->coords($this->viaStops()[$i] ?? null);
            $meta = $this->meta ?? [];
            $meta['geo']['stops'][$i] = $point; // cache (null too, so we don't retry every tap)
            $this->forceFill(['meta' => $meta])->save();
            $coords = $point;
        }
        if ($coords === null) {
            return 'unknown'; // couldn't geocode the stop → can't verify
        }

        $metres = \App\Support\Geo::haversineMeters($lat, $lng, $coords[0], $coords[1]);
        // Same buffer as pickup/drop-off (1.5 mi; airports 2.5 mi). It was a tight
        // 200 m, which blocked a driver at a Manchester Airport car-park stop
        // (9 Dec 2026): the address geocodes to one point, the car park is elsewhere.
        $radius = self::geofenceRadius($this->viaStops()[$i] ?? null);
        // Forgive a little GPS error, capped so a wild accuracy reading can't
        // widen the fence to the point it's meaningless.
        $tolerance = min((float) ($accuracy ?? 0), self::WAITING_GEOFENCE_M);

        return $metres <= $radius + $tolerance ? 'ok' : 'far';
    }

    /** Record the pick-up/departure at stop $i and advance to the next stop. Idempotent. */
    public function markStopPickedUp(int $i): void
    {
        if ($this->stopPickedUpAt($i)) {
            return;
        }
        $meta = $this->meta ?? [];
        // If "Arrived" was skipped, stamp it now too so the wait reads 0, not blank.
        $meta['stop_events'][$i]['arrived_at'] = $meta['stop_events'][$i]['arrived_at'] ?? now()->toIso8601String();
        $meta['stop_events'][$i]['picked_up_at'] = now()->toIso8601String();
        $meta['stops_reached'] = min(count($this->viaStops()), max($this->stopsReached(), $i + 1));
        $this->forceFill(['meta' => $meta])->save();
    }

    /** Seconds spent at stop $i: final (arrived→picked-up) or live (arrived→now). Null if not arrived. */
    public function stopWaitSeconds(int $i): ?int
    {
        $arrived = $this->stopArrivedAt($i);
        if (! $arrived) {
            return null;
        }
        $end = $this->stopPickedUpAt($i) ?? now();

        return max(0, $arrived->diffInSeconds($end));
    }

    /** Human wait like "4m" / "1h 05m" for stop $i, or null if not arrived yet. */
    public function stopWaitLabel(int $i): ?string
    {
        $s = $this->stopWaitSeconds($i);
        if ($s === null) {
            return null;
        }
        $m = intdiv($s, 60);

        return $m < 60 ? $m.'m' : intdiv($m, 60).'h '.str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT).'m';
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(BookingStatusHistory::class);
    }

    /**
     * ---- Waiting time -------------------------------------------------------
     * The customer gets a free grace period once the driver is AT the pickup;
     * only after it does billable waiting time start counting. Crucially the
     * clock is anchored to when the driver's GPS actually confirms them at the
     * pickup — NOT to the "Arrived" tap — so tapping Arrived from home (or
     * without sharing location) never starts the timer. The final billable
     * figure is frozen when the passenger boards.
     */

    /** How close to the pickup a GPS ping must be to count as "at the pickup". */
    public const WAITING_GEOFENCE_M = 200;

    /**
     * "How did you hear about us?" (directors, 12 Nov 2026) — asked on the website
     * booking form and recordable by the office, so the weekly sources report shows
     * which marketing actually brings bookings (social, Google, word of mouth…).
     */
    public const HEARD_ABOUT = [
        'google' => 'Google search', 'tiktok' => 'TikTok', 'instagram' => 'Instagram',
        'facebook' => 'Facebook', 'linkedin' => 'LinkedIn', 'recommended' => 'Recommended by someone',
        'used_before' => 'Used you before', 'company' => 'Through my company', 'other' => 'Other',
    ];

    /**
     * Where the customer heard about us: what they told us, else what the link they
     * came from says (a Google Ads click id, or utm_source=tiktok/instagram/facebook…).
     * Null when we simply don't know.
     */
    public function heardAboutKey(): ?string
    {
        $told = $this->meta['heard_about'] ?? null;
        if (is_string($told) && isset(self::HEARD_ABOUT[$told])) {
            return $told;
        }
        $m = (array) ($this->meta['marketing'] ?? []);
        if (filled($m['gclid'] ?? null) || filled($m['gbraid'] ?? null) || filled($m['wbraid'] ?? null)) {
            return 'google_ads';
        }
        if (filled($m['msclkid'] ?? null)) {
            return 'microsoft_ads';
        }
        if (filled($m['ttclid'] ?? null)) {
            return 'tiktok';
        }
        $src = strtolower((string) ($m['utm_source'] ?? ''));
        foreach (['tiktok' => 'tiktok', 'instagram' => 'instagram', 'ig' => 'instagram', 'facebook' => 'facebook',
                  'fb' => 'facebook', 'linkedin' => 'linkedin', 'google' => 'google'] as $needle => $key) {
            if ($src !== '' && str_contains($src, $needle)) {
                return $key;
            }
        }
        // Facebook/Instagram add fbclid to every link click (it can't tell the two apart).
        if (filled($m['fbclid'] ?? null)) {
            return 'meta';
        }
        // A website booking with no tag at all: plain Google search or typed in directly
        // (indistinguishable from inside the booking form).
        if (($this->source ?? null) === 'web') {
            return 'website';
        }

        return null;
    }

    /** The website page the booking form was opened from, e.g. "/manchester-airport-transfers". */
    public function bookedFromPage(): ?string
    {
        $p = $this->meta['marketing']['ref_page'] ?? null;

        return is_string($p) && $p !== '' ? $p : null;
    }

    /** The heard-about label for reports ("Google Ads" when only the ad click id says so). */
    public static function heardAboutLabel(?string $key): string
    {
        return match ($key) {
            'google_ads' => 'Google Ads',
            'microsoft_ads' => 'Microsoft Ads',
            'meta' => 'Facebook / Instagram (link)',
            'website' => 'Website (Google search or direct)',
            default => self::HEARD_ABOUT[$key] ?? 'Not asked / unknown',
        };
    }

    /** Minutes of free waiting the customer gets once the driver is at pickup. */
    public function waitingGraceMinutes(): int
    {
        // Airport pickups get 1 hour free after landing (directors, 7 Dec 2026, matching
        // what the website promises); every other pickup keeps the standard grace.
        if ($this->airport_id || \App\Support\AirportMatcher::isAirport((string) $this->pickup_address)) {
            return max(0, (int) config('cet.waiting_airport_grace_minutes', 60));
        }

        return max(0, (int) config('cet.waiting_grace_minutes', 15));
    }

    /**
     * When the driver marked ARRIVED at the pickup, from the audit trail. This
     * is only the EARLIEST the waiting clock could start — it isn't the anchor
     * on its own (see waitingStartedAt). Null until the driver has arrived.
     */
    public function arrivedAt(): ?\Illuminate\Support\Carbon
    {
        $history = $this->relationLoaded('statusHistory')
            ? $this->statusHistory
            : $this->statusHistory()->get();

        return $history->where('to_status', BookingStatus::Arrived->value)
            ->sortByDesc('created_at')->first()?->created_at;
    }

    /**
     * What actually happened on the ground, for the OFFICE (directors, 6 Dec 2026: "make
     * sure waiting time is recorded on all bookings so admin can see"). Straight from the
     * driver's taps, whether or not anything is charged: arrived at the pickup → passenger
     * on board, and each stop's arrive → continue. Times are UK local.
     *
     * @return list<array{where: string, from: ?string, to: ?string, minutes: ?int, open: bool}>
     */
    public function waitingLog(): array
    {
        $tz = config('app.timezone');
        $fmt = fn ($t) => $t?->copy()->timezone($tz)->format('H:i');
        $history = $this->relationLoaded('statusHistory') ? $this->statusHistory : $this->statusHistory()->get();
        $rows = [];
        $arrived = $this->arrivedAt();
        if ($arrived) {
            $pob = $history->where('to_status', BookingStatus::Collected->value)
                ->filter(fn ($h) => $h->created_at && $h->created_at->gte($arrived))->sortBy('created_at')->first()?->created_at;
            $end = $pob ?? ($this->status === BookingStatus::Arrived ? now() : null);
            $rows[] = ['where' => 'Pickup', 'from' => $fmt($arrived), 'to' => $fmt($pob),
                'minutes' => $end ? (int) floor($arrived->diffInSeconds($end, true) / 60) : null, 'open' => $pob === null && $end !== null];
        }
        foreach ($this->viaStops() as $i => $stop) {
            $in = $this->stopArrivedAt($i);
            if (! $in) {
                continue;
            }
            $out = $this->stopPickedUpAt($i);
            $rows[] = ['where' => 'Stop '.($i + 1).': '.\Illuminate\Support\Str::limit((string) $stop, 40), 'from' => $fmt($in), 'to' => $fmt($out),
                'minutes' => (int) floor(($this->stopWaitSeconds($i) ?? 0) / 60), 'open' => $out === null];
        }

        return $rows;
    }

    /** Geocoded pickup coordinates [lat, lng] from meta['geo'], or null. */
    public function pickupCoords(): ?array
    {
        $geo = $this->meta['geo']['pickup'] ?? null;

        return isset($geo[0], $geo[1]) ? [(float) $geo[0], (float) $geo[1]] : null;
    }

    /**
     * Geocode one end (pickup/dropoff) if we don't already have it, caching the
     * result. CRITICAL: a FAILED geocode is NOT cached as a permanent null — it
     * records a "tried at" timestamp and retries after a 10-minute cooldown. This
     * is what stops a one-off failure (e.g. the Google Maps key briefly missing or
     * over quota) from disabling a booking's location checks forever: once the key
     * works, the next tap or page view recovers the coordinates automatically.
     *
     * @return array{0: float, 1: float}|null
     */
    private function resolveEndCoords(string $key, ?string $address): ?array
    {
        $geo = $this->meta['geo'] ?? [];
        if (isset($geo[$key][0], $geo[$key][1])) {
            return [(float) $geo[$key][0], (float) $geo[$key][1]];
        }
        // Respect the retry cooldown so we don't geocode on every single tap.
        $triedAt = $geo[$key.'_tried_at'] ?? null;
        if ($triedAt !== null && \Illuminate\Support\Carbon::parse($triedAt)->gt(now()->subMinutes(10))) {
            return null;
        }

        $point = app(\App\Services\GeocodingService::class)->coords($address);
        $meta = $this->meta ?? [];
        $meta['geo'] = $meta['geo'] ?? [];
        if ($point) {
            $meta['geo'][$key] = $point;
            unset($meta['geo'][$key.'_tried_at']);
        } else {
            $meta['geo'][$key.'_tried_at'] = now()->toIso8601String(); // retry later, don't poison
        }
        $this->forceFill(['meta' => $meta])->save();

        return $point;
    }

    /**
     * Make sure both ends are geocoded (within the retry cooldown) — called when
     * the office opens a booking, so the Job timeline's distance checks and the
     * driver geofence recover as soon as the Maps key is working, even for
     * bookings created while it wasn't. Safe no-op when already geocoded.
     */
    public function ensureEndsGeocoded(): void
    {
        $this->resolveEndCoords('pickup', $this->pickup_address);
        $this->resolveEndCoords('dropoff', $this->displayDropoffAddress() ?: $this->destination_address);
    }

    /** True when neither end could be geocoded — so location checks can't run. */
    public function endsGeocoded(): bool
    {
        return $this->pickupCoords() !== null || $this->dropoffCoords() !== null;
    }

    /**
     * When the waiting clock actually starts: the first GPS ping that puts the
     * driver INSIDE the pickup geofence at or after the Arrived tap. Anchoring
     * to a confirmed-at-pickup position (not the tap) is what stops a driver who
     * taps "Arrived" at home from running up waiting time.
     *
     * If the pickup can't be geocoded we can't verify presence, so we fall back
     * to the Arrived tap — but ONLY when location is actually being shared (a
     * ping exists since arrival). No location shared → no confirmed start.
     * Null means "not confirmed at the pickup yet" (timer hasn't started).
     */
    public function waitingStartedAt(): ?\Illuminate\Support\Carbon
    {
        $arrived = $this->arrivedAt();
        if (! $arrived) {
            return null;
        }

        $pings = $this->driverLocations()
            ->where('captured_at', '>=', $arrived)
            ->orderBy('captured_at')->get();

        $pickup = $this->pickupCoords();
        if ($pickup !== null) {
            foreach ($pings as $p) {
                $m = \App\Support\Geo::haversineMeters((float) $p->latitude, (float) $p->longitude, $pickup[0], $pickup[1]);
                // Forgive a "little GPS error": widen the geofence by the ping's
                // own reported accuracy (capped), so a genuine arrival with a
                // slightly-off fix still counts — while a gross mismatch (tapped
                // Arrived from home, miles away) is still excluded.
                $tolerance = min((float) ($p->accuracy ?? 0), self::WAITING_GEOFENCE_M);
                if ($m <= self::WAITING_GEOFENCE_M + $tolerance) {
                    return $p->captured_at;
                }
            }

            return null; // arrived, but never confirmed anywhere near the pickup
        }

        // No coords to check against — trust the tap only if location is live.
        return $pings->isNotEmpty() ? $arrived : null;
    }

    /** True once the driver's GPS has confirmed them at the pickup. */
    public function waitingConfirmedAtPickup(): bool
    {
        return $this->waitingStartedAt() !== null;
    }

    /**
     * When billable waiting actually starts counting from: the SCHEDULED pickup
     * time — never the driver's arrival. Drivers are expected to arrive early, and
     * that early time is theirs to give, not the customer's to pay for. So the
     * clock is anchored at the pickup time; only if the driver arrives AFTER the
     * pickup time does their (later) arrival become the anchor, since they weren't
     * there to be kept waiting before that. Null until GPS confirms them present.
     */
    public function waitingChargeAnchor(): ?\Illuminate\Support\Carbon
    {
        $start = $this->waitingStartedAt();
        if (! $start) {
            return null;
        }

        // Later of {scheduled pickup, confirmed arrival}. Early arrival → pickup
        // time wins; late arrival → arrival wins.
        return ($this->pickup_at && $this->pickup_at->gt($start)) ? $this->pickup_at : $start;
    }

    /**
     * Billable waiting minutes so far (whole minutes past the grace period),
     * measured from the pickup-time anchor (see waitingChargeAnchor) to $at
     * (default now). 0 while inside the grace period, before the pickup time,
     * before arrival, or before GPS confirms presence.
     */
    public function waitingBillableMinutes(?\Illuminate\Support\Carbon $at = null): int
    {
        $anchor = $this->waitingChargeAnchor();
        if (! $anchor) {
            return 0;
        }
        $elapsed = $anchor->diffInMinutes($at ?? now());
        $billable = (int) max(0, $elapsed - $this->waitingGraceMinutes());

        // Safety cap: if a driver FORGETS to progress the job (never taps POB /
        // Complete), the clock would otherwise run for hours/days and invent an
        // absurd charge (e.g. £4,800). Cap the AUTO figure at a sane maximum; a
        // genuinely longer wait can be set by hand (setWaitingMinutes), which is
        // read straight from meta and isn't capped here.
        $cap = (int) config('cet.waiting_max_auto_minutes', 180);

        return $cap > 0 ? min($billable, $cap) : $billable;
    }

    /**
     * Manually set (or clear) the billable waiting minutes for this job — the
     * office override, usable at any time, including after the job is completed.
     * Pass null to remove the override and fall back to the automatic figure.
     * Stored in meta['waiting']['billable_minutes'] so recordedWaitingMinutes()
     * (and therefore the charge) uses it verbatim, uncapped.
     */
    public function setWaitingMinutes(?int $minutes): void
    {
        $meta = $this->meta ?? [];
        if ($minutes === null) {
            unset($meta['waiting']);
        } else {
            $meta['waiting'] = array_merge($meta['waiting'] ?? [], [
                'billable_minutes' => max(0, $minutes),
                'grace_minutes' => $this->waitingGraceMinutes(),
                'manual' => true,
                'recorded_at' => now()->toIso8601String(),
            ]);
        }
        $this->forceFill(['meta' => $meta])->save();
    }

    /** The billable waiting minutes recorded when the passenger boarded, if any. */
    public function recordedWaitingMinutes(): ?int
    {
        $v = $this->meta['waiting']['billable_minutes'] ?? null;

        return $v === null ? null : (int) $v;
    }

    /* ---- Waiting-time CHARGE ------------------------------------------------
     * Waiting is free for the grace period (15 min), then for any minutes the
     * customer already paid for (the "waiting time included" tick-box). Only
     * beyond BOTH does a charge apply, at the vehicle's hourly rate pro-rated per
     * minute. Uses the frozen pickup waiting once recorded, else the live figure. */

    /** Minutes of waiting the customer has already paid for (the tick-box). */
    public function waitingIncludedMinutes(): int
    {
        $info = $this->waitingTimeInfo();

        return $info !== null && isset($info['minutes']) ? max(0, (int) $info['minutes']) : 0;
    }

    /** The waiting hourly charge rate for this booking's vehicle type (GBP). */
    public function waitingHourlyRate(): float
    {
        $rates = (array) config('cet.waiting_charge_per_hour', []);
        $slug = $this->vehicleType?->slug;

        return (float) ($rates[$slug] ?? $rates['default'] ?? 20);
    }

    /** Free minutes at each via stop before it bills (ops rule: usually 0). */
    public function stopWaitGraceMinutes(): int
    {
        return max(0, (int) config('cet.waiting_stop_grace_minutes', 0));
    }

    /**
     * Billable waiting accrued at the VIA STOPS — each stop is charged separately:
     * the wait from arriving at that stop until the driver continues, past the
     * per-stop grace, all summed. Live for the stop the driver is currently at. A
     * still-open stop (driver forgot to continue) is capped like the pickup auto
     * figure so it can't invent an absurd charge; a completed stop keeps its real
     * wait uncapped.
     */
    public function stopsWaitingBillableMinutes(): int
    {
        $grace = $this->stopWaitGraceMinutes();
        $cap = (int) config('cet.waiting_max_auto_minutes', 180);
        $total = 0;
        foreach ($this->viaStops() as $i => $stop) {
            $secs = $this->stopWaitSeconds($i);
            if ($secs === null) {
                continue; // not arrived at this stop yet
            }
            $mins = max(0, intdiv($secs, 60) - $grace);
            // Only cap a stop still in progress (never "continued") — a finished
            // stop's wait is real and stays uncapped.
            if ($cap > 0 && $this->stopPickedUpAt($i) === null) {
                $mins = min($mins, $cap);
            }
            $total += $mins;
        }

        return $total;
    }

    /**
     * Chargeable waiting minutes: the pickup waiting past the free grace PLUS the
     * waiting at every via stop, minus the minutes the customer prepaid. 0 until
     * they're over the allowances. A manual office override (recordedWaitingMinutes)
     * is the verbatim total and already accounts for everything.
     */
    public function waitingChargeableMinutes(): int
    {
        // A frozen/manual total (recorded at POB, or set by the office) is the
        // verbatim figure and already accounts for everything.
        $recorded = $this->recordedWaitingMinutes();
        if ($recorded !== null) {
            return (int) max(0, $recorded - $this->waitingIncludedMinutes());
        }

        // PICKUP waiting is only computed LIVE while the driver is actually AT the
        // pickup waiting (status Arrived, before POB). Once the passenger is
        // aboard or the job is finished with nothing frozen, the pickup wait is 0
        // — NEVER recompute it to now(), or an old/completed job invents a
        // phantom cap-sized charge (the "every booking shows £60 waiting" bug).
        $pickup = $this->status === BookingStatus::Arrived
            ? $this->waitingBillableMinutes()
            : 0;

        // Via-stop waiting is measured from frozen per-stop arrive→continue
        // deltas, so it stays correct even after the job is complete.
        $billable = $pickup + $this->stopsWaitingBillableMinutes();

        return (int) max(0, $billable - $this->waitingIncludedMinutes());
    }

    /** The waiting charge for the customer (GBP), hourly rate pro-rated per minute. */
    public function waitingCharge(): float
    {
        return round($this->waitingChargeableMinutes() * $this->waitingHourlyRate() / 60, 2);
    }

    /** Freeze the waiting time onto the booking (called when the passenger boards). */
    public function recordWaitingTime(): void
    {
        // Only records when GPS confirmed the driver at the pickup — a home tap
        // with no location shared leaves nothing to charge.
        if (! $this->waitingConfirmedAtPickup()) {
            return;
        }
        $meta = $this->meta ?? [];
        $meta['waiting'] = [
            'billable_minutes' => $this->waitingBillableMinutes(),
            'grace_minutes' => $this->waitingGraceMinutes(),
            'recorded_at' => now()->toIso8601String(),
        ];
        $this->forceFill(['meta' => $meta])->save();
    }

    /**
     * A rough journey distance in miles for the booking page, from the already-
     * geocoded pickup/drop-off (straight line × a 1.3 road factor). Never geocodes
     * on its own (no cost/latency on page load); null until the coords are cached
     * or an explicit meta['distance_miles'] is set.
     */
    public function estimatedDistanceMiles(): ?float
    {
        if (isset($this->meta['distance_miles'])) {
            return round((float) $this->meta['distance_miles'], 1);
        }
        $from = $this->pickupCoords();
        $to = $this->dropoffCoords();
        if (! $from || ! $to) {
            return null;
        }
        $metres = \App\Support\Geo::haversineMeters($from[0], $from[1], $to[0], $to[1]) * 1.3;

        return round($metres / 1609.344, 1);
    }

    /** A rough drive time in minutes (cached value, else a straight-line estimate). */
    public function estimatedDriveMinutes(): ?int
    {
        $meta = (int) ($this->meta['duration_minutes'] ?? 0);
        if ($meta > 0) {
            return $meta;
        }
        $from = $this->pickupCoords();
        $to = $this->dropoffCoords();
        if (! $from || ! $to) {
            return null;
        }

        return \App\Support\Geo::estimateDriveMinutes($from[0], $from[1], $to[0], $to[1]);
    }

    /** "1 hour 24 minutes" style label for the estimated drive time, or null. */
    public function estimatedDurationLabel(): ?string
    {
        $mins = $this->estimatedDriveMinutes();
        if ($mins === null) {
            return null;
        }
        $h = intdiv($mins, 60);
        $m = $mins % 60;
        $parts = [];
        if ($h > 0) {
            $parts[] = $h.' hour'.($h === 1 ? '' : 's');
        }
        if ($m > 0 || $h === 0) {
            $parts[] = $m.' minute'.($m === 1 ? '' : 's');
        }

        return implode(' ', $parts);
    }

    /** The customer's preferred language for notifications (default English). */
    public function notificationLanguage(): string
    {
        return trim((string) ($this->meta['notification_language'] ?? '')) ?: 'English';
    }

    /** The fare charged (final if set, else the quote), or null when there's none. */
    public function fareGross(): ?float
    {
        $gross = $this->final_price ?? $this->quoted_price;

        return $gross === null ? null : (float) $gross;
    }

    /**
     * The VAT breakdown of this booking's fare, for a receipt or the booking page.
     * Private customers' fares are VAT-INCLUSIVE (the price already contains VAT);
     * corporate account fares are NET with VAT added on top. Null when there's no
     * price yet.
     *
     * @return array{net: float, vat: float, gross: float, rate: float}|null
     */
    public function fareVatBreakdown(): ?array
    {
        $fare = $this->fareGross();
        if ($fare === null) {
            return null;
        }
        $vat = app(\App\Services\Payments\VatService::class);

        // Prices are stored EX-VAT (the standard price). When a VAT invoice is
        // requested — account jobs, or a private customer who asked — VAT is added
        // ON TOP of that net price (net + 20% = gross). Everything else has no VAT.
        return $this->vatInvoiceRequested()
            ? $vat->fromNet($fare)
            : $vat->fromGross($fare);
    }

    /**
     * Did the customer ask for a VAT invoice? Such bookings are billed by the
     * VAT-registered company (Transfers) with a VAT invoice, and are ALWAYS card —
     * so the VAT line and the "pay by card" wording only apply here. Account jobs
     * are invoiced with VAT too.
     */
    public function vatInvoiceRequested(): bool
    {
        return (bool) ($this->meta['vat_invoice_requested'] ?? false)
            || ($this->payment_method?->value ?? null) === \App\Enums\PaymentMethod::Account->value;
    }

    /**
     * Turn the VAT-invoice flag on or off for this booking (office control). This
     * also RE-ROUTES the billing entity so the toggle switches the invoicing
     * company AND the card provider: VAT → Central Executive Transfers Ltd (Square);
     * No VAT → the sister company PVT LTD (Stripe) when its provider is configured,
     * else back to the Ltd. Re-stamping here means the office choice wins even on a
     * booking whose entity was stamped at creation.
     */
    public function setVatInvoiceRequested(bool $on): void
    {
        $meta = $this->meta ?? [];
        if ($on) {
            $meta['vat_invoice_requested'] = true;
            $meta['billing_entity'] = 'transfers';
        } else {
            unset($meta['vat_invoice_requested']);
            $stripeReady = filled(\App\Models\Setting::get('stripe_secret_key') ?: config('services.stripe.secret_key'));
            $squareSisterReady = filled(config('services.square_chauffeurs.access_token'))
                && filled(config('services.square_chauffeurs.location_id'));
            $meta['billing_entity'] = ($stripeReady || $squareSisterReady) ? 'chauffeurs' : 'transfers';
        }
        $this->forceFill(['meta' => $meta])->save();
    }

    /**
     * The amount actually PAYABLE for this booking: the VAT-inclusive gross when a
     * VAT invoice is requested (net + 20%), otherwise the plain fare. Null when
     * there's no price yet.
     */
    public function amountPayable(): ?float
    {
        if ($this->fareGross() === null) {
            return null;
        }

        return $this->vatInvoiceRequested()
            ? ($this->fareVatBreakdown()['gross'] ?? $this->fareGross())
            : $this->fareGross();
    }

    /** The VAT added ON TOP of the net fare (gross − net); 0 when no VAT invoice. */
    public function vatOnTopAmount(): float
    {
        if (! $this->vatInvoiceRequested()) {
            return 0.0;
        }

        return round((float) ($this->amountPayable() ?? 0) - (float) ($this->fareGross() ?? 0), 2);
    }

    /** Has the VAT portion of a VAT invoice actually been received? */
    public function vatSettled(): bool
    {
        return $this->vatInvoiceRequested() && ! empty($this->meta['vat_paid']);
    }

    /**
     * Mark (or unmark) the VAT as received — on this booking and every booking on
     * the same invoice, so a combined invoice settles together. Set by the Square
     * webhook when the VAT top-up is paid, or by the office "VAT received" button.
     */
    public function markVatReceived(bool $on = true): void
    {
        foreach ($this->invoiceGroupBookings() as $b) {
            $meta = $b->meta ?? [];
            if ($on) {
                $meta['vat_paid'] = true;
            } else {
                unset($meta['vat_paid']);
            }
            $b->forceFill(['meta' => $meta])->save();
        }
        $this->refresh();
    }

    /** True when the driver collects the fare in cash on the day (no card/account). */
    public function isCashCollectJob(): bool
    {
        return ($this->payment_method?->value ?? null) === 'cash';
    }

    /* ── Cover job (we covered this job for another operator — invoice THEM) ──── */

    /**
     * When this job was covered for another operator/company who pays CET, the
     * party we invoice: ['name', 'email', 'phone', 'amount']. Null when it's a
     * normal job (invoiced to the customer, not a third party).
     *
     * @return array{name: string, email: ?string, phone: ?string, amount: ?string}|null
     */
    public function coverFor(): ?array
    {
        $c = $this->meta['cover_for'] ?? null;
        if (! is_array($c) || ! filled($c['name'] ?? null)) {
            return null;
        }

        return [
            'name' => (string) $c['name'],
            'email' => $c['email'] ?? null,
            'phone' => $c['phone'] ?? null,
            'amount' => $c['amount'] ?? null,
        ];
    }

    /** True when this is a cover job we invoice another operator for. */
    /**
     * What this job EARNS us. A normal job: its fare. A cover job: only our margin,
     * what the operator pays us minus the driver's pay, never below 0. We made nothing
     * on a £130 cover job with £130 driver pay, so it must not show as £130 earned
     * (directors, 7 Dec 2026). Mirrors revenueSql() for the database totals.
     */
    public function earnedRevenue(): float
    {
        if ($this->isCoverJob()) {
            $amt = $this->meta['cover_for']['amount'] ?? null;
            $in = ($amt !== null && $amt !== '') ? (float) $amt : (float) ($this->final_price ?? $this->quoted_price ?? 0);

            return round(max(0.0, $in - (float) ($this->meta['payroll']['pay'] ?? 0)), 2);
        }

        return (float) ($this->final_price ?? $this->quoted_price ?? 0);
    }

    /** The same rule as earnedRevenue() as an SQL expression (MySQL and SQLite). */
    public static function revenueSql(): string
    {
        // MySQL returns a JSON string with its quotes ("130"), so unquote there.
        $mysql = \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'mysql';
        $j = fn (string $path) => $mysql ? "JSON_UNQUOTE(JSON_EXTRACT(meta, '{$path}'))" : "json_extract(meta, '{$path}')";
        $cover = $j('$.cover_for.name').' IS NOT NULL';
        $margin = '(COALESCE('.$j('$.cover_for.amount').', final_price, quoted_price, 0) - COALESCE('.$j('$.payroll.pay').', 0))';

        $fare = 'COALESCE(final_price, quoted_price, 0)';
        $sql = "(CASE WHEN {$cover} THEN (CASE WHEN {$margin} > 0 THEN {$margin} ELSE 0 END) ELSE {$fare} END)";

        // Never let one row with broken meta take a whole report down on MySQL.
        return $mysql ? "(CASE WHEN meta IS NOT NULL AND JSON_VALID(meta) THEN {$sql} ELSE {$fare} END)" : $sql;
    }

    public function isCoverJob(): bool
    {
        return $this->coverFor() !== null;
    }

    /**
     * The amount to invoice the operator we covered for — their agreed figure
     * when set, otherwise the job's own fare. Null only when neither exists.
     */
    public function coverForAmount(): ?float
    {
        $amt = $this->meta['cover_for']['amount'] ?? null;
        $base = ($amt !== null && $amt !== '') ? (float) $amt : $this->fareGross();
        if ($base === null) {
            return null;
        }

        // Waiting the driver recorded is billed to the operator on top (5 Dec 2026).
        return round($base + $this->coverWaitingCharge(), 2);
    }

    /** Waiting time billed to the operator on a cover job (0 when none). */
    public function coverWaitingCharge(): float
    {
        try {
            return max(0.0, (float) $this->waitingCharge());
        } catch (\Throwable) {
            return 0.0;
        }
    }

    /**
     * Set (or clear, with null) who we covered this job for. Pass the operator's
     * name + optional email/phone/amount; name blank clears the whole thing.
     *
     * @param  array{name?: ?string, email?: ?string, phone?: ?string, amount?: ?string|float}|null  $data
     */
    public function setCoverFor(?array $data): void
    {
        $meta = $this->meta ?? [];
        if ($data === null || ! filled($data['name'] ?? null)) {
            unset($meta['cover_for']);
        } else {
            $meta['cover_for'] = [
                'name' => trim((string) $data['name']),
                'email' => filled($data['email'] ?? null) ? trim((string) $data['email']) : null,
                'phone' => filled($data['phone'] ?? null) ? trim((string) $data['phone']) : null,
                'amount' => ($data['amount'] ?? null) === null || $data['amount'] === '' ? null : (string) $data['amount'],
            ];
        }
        $this->forceFill(['meta' => $meta])->save();
    }

    /**
     * Cover-invoice settlement: once the operator has paid for a cover job (by
     * card link, or cash/bank transfer the office marks by hand), we stamp it so
     * the office can see it's settled AND it drops off the "to invoice" list and
     * can't be attached to a future cover invoice again.
     *
     * @return array{reference: ?string, amount: ?float, provider: ?string, at: ?string}|null
     */
    public function coverPaidInfo(): ?array
    {
        $p = $this->meta['cover_paid'] ?? null;

        return is_array($p) ? $p : null;
    }

    /** True when this cover job has been marked paid/settled by the operator. */
    public function isCoverPaid(): bool
    {
        return $this->coverPaidInfo() !== null;
    }

    /**
     * Mark this cover job paid. $info carries the invoice reference, amount,
     * provider (square/stripe/cash/transfer) and when. Idempotent.
     *
     * @param  array{reference?: ?string, amount?: ?float, provider?: ?string}  $info
     */
    public function markCoverPaid(array $info = []): void
    {
        $meta = $this->meta ?? [];
        $meta['cover_paid'] = [
            'reference' => filled($info['reference'] ?? null) ? (string) $info['reference'] : null,
            'amount' => ($info['amount'] ?? null) !== null ? (float) $info['amount'] : $this->coverForAmount(),
            'provider' => filled($info['provider'] ?? null) ? (string) $info['provider'] : null,
            'at' => now()->toIso8601String(),
        ];
        $this->forceFill(['meta' => $meta])->save();
    }

    /** Undo a cover-paid mark (office correction). */
    public function clearCoverPaid(): void
    {
        $meta = $this->meta ?? [];
        unset($meta['cover_paid']);
        $this->forceFill(['meta' => $meta])->save();
    }

    /**
     * The booking's calendar event. There is no unique constraint on
     * calendar_events.booking_id and several code paths can create a row, so a
     * booking may hold more than one. Without an explicit order a plain hasOne
     * returns an ARBITRARY row per query — which made the driver's Payment/
     * "Collect" line flip between reloads (one event said "Paid", another "£X
     * Cash Due"). latestOfMany pins it to the newest event so every read is
     * deterministic. (Money correctness is further guaranteed in cashDueToDriver
     * by reading every payment source, not just this one.)
     */
    public function calendarEvent(): HasOne
    {
        return $this->hasOne(CalendarEvent::class)->orderByDesc('id');
    }

    /** All calendar-event rows for this booking (there can be more than one). */
    public function calendarEvents(): HasMany
    {
        return $this->hasMany(CalendarEvent::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * The newest OPEN card transaction whose card link can be resent for exactly
     * $amount (pending / link sent, a link already created, same amount to the
     * penny) — so "Resend payment link" reuses it instead of minting a duplicate.
     * A link for a different amount (e.g. made before a re-price) is never reused.
     */
    public function reusableCardLink(float $amount): ?Payment
    {
        return $this->payments()
            ->where('method', 'card')
            ->whereIn('status', ['pending', 'link_sent'])
            ->whereNotNull('tide_payment_link')
            ->where('tide_payment_link', '!=', '')
            ->orderByDesc('id')
            ->get()
            ->first(fn (Payment $p) => abs((float) $p->amount - $amount) < 0.005);
    }

    /**
     * The fare has been paid to the office (online via Square, or the office
     * marked it paid) — even when it isn't itemised as a ledger transaction.
     */
    public function fareIsPaid(): bool
    {
        return $this->payment_status === 'paid' || $this->onlinePaymentCoversFare();
    }

    /**
     * Total taken ONLINE for this booking (£) — every Square/Stripe payment the
     * webhooks recorded, summed (a balance paid after a re-price adds to it).
     */
    public function onlinePaidTotal(): float
    {
        return round((float) ($this->meta['square_payment']['amount'] ?? 0), 2);
    }

    /**
     * Does the money taken online cover what's payable now? A recorded payment
     * with no amount (legacy) is honoured as paid; a part payment — e.g. £55 paid
     * and the price then raised to £100 — is not, so the balance can still be
     * charged instead of the booking reading "already paid".
     */
    public function onlinePaymentCoversFare(): bool
    {
        if (blank($this->meta['square_payment'] ?? null)) {
            return false;
        }
        $paid = $this->onlinePaidTotal();
        $payable = $this->amountPayable();

        return $paid <= 0 || $payable === null || $paid + 0.01 >= $payable;
    }

    /**
     * May we send this customer an AUTOMATED confirmation / receipt email right
     * now? A single safety gate every automated customer send must pass, so we can
     * never email about an old, finished, cancelled or imported booking. Reasons
     * are deliberately conservative — when in doubt, we do NOT email.
     */
    public function customerEmailAllowed(string &$reason = ''): bool
    {
        if (blank($this->customer?->email)) {
            $reason = 'no customer email';

            return false;
        }
        // A finished/cancelled/no-show job is never confirmed by email.
        if ($this->status->isTerminal()) {
            $reason = 'terminal status ('.$this->status->value.')';

            return false;
        }
        // The pickup has already passed — the trip is old/over, so an automated
        // "payment received / booking confirmed" would be wrong. A 2h grace covers
        // a legitimate same-day payment taken just around pickup time.
        if ($this->pickup_at && $this->pickup_at->clone()->addHours(2)->isPast()) {
            $reason = 'pickup already passed';

            return false;
        }
        // Soft-deleted / trashed bookings never email.
        if (method_exists($this, 'trashed') && $this->trashed()) {
            $reason = 'trashed';

            return false;
        }

        return true;
    }

    /**
     * Total paid against this booking (£). Uses the transaction ledger when it has
     * rows; otherwise falls back to the booking's own paid fare (e.g. a Square
     * payment recorded on the booking, not as a ledger row) so a paid job never
     * shows £0 paid.
     */
    /**
     * What's been paid, WITHOUT the VAT on a VAT-invoice job — the VAT belongs to
     * HMRC, so the office's "collected" figures show the business's money (£105
     * on a £105 + £21 VAT job, not £126). Non-VAT jobs are unchanged.
     */
    public function transactionsPaidExVat(): float
    {
        $paid = $this->transactionsPaidTotal();
        if (! $this->vatInvoiceRequested()) {
            return $paid;
        }
        $rate = app(\App\Services\Payments\VatService::class)->rate();

        return round($paid / (1 + $rate), 2);
    }

    public function transactionsPaidTotal(): float
    {
        if ($this->payments->isNotEmpty()) {
            return (float) $this->payments->where('status', 'paid')->sum('amount');
        }

        // No itemised ledger. When an online payment recorded the EXACT amount it
        // took (Square/Stripe webhook → markFarePaid stamps meta['square_payment']
        // ['amount'], summed across payments), honour THAT figure — never the
        // current fare. So if the office later re-prices the job (e.g. £55 paid,
        // then price raised to £100), the already-paid £55 stays put and only the
        // £45 balance moves; it must not silently read as "the whole new fare is
        // paid". Capped at this leg's own fare: a return trip records the WHOLE-trip
        // total on the outbound, but each leg only ever counts its own fare as paid.
        // Falls back to the gross fare for a job simply flagged paid by hand with no
        // recorded amount.
        $recorded = max(0.0, $this->onlinePaidTotal() - $this->liveRefundsTotal());
        $fare = $this->fareGross();
        if ($recorded > 0) {
            // Capped at what this leg is PAYABLE (incl. VAT on a VAT invoice — what
            // the card was charged), not the pre-VAT fare.
            $cap = $this->amountPayable() ?? $fare ?? $recorded;

            return round(min($recorded, $cap), 2);
        }

        return $this->fareIsPaid() ? (float) ($fare ?? 0) : 0.0;
    }

    /* ---- Refunds on a live job (e.g. downgraded vehicle) ------------------------
     * Money handed back while the job still goes ahead. Each refund is recorded in
     * meta['refunds'] (amount, when, who, how, provider reference) so the paid
     * figure, invoices and reports show what the customer really paid. Nov 2026. */

    /** @return list<array<string,mixed>> */
    public function liveRefunds(): array
    {
        return array_values(array_filter((array) ($this->meta['refunds'] ?? []), 'is_array'));
    }

    public function liveRefundsTotal(): float
    {
        return round(array_sum(array_map(fn ($r) => (float) ($r['amount'] ?? 0), $this->liveRefunds())), 2);
    }

    /** What was actually taken for this leg (£, before refunds): ledger paid rows, else the online record. */
    public function grossTakenForLeg(): float
    {
        if ($this->payments->isNotEmpty()) {
            return round((float) $this->payments->where('status', 'paid')->sum('amount'), 2);
        }
        if ($this->onlinePaidTotal() > 0) {
            return $this->onlinePaidTotal();
        }

        return $this->fareIsPaid() ? (float) ($this->amountPayable() ?? 0) : 0.0;
    }

    /**
     * The customer has paid MORE than the job now costs (the price came down after
     * they paid, e.g. V-Class → Executive): taken − refunded − payable, across this
     * leg and its return pair (a return's card payment sits on one leg). 0 when not.
     */
    public function overpaidAmount(): float
    {
        $legs = collect([$this]);
        if ($this->linked_booking_id && ($other = self::find($this->linked_booking_id))
            && ! in_array($other->status, [BookingStatus::Cancelled, BookingStatus::NoShow], true)) {
            $legs->push($other);
        }
        // Count each real card payment ONCE across the pair. A return trip's single card
        // payment is recorded on the outbound (whole trip) AND seeded into the return's
        // ledger under the same payment id — summing both read a £35-owing return as
        // "£95 overpaid" (CET-4DA06B, 20 Nov 2026). Keyed by payment id, the larger wins.
        $byPayment = [];
        foreach ($legs as $b) {
            if ($b->payments->isNotEmpty()) {
                foreach ($b->payments->where('status', 'paid') as $row) {
                    $key = filled($row->tide_reference) ? 'pay:'.$row->tide_reference : 'row:'.$row->id;
                    $byPayment[$key] = max($byPayment[$key] ?? 0, (float) $row->amount);
                }
            } elseif ($b->onlinePaidTotal() > 0) {
                $history = (array) ($b->meta['square_payment']['history'] ?? []);
                if ($history === []) {
                    $id = $b->meta['square_payment']['id'] ?? null;
                    $history = [['id' => $id, 'amount' => $b->onlinePaidTotal()]];
                }
                foreach ($history as $i => $h) {
                    $key = filled($h['id'] ?? null) ? 'pay:'.$h['id'] : 'leg:'.$b->id.':'.$i;
                    $byPayment[$key] = max($byPayment[$key] ?? 0, (float) ($h['amount'] ?? 0));
                }
            } elseif ($b->fareIsPaid()) {
                $byPayment['fare:'.$b->id] = (float) ($b->amountPayable() ?? 0);
            }
        }
        $taken = array_sum($byPayment) - $legs->sum(fn (self $b) => $b->liveRefundsTotal());
        $payable = $legs->sum(fn (self $b) => (float) ($b->amountPayable() ?? 0));

        return max(0.0, round($taken - $payable, 2));
    }

    /** Record a refund handed back on this (still live) job. */
    public function recordLiveRefund(float $amount, string $how, ?string $providerRef, ?string $reason, ?\App\Models\User $by): void
    {
        $meta = $this->meta ?? [];
        $meta['refunds'][] = array_filter([
            'amount' => round($amount, 2),
            'at' => now()->toIso8601String(),
            'how' => $how, // square | stripe | manual
            'ref' => $providerRef,
            'reason' => $reason,
            'by' => $by?->name,
        ], fn ($v) => $v !== null && $v !== '');
        $this->forceFill(['meta' => $meta])->save();
    }

    /** The card payment a refund can go back to: [provider, payment id, entity, amount] of the newest real one. */
    public function refundablePayment(): ?array
    {
        $history = $this->meta['square_payment']['history'] ?? (isset($this->meta['square_payment']['id']) ? [$this->meta['square_payment']] : []);
        foreach (array_reverse((array) $history) as $h) {
            $id = (string) ($h['id'] ?? '');
            if ($id === '' || str_starts_with($id, 'MANUAL-')) {
                continue;
            }
            $provider = (str_starts_with($id, 'pi_') || str_starts_with($id, 'cs_')) ? 'stripe' : 'square';

            return ['provider' => $provider, 'id' => $id, 'entity' => $h['entity'] ?? 'transfers', 'amount' => (float) ($h['amount'] ?? 0)];
        }

        return null;
    }

    /** Total of all payment-ledger transactions, paid or not (£). */
    public function transactionsTotal(): float
    {
        return (float) $this->payments->sum('amount');
    }

    /**
     * What's still owed against the fare after the paid transactions (£, never
     * below zero). Null when there's no fare on the job yet.
     */
    /** Extra charges on top of the fare (soiling, damage, waiting…), £. */
    public function extraChargesTotal(): float
    {
        return round((float) $this->payments
            ->filter(fn (Payment $p) => $p->status !== 'refunded' && $p->isExtraCharge())
            ->sum('amount'), 2);
    }

    /** The part of those extra charges already paid, £. */
    public function extraChargesPaid(): float
    {
        return round((float) $this->payments
            ->filter(fn (Payment $p) => $p->status === 'paid' && $p->isExtraCharge())
            ->sum('amount'), 2);
    }

    public function transactionsAmountDue(): ?float
    {
        // The full amount the customer owes — VAT-inclusive when a VAT invoice is
        // requested (net + 20%), so the VAT shows as outstanding until it's paid.
        $payable = $this->amountPayable();
        if ($payable === null) {
            return null;
        }

        // Count the VAT as received once it's been settled (webhook / office), so a
        // fully-paid VAT invoice reads £0 due.
        $paid = $this->transactionsPaidTotal() + ($this->vatSettled() ? $this->vatOnTopAmount() : 0.0);

        // With no payment-ledger entries, honour a deposit recorded via the simple
        // "Deposit taken (paid)" field (meta['deposit']) so the balance/pay-now link
        // charges only the remainder, never the whole fare again. When the office
        // manages payments in the ledger instead, that total already includes the
        // deposit, so we don't add it twice.
        if ($this->payments->isEmpty()) {
            $paid += $this->depositPaidAmount();
        }

        // Extra charges (soiling, damage…) are owed ON TOP of the fare.
        $payable += $this->extraChargesTotal();

        return max(0.0, round($payable - min($payable, $paid), 2));
    }

    /**
     * Keep the booking's headline payment_status in step with its transaction
     * ledger: paid once the paid transactions cover the fare, else pending. Never
     * touches a cancelled/refunded job's own state beyond this flag.
     */
    public function reconcilePaymentStatusFromTransactions(): void
    {
        $fare = $this->fareGross();
        if ($fare === null || $fare <= 0) {
            return;
        }
        // A paid extra charge (e.g. a cleaning fee) never pays for the journey.
        $paid = $this->transactionsPaidTotal() - $this->extraChargesPaid();
        $status = $paid + 0.01 >= $fare ? 'paid' : 'pending';
        if ($this->payment_status !== $status) {
            $this->forceFill(['payment_status' => $status])->save();
        }

        $this->syncCardDepositOnCashJob();
    }

    /**
     * A CASH job where the customer has paid part of the fare by CARD (a deposit
     * link): record that card money as the booking's paid deposit automatically,
     * so the driver collects only the balance (fare − deposit) without the office
     * having to edit the booking. Card money only — cash rows are what the driver
     * collects. A deposit the office typed in by hand is never changed, except to
     * tick it paid once the card has covered it. An automatic deposit follows the
     * card total (and is removed if that drops to nothing, e.g. a reset).
     */
    public function syncCardDepositOnCashJob(): void
    {
        if (($this->payment_method?->value ?? null) !== 'cash') {
            return;
        }
        $fare = $this->final_price ?? $this->quoted_price;
        if ($fare === null || (float) $fare <= 0) {
            return;
        }

        $ledgerCard = (float) $this->payments()->where('status', 'paid')->where('method', 'card')->get()
            ->reject(fn (Payment $p) => $p->isExtraCharge())->sum('amount');
        $card = round(min((float) $fare, max($ledgerCard, $this->onlinePaidTotal())), 2);

        $meta = $this->meta ?? [];
        $existing = is_array($meta['deposit'] ?? null) ? $meta['deposit'] : null;

        // Office-entered deposit: theirs to manage. Only tick it paid once covered.
        if ($existing && empty($existing['auto']) && (float) ($existing['amount'] ?? 0) > 0) {
            if (empty($existing['paid']) && $card + 0.01 >= (float) $existing['amount']) {
                $meta['deposit']['paid'] = true;
                $this->forceFill(['meta' => $meta])->save();
            }

            return;
        }

        if ($card <= 0.009) {
            if ($existing) { // an automatic deposit with the card money gone
                unset($meta['deposit']);
                $this->forceFill(['meta' => $meta])->save();
            }

            return;
        }

        if ($existing && abs((float) ($existing['amount'] ?? 0) - $card) < 0.005 && ! empty($existing['paid'])) {
            return;
        }
        $meta['deposit'] = ['amount' => $card, 'paid' => true, 'auto' => true];
        $this->forceFill(['meta' => $meta])->save();
    }

    /**
     * Heal the payment LEDGER after the fare is recorded paid online (webhook).
     * markFarePaid() flips the booking's headline to paid but doesn't touch the
     * transaction rows — so an office "Pay now" CARD transaction (link_sent) would
     * still read "Pending" in the Payment history even though the money's in.
     * This marks the still-open CARD transactions paid, oldest first, up to the
     * amount actually paid — never touching cash/account rows (those are settled
     * on the day / invoiced, not by this online payment). Idempotent and cheap.
     */
    public function reconcileLedgerFromFarePaid(): void
    {
        $online = $this->onlinePaidTotal();
        if ($online <= 0 && ! $this->fareIsPaid()) {
            return;
        }
        $this->loadMissing('payments');
        if ($this->payments->isEmpty()) {
            return; // no ledger rows → the view shows a synthesized "Paid" row
        }

        // How much has really been taken by card: the online total (capped at this
        // leg's fare — a return records the whole trip on one leg), or the fare for
        // a job marked paid by hand. Never the CURRENT fare when only part was paid,
        // or an open balance line would be ticked paid with no money taken (the page
        // view runs this) — e.g. £55 paid, re-priced to £100, £45 link still open.
        $fare = $this->fareGross();
        $cap = $this->amountPayable() ?? $fare;
        $target = $online > 0 ? min($online, $cap ?? $online) : (float) ($fare ?? 0);
        if ($target <= 0) {
            return;
        }

        $paid = (float) $this->payments->where('status', 'paid')->where('method', 'card')->sum('amount');
        if ($paid + 0.01 >= $target) {
            return; // the ledger already reflects the payment
        }
        // Paid by ACCOUNT CREDIT (or any other non-card line): the fare is already covered,
        // so an open card line was never paid. Ticking it doubled CET-2B85BA (£276 on £138).
        $paidAny = (float) $this->payments->where('status', 'paid')->reject(fn (Payment $p) => $p->isExtraCharge())->sum('amount');
        if ($online <= 0 && $paidAny + 0.01 >= $target) {
            return;
        }

        $at = isset($this->meta['square_payment']['at'])
            ? \Illuminate\Support\Carbon::parse($this->meta['square_payment']['at'])
            : now();

        $open = $this->payments
            ->whereIn('status', ['pending', 'link_sent'])
            ->where('method', 'card')
            ->sortBy('id');

        $lastMarked = null;
        foreach ($open as $payment) {
            $payment->forceFill(['status' => 'paid', 'paid_at' => $payment->paid_at ?? $at])->save();
            $paid += (float) $payment->amount;
            $lastMarked = $payment;
            if ($paid + 0.01 >= $target) {
                break;
            }
        }

        // The card took MORE for this leg than the line says — the line was made
        // before VAT was added (or before a re-price). Make the line match what was
        // actually taken, so the ledger and the emails show the real payment
        // (JELD-WEN: a £115 line vs £138 paid incl. VAT). Only a line this same
        // payment settled (its paid time is the payment's time) is ever adjusted.
        if ($online > 0 && $paid + 0.01 < $target) {
            $settled = $lastMarked ?? $this->payments->where('status', 'paid')->where('method', 'card')
                ->first(fn ($p) => $p->paid_at && $p->paid_at->equalTo($at));
            if ($settled) {
                $settled->forceFill(['amount' => round((float) $settled->amount + ($target - $paid), 2)])->save();
            } else {
                // No open line for it at all: the money still came in, so it goes in the
                // ledger as its own line. CET-2B85BB (7 Dec 2026): the first £138 was paid
                // from account credit, then £12 by card for an added stop; with no card
                // line to tick, the £12 never counted and the page kept saying £12 owed.
                $sp = $this->meta['square_payment'] ?? [];
                $this->payments()->create([
                    'method' => 'card',
                    'amount' => round($target - $paid, 2),
                    'status' => 'paid',
                    'paid_at' => $at,
                    'tide_reference' => $sp['id'] ?? null,
                    'meta' => ['name' => 'Paid online', 'online_seed' => true],
                ]);
            }
        }

        $this->load('payments');
        if ($this->payment_status !== 'paid' && ($this->transactionsAmountDue() ?? 1) <= 0.009) {
            $this->forceFill(['payment_status' => 'paid'])->save();
        }
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function trackingLink(): HasOne
    {
        return $this->hasOne(TrackingLink::class);
    }

    public function flightMonitor(): HasOne
    {
        return $this->hasOne(FlightMonitor::class);
    }

    public function proxySessions(): HasMany
    {
        return $this->hasMany(ProxySession::class);
    }

    public function driverLocations(): HasMany
    {
        return $this->hasMany(DriverLocation::class);
    }

    /** The most recent GPS ping recorded for this job (or null). */
    public function latestLocation(): ?DriverLocation
    {
        return $this->driverLocations()->orderByDesc('captured_at')->first();
    }

    /**
     * A secret token for the shareable driver link — lets a cover driver open
     * their job page (details, cash, masked number, navigate, status, GPS)
     * without a login. Generated once and stored in meta; the token IS the key.
     */
    public function driverLinkToken(): string
    {
        // Prefer the dedicated indexed column (reliable); fall back to any legacy
        // token stored in meta so links already sent keep working.
        if (filled($this->driver_link_token ?? null)) {
            return $this->driver_link_token;
        }

        $token = $this->meta['driver_link_token'] ?? \Illuminate\Support\Str::random(40);

        $updates = ['meta' => array_merge($this->meta ?? [], ['driver_link_token' => $token])];
        if (\Illuminate\Support\Facades\Schema::hasColumn('bookings', 'driver_link_token')) {
            $updates['driver_link_token'] = $token; // migrate/store on the column
        }
        $this->forceFill($updates)->save();

        return $token;
    }

    /** The full shareable driver-link URL. */
    public function driverLinkUrl(): string
    {
        // Outsourced (unbranded) links can be served on a NEUTRAL domain (set in
        // Settings) so the company name isn't in the URL — needs that domain
        // pointed at this app. Branded links use the normal address.
        if ($this->driverLinkUnbranded() && filled($base = \App\Models\Setting::get('unbranded_link_base'))) {
            return rtrim($base, '/').route('driver.link', $this->driverLinkToken(), absolute: false);
        }

        return route('driver.link', $this->driverLinkToken());
    }

    /**
     * The WhatsApp message that goes out WITH the driver link — deliberately
     * minimal: just the customer name and the day + date/time (numbers), enough
     * to recognise the job and not forget it. Everything else (route, flight,
     * cash, contact, navigation, status) lives behind the link.
     */
    public function driverLinkMessage(): string
    {
        // Unbranded links (outsourced drivers) drop the company name from the
        // message too — just the job facts and the link.
        $lines = $this->driverLinkUnbranded() ? ['New job', ''] : ['Central Executive Transfers', ''];

        $name = $this->meta['lead_name'] ?? $this->displayCustomerName();
        if (filled($name)) {
            $lines[] = $name;
        }

        if ($this->pickup_at) {
            // Weekday + date/time in numbers — the bit to remember at a glance.
            $lines[] = $this->pickup_at->format('D d/m/Y H:i');
        }

        $lines[] = '';
        $lines[] = 'Open your job sheet:';
        $lines[] = $this->driverLinkUrl();

        return implode("\n", $lines);
    }

    /* ── Additional drivers (multi-car jobs, e.g. a 3-car wedding) ─────────────
     * The primary driver stays on driver_id (Car 1 / lead). Each EXTRA car is a
     * name/phone + its own shareable link token and its own per-car status, all
     * stored in meta['extra_drivers'] (no migration). Extra drivers reach the
     * customer via the office (no masking), and their GPS isn't tracked — only
     * their status is, so the office sees each car's progress independently.
     */

    /** @return array<int, array<string, mixed>> */
    public function extraDrivers(): array
    {
        return array_values($this->meta['extra_drivers'] ?? []);
    }

    public function hasExtraDrivers(): bool
    {
        return count($this->extraDrivers()) > 0;
    }

    /**
     * How many vehicles the job needs: the number booked ("Vehicles: 2" on the
     * form, meta vehicle_count) or the cars actually added, whichever is more.
     */
    public function vehicleCount(): int
    {
        return max(1, (int) ($this->meta['vehicle_count'] ?? 1), $this->carCount());
    }

    /** "2 × V Class" on a multi-vehicle job, else just the vehicle name. */
    public function vehicleLabel(?string $name = null): ?string
    {
        $name ??= $this->vehicleType?->name;
        if ($name === null || $name === '') {
            return $name;
        }
        $n = $this->vehicleCount();

        return $n > 1 ? $n.' × '.$name : $name;
    }

    /** Vehicles booked but with no car (driver) added yet — 0 when all are covered. */
    public function vehiclesStillToAllocate(): int
    {
        return max(0, (int) ($this->meta['vehicle_count'] ?? 1) - $this->carCount());
    }

    /** Total cars on the job (lead + extras) — 1 unless it's a multi-car job. */
    public function carCount(): int
    {
        return 1 + count($this->extraDrivers());
    }

    /** Add an extra car; returns its new link token. */
    public function addExtraDriver(array $attrs): string
    {
        $token = \Illuminate\Support\Str::random(40);
        $extras = $this->extraDrivers();
        $extras[] = [
            'token' => $token,
            'name' => trim((string) ($attrs['name'] ?? '')) ?: 'Driver',
            'phone' => trim((string) ($attrs['phone'] ?? '')),
            'reg' => trim((string) ($attrs['reg'] ?? '')),
            'car' => trim((string) ($attrs['car'] ?? '')),
            // How many passengers THIS car carries (null = not split yet).
            'passengers' => isset($attrs['passengers']) && $attrs['passengers'] !== null && $attrs['passengers'] !== ''
                ? max(0, (int) $attrs['passengers'])
                : null,
            // This car's luggage share (null = not split yet).
            'suitcases' => isset($attrs['suitcases']) && $attrs['suitcases'] !== null && $attrs['suitcases'] !== '' ? max(0, (int) $attrs['suitcases']) : null,
            'hand' => isset($attrs['hand']) && $attrs['hand'] !== null && $attrs['hand'] !== '' ? max(0, (int) $attrs['hand']) : null,
            'status' => BookingStatus::Allocated->value,
            // When each stage was first reached, so the office sees each car's
            // progress (allocated → … → dropped off) with times, like the lead.
            'stamps' => ['allocated' => now()->toIso8601String()],
        ];
        $this->forceFill(['meta' => array_merge($this->meta ?? [], ['extra_drivers' => array_values($extras)])])->save();
        $this->syncAutoCarPays();

        return $token;
    }

    public function removeExtraDriver(string $token): void
    {
        $extras = array_values(array_filter($this->extraDrivers(), fn ($d) => ($d['token'] ?? null) !== $token));
        $this->forceFill(['meta' => array_merge($this->meta ?? [], ['extra_drivers' => $extras])])->save();
        $this->syncAutoCarPays();
    }

    /**
     * Standard pay for ONE car on a multi-car job: the fare split evenly across
     * the cars, then the driver share (90%). Directors, 9 Dec 2026: extra drivers
     * get the normal rule automatically, editable per car. Null when there's no
     * fare or the job is discounted (pay is then set by hand, like a single car).
     */
    public function suggestedCarPay(): ?float
    {
        if (! empty($this->meta['discount'])) {
            return null;
        }
        $fare = $this->fareAmount();
        if ($fare === null || $fare <= 0) {
            return null;
        }

        return round($fare / max(1, $this->vehicleCount()) * $this->driverPayPercent() / 100, 2);
    }

    /**
     * Keep every AUTO car pay (lead and extras) on the standard per-car share after
     * a car is added/removed or the fare changes. Never touches a figure typed by
     * hand or one that has money paid against it.
     */
    public function syncAutoCarPays(): void
    {
        $this->applyDefaultDriverPay();
        $share = $this->suggestedCarPay();
        if ($share === null) {
            return;
        }
        $extras = $this->extraDrivers();
        $changed = false;
        foreach ($extras as $i => $d) {
            $auto = ! array_key_exists('pay', $d) || $d['pay'] === null || ($d['pay_auto'] ?? false) === true;
            if (! $auto || (float) ($d['paid'] ?? 0) > 0.001) {
                continue;
            }
            if (($d['pay'] ?? null) === null || abs((float) $d['pay'] - $share) >= 0.01) {
                $extras[$i]['pay'] = $share;
                $extras[$i]['pay_auto'] = true;
                $changed = true;
            }
        }
        if ($changed) {
            $this->forceFill(['meta' => array_merge($this->meta ?? [], ['extra_drivers' => array_values($extras)])])->save();
        }
    }

    /**
     * Copy this job's extra cars onto ANOTHER booking (its paired return/outbound
     * leg), each getting a fresh link + status of its own. Skips any car the
     * target already has (matched on name + reg). Returns how many were added.
     */
    public function copyExtraDriversTo(Booking $target): int
    {
        $key = fn (array $d) => strtolower(trim(($d['name'] ?? '').'|'.($d['reg'] ?? '')));
        $existing = array_map($key, $target->extraDrivers());

        $added = 0;
        foreach ($this->extraDrivers() as $d) {
            if (in_array($key($d), $existing, true)) {
                continue;
            }
            $target->addExtraDriver([
                'name' => $d['name'] ?? 'Driver', 'phone' => $d['phone'] ?? '',
                'reg' => $d['reg'] ?? '', 'car' => $d['car'] ?? '',
                'passengers' => $d['passengers'] ?? null,
                'suitcases' => $d['suitcases'] ?? null, 'hand' => $d['hand'] ?? null,
            ]);
            $existing[] = $key($d);
            $added++;
        }

        return $added;
    }

    /** The extra-car entry for a token, or null. */
    public function extraDriver(string $token): ?array
    {
        foreach ($this->extraDrivers() as $d) {
            if (($d['token'] ?? null) === $token) {
                return $d;
            }
        }

        return null;
    }

    /** Its position for display ("Car 2 of 3"). Lead is Car 1, so extras start at 2. */
    public function extraDriverCarNumber(string $token): ?int
    {
        foreach ($this->extraDrivers() as $i => $d) {
            if (($d['token'] ?? null) === $token) {
                return $i + 2;
            }
        }

        return null;
    }

    /** Mutate a single extra-car entry in place (by token) and persist. */
    private function updateExtraDriver(string $token, callable $mutate): void
    {
        $extras = $this->extraDrivers();
        foreach ($extras as $i => $d) {
            if (($d['token'] ?? null) === $token) {
                $extras[$i] = $mutate($d);
            }
        }
        $this->forceFill(['meta' => array_merge($this->meta ?? [], ['extra_drivers' => array_values($extras)])])->save();
    }

    /** Update one extra car's per-car status, stamping the stage the first time reached. */
    public function setExtraDriverStatus(string $token, string $status): void
    {
        $this->updateExtraDriver($token, function (array $d) use ($status) {
            $d['status'] = $status;
            $d['stamps'] = $d['stamps'] ?? [];
            if (! isset($d['stamps'][$status])) {
                $d['stamps'][$status] = now()->toIso8601String();
            }

            return $d;
        });
    }

    /** When an extra car first reached a given stage, or null if not yet (or unstamped). */
    public function extraDriverStampAt(string $token, string $status): ?\Illuminate\Support\Carbon
    {
        $iso = $this->extraDriver($token)['stamps'][$status] ?? null;

        return $iso ? \Illuminate\Support\Carbon::parse($iso) : null;
    }

    /* Per-car PASSENGER SPLIT — on a multi-car job each car carries part of the
     * party. Store how many ride in each extra car; the lead car takes the rest
     * so every driver's link shows just their own head-count. */

    /** How many passengers ride in a given extra car, or null if not split yet. */
    public function extraDriverPassengers(string $token): ?int
    {
        $d = $this->extraDriver($token);
        if ($d === null) {
            return null;
        }

        return isset($d['passengers']) && $d['passengers'] !== null ? (int) $d['passengers'] : null;
    }

    /** Set (or clear, with null) how many passengers ride in one extra car. */
    public function setExtraDriverPassengers(string $token, ?int $n): void
    {
        $this->updateExtraDriver($token, function (array $d) use ($n) {
            $d['passengers'] = $n !== null ? max(0, $n) : null;

            return $d;
        });
    }

    /** Whether an extra car's driver has confirmed they've collected the child seat(s). */
    public function extraDriverChildSeatsCollected(string $token): bool
    {
        return isset($this->extraDriver($token)['child_seats_collected']['at']);
    }

    /** Record an extra car's driver confirming child-seat collection. */
    public function confirmExtraDriverChildSeats(string $token, ?User $by = null): void
    {
        $this->updateExtraDriver($token, function (array $d) use ($by) {
            $d['child_seats_collected'] = ['at' => now()->toIso8601String(), 'by' => $by?->id];

            return $d;
        });
    }

    /**
     * The lead car's own share of the party on a multi-car job. The office can
     * set it explicitly (meta['lead_car_passengers']); otherwise it's worked out
     * as the total minus whatever the extra cars carry. Falls back to the full
     * head-count when it isn't a multi-car job or nothing's been split yet.
     */
    public function leadCarPassengers(): ?int
    {
        $total = $this->passengerCount();
        if ($total === null || ! $this->hasExtraDrivers()) {
            return $total;
        }

        // Explicit override wins — the operator typed this car's count by hand.
        $set = $this->meta['lead_car_passengers'] ?? null;
        if ($set !== null && $set !== '') {
            return max(0, (int) $set);
        }

        $assigned = 0;
        foreach ($this->extraDrivers() as $d) {
            $assigned += (int) ($d['passengers'] ?? 0);
        }

        return max(0, $total - $assigned);
    }

    /** Whether the lead car's passenger count was set by hand (vs. auto-remainder). */
    public function leadCarPassengersSet(): bool
    {
        $set = $this->meta['lead_car_passengers'] ?? null;

        return $set !== null && $set !== '';
    }

    /** Set (or clear, with null) how many passengers ride in the lead car. */
    public function setLeadCarPassengers(?int $n): void
    {
        $meta = $this->meta ?? [];
        if ($n === null) {
            unset($meta['lead_car_passengers']);
        } else {
            $meta['lead_car_passengers'] = max(0, $n);
        }
        $this->forceFill(['meta' => $meta])->save();
    }

    /* Per-car LUGGAGE SPLIT — like passengers: each extra car can carry part of
     * the bags; the lead car takes the rest unless the office sets it. */

    /** [suitcases, hand] for one extra car, or null when its luggage isn't split. */
    public function extraDriverLuggage(string $token): ?array
    {
        $d = $this->extraDriver($token);
        if ($d === null || (($d['suitcases'] ?? null) === null && ($d['hand'] ?? null) === null)) {
            return null;
        }

        return [(int) ($d['suitcases'] ?? 0), (int) ($d['hand'] ?? 0)];
    }

    public function setExtraDriverLuggage(string $token, ?int $suitcases, ?int $hand): void
    {
        $this->updateExtraDriver($token, function (array $d) use ($suitcases, $hand) {
            $d['suitcases'] = $suitcases !== null ? max(0, $suitcases) : null;
            $d['hand'] = $hand !== null ? max(0, $hand) : null;

            return $d;
        });
    }

    /** Has the luggage been split across the cars at all? */
    public function luggageIsSplit(): bool
    {
        if (isset($this->meta['lead_car_luggage'])) {
            return true;
        }
        foreach ($this->extraDrivers() as $d) {
            if (($d['suitcases'] ?? null) !== null || ($d['hand'] ?? null) !== null) {
                return true;
            }
        }

        return false;
    }

    /** [suitcases, hand] in the lead car: set by hand, else what's left after the extra cars. */
    public function leadCarLuggage(): array
    {
        $set = $this->meta['lead_car_luggage'] ?? null;
        if (is_array($set)) {
            return [max(0, (int) ($set[0] ?? 0)), max(0, (int) ($set[1] ?? 0))];
        }
        [$s, $h] = $this->displayLuggageCounts();
        foreach ($this->extraDrivers() as $d) {
            $s -= (int) ($d['suitcases'] ?? 0);
            $h -= (int) ($d['hand'] ?? 0);
        }

        return [max(0, $s), max(0, $h)];
    }

    public function leadCarLuggageSet(): bool
    {
        return is_array($this->meta['lead_car_luggage'] ?? null);
    }

    public function setLeadCarLuggage(?int $suitcases, ?int $hand): void
    {
        $meta = $this->meta ?? [];
        if ($suitcases === null && $hand === null) {
            unset($meta['lead_car_luggage']);
        } else {
            $meta['lead_car_luggage'] = [max(0, (int) $suitcases), max(0, (int) $hand)];
        }
        $this->forceFill(['meta' => $meta])->save();
    }

    /** "2 suitcases · 1 hand luggage" for a [suitcases, hand] pair. */
    public static function luggagePairLine(array $pair): string
    {
        [$s, $h] = [(int) $pair[0], (int) $pair[1]];

        return $s.' suitcase'.($s === 1 ? '' : 's').' · '.$h.' hand luggage';
    }

    /** What the LEAD driver's sheet shows for luggage (their car's share once split). */
    public function leadCarLuggageLine(): string
    {
        if ($this->hasExtraDrivers() && $this->luggageIsSplit()) {
            return self::luggagePairLine($this->leadCarLuggage()).' in your car';
        }

        return $this->luggageBreakdown();
    }

    /** What an EXTRA car's sheet shows for luggage. */
    public function extraCarLuggageLine(string $token): string
    {
        $pair = $this->extraDriverLuggage($token);

        return $pair !== null ? self::luggagePairLine($pair).' in your car' : $this->luggageBreakdown();
    }

    /* Per-car PAYROLL — each extra car is paid separately from the lead driver
     * and from each other. Pay/paid/history live inside the car's own entry. */

    public function extraDriverPay(string $token): ?float
    {
        $d = $this->extraDriver($token);

        return isset($d['pay']) && $d['pay'] !== null ? (float) $d['pay'] : null;
    }

    public function extraDriverPaidAmount(string $token): float
    {
        return (float) ($this->extraDriver($token)['paid'] ?? 0);
    }

    public function extraDriverPayRemaining(string $token): ?float
    {
        $pay = $this->extraDriverPay($token);

        return $pay === null ? null : round(max(0.0, $pay - $this->extraDriverPaidAmount($token)), 2);
    }

    public function setExtraDriverPay(string $token, float $amount): void
    {
        $this->updateExtraDriver($token, function (array $d) use ($amount) {
            $d['pay'] = round($amount, 2);
            $d['pay_auto'] = false; // typed by the office — never auto-changed

            return $d;
        });
    }

    public function recordExtraDriverPayment(string $token, float $amount, ?string $by = null, ?string $note = null): void
    {
        $this->updateExtraDriver($token, function (array $d) use ($amount, $by, $note) {
            $d['paid'] = round((float) ($d['paid'] ?? 0) + $amount, 2);
            $d['history'][] = ['amount' => round($amount, 2), 'at' => now()->toDateTimeString(), 'by' => $by, 'note' => $note];

            return $d;
        });
    }

    public function extraDriverLinkUrl(string $token): string
    {
        return route('driver.car', $token);
    }

    /** Resolve the booking that owns an extra-car token (unique 40-char string). */
    public static function byExtraDriverToken(string $token): ?self
    {
        $token = trim($token);
        if ($token === '') {
            return null;
        }

        return static::where('meta', 'like', '%'.$token.'%')->get()
            ->first(fn (self $b) => $b->extraDriver($token) !== null);
    }

    /**
     * A journey signature: the pickup minute + the customer (phone if we have
     * it, else the name). Two records that share it are the same journey. Null
     * when we can't identify it confidently — those are never matched, so we
     * never collapse two different jobs that merely share a time.
     */
    public function journeySignature(): ?string
    {
        if (! $this->pickup_at) {
            return null;
        }

        $phone = \App\Support\Phone::wa($this->customer?->phone);
        if (filled($phone)) {
            $customer = 'p:'.$phone;
        } elseif (filled($this->customer?->name)) {
            $customer = 'n:'.strtolower(preg_replace('/\s+/', ' ', trim($this->customer->name)));
        } else {
            return null;
        }

        return $this->pickup_at->format('YmdHi').'|'.$customer;
    }

    /** Resolve a booking from a driver-link token, or null. */
    public static function byDriverLinkToken(string $token): ?self
    {
        $token = trim($token);
        if ($token === '') {
            return null;
        }

        // Indexed column first (fast, reliable); legacy meta fallback for links
        // sent before the column existed. try/catch survives pre-migration.
        try {
            if ($found = static::where('driver_link_token', $token)->first()) {
                return $found;
            }
        } catch (\Throwable) {
            // column not migrated yet — fall through to the meta lookup
        }

        try {
            if ($found = static::where('meta->driver_link_token', $token)->first()) {
                return $found;
            }
        } catch (\Throwable) {
            // JSON query quirk — fall through to the PHP scan
        }

        // Aliases: a link sent for a copy that was later MERGED into another
        // booking must still resolve to the survivor (the token is carried over).
        try {
            if ($found = static::whereJsonContains('meta->driver_link_aliases', $token)->first()) {
                return $found;
            }
        } catch (\Throwable) {
            // fall through to the PHP scan
        }

        // Safety net: a valid link must never fail to resolve.
        return static::where(fn ($q) => $q->whereNotNull('meta->driver_link_token')
                ->orWhereNotNull('meta->driver_link_aliases'))
            ->get()
            ->first(fn ($b) => ($b->meta['driver_link_token'] ?? null) === $token
                || in_array($token, (array) ($b->meta['driver_link_aliases'] ?? []), true));
    }

    /**
     * The booking that owns this external/ETO reference — matching the live
     * external_reference OR a reference that was previously MERGED into this
     * booking (meta['merged_references']). Every import path uses this so a
     * reference already folded into another booking updates THAT booking instead
     * of being re-created as a fresh duplicate ("don't separate them again").
     */
    public static function resolveByReference(?string $reference): ?self
    {
        $reference = trim((string) $reference);
        if ($reference === '') {
            return null;
        }

        // Live reference first (indexed, fast).
        if ($found = static::where('external_reference', $reference)->first()) {
            return $found;
        }

        // A merged-away reference carried as an alias on the survivor.
        try {
            if ($found = static::whereJsonContains('meta->merged_references', $reference)->first()) {
                return $found;
            }
        } catch (\Throwable) {
            // JSON query unsupported — fall through to the PHP scan.
        }

        return static::where('meta', 'like', '%"'.$reference.'"%')
            ->get()
            ->first(fn (self $b) => in_array($reference, (array) ($b->meta['merged_references'] ?? []), true));
    }

    /** When the office last asked the driver to share their location. */
    public function locationRequestedAt(): ?\Illuminate\Support\Carbon
    {
        $at = $this->meta['location_request_at'] ?? null;

        return $at ? \Illuminate\Support\Carbon::parse($at) : null;
    }

    /**
     * True when the office has asked for a location and the driver hasn't
     * answered it yet (no ping newer than the request). Drives the one-off
     * share on the driver's job screen.
     */
    public function locationRequestPending(): bool
    {
        $requestedAt = $this->locationRequestedAt();
        if (! $requestedAt || $this->status->isTerminal()) {
            return false;
        }

        $latest = $this->latestLocation();

        return ! $latest || $latest->captured_at->lt($requestedAt);
    }

    /**
     * The number to drop into a DRIVER BRIEF (the block the office copies and
     * sends the driver on WhatsApp) — exactly what that driver would see on their
     * own job screen. A third-party / cover driver gets the masked switchboard
     * line (their real customer number is never pasted into a message); a director
     * driving their own job (Abdi / Maj), or an unmasked job, gets the real
     * customer number — masking a director from the customer serves no purpose.
     */
    public function driverBriefContact(): ?string
    {
        return $this->driverContactNumber();
    }

    /**
     * The ONLY customer contact number a driver may ever see: the masked
     * Twilio Proxy line of the open session. Null when masking isn't active —
     * in which case driver-facing screens show NO number at all (the office
     * relays anything urgent). The real number never reaches a driver view.
     */
    public function driverContactNumber(): ?string
    {
        // An admin driving their own job (Abdi / Maj), or a job the office has
        // unmasked, gets the customer's real number.
        if ($this->driverSeesRealNumber()) {
            return $this->customer?->phone;
        }

        // Switchboard: the driver rings the permanent CET driver line to reach
        // the customer (same number on every job — safe to show in advance).
        if (filled($line = config('services.twilio_masking.driver_line'))) {
            return $line;
        }

        try {
            return $this->proxySessions()->open()->latest('opened_at')->value('masked_number');
        } catch (\Throwable) {
            return null; // masking tables not migrated yet — never break a page
        }
    }

    /**
     * True when the office has switched masking OFF for this specific job — e.g.
     * a return leg where the customer and driver already have each other's
     * numbers from the outbound, so a masked line just gets in the way.
     */
    public function maskingDisabled(): bool
    {
        // Prefer the durable column (no sync ever rewrites it); fall back to the
        // old meta flag for jobs unmasked before the column existed, and so it
        // still works if the migration hasn't been run yet.
        return (bool) $this->getAttribute('masking_disabled')
            || (bool) ($this->meta['masking_disabled'] ?? false);
    }

    /**
     * True when the driver's job screen shows the customer's REAL number rather
     * than a masked Twilio line: either the driver is an admin/owner (trusted
     * with it, and it saves a credit), or masking was turned off for this job.
     */
    public function driverSeesRealNumber(): bool
    {
        return ($this->driver?->isAdmin() ?? false) || $this->maskingDisabled();
    }

    /** Default masking timings — how long BEFORE pickup the line goes live, and
     *  how long AFTER drop-off it stays open. Both overridable per booking. */
    public const MASKING_LEAD_MINUTES = 90;

    public const MASKING_GRACE_HOURS = 4;

    /** Minutes before pickup the masked line goes live for this job. */
    public function maskingLeadMinutes(): int
    {
        $v = $this->meta['masking_lead_minutes'] ?? null;

        return $v !== null ? max(0, (int) $v) : self::MASKING_LEAD_MINUTES;
    }

    /** Hours after drop-off the masked line stays open for this job. */
    public function maskingGraceHours(): float
    {
        $v = $this->meta['masking_grace_hours'] ?? null;

        return $v !== null ? max(0, (float) $v) : self::MASKING_GRACE_HOURS;
    }

    /** When the masked line should go live — pickup minus the lead. Null if no pickup. */
    public function maskingOpensAt(): ?\Illuminate\Support\Carbon
    {
        return $this->pickup_at?->copy()->subMinutes($this->maskingLeadMinutes());
    }

    /** Whether we're inside the window where the masked line should be live. */
    public function maskingWindowOpen(): bool
    {
        $opensAt = $this->maskingOpensAt();

        return $opensAt !== null && now()->gte($opensAt);
    }

    /** The masked line the CUSTOMER dials/receives from (for driver-details messages). */
    public function customerMaskedNumber(): ?string
    {
        // No masking on either side when an owner (admin) drives their own job,
        // or the office has unmasked it → the customer gets the driver's REAL
        // number (kept consistent with the driver's own screen).
        if ($this->driverSeesRealNumber()) {
            return null;
        }

        // Switchboard: the customer rings the CET customer line to reach whoever's
        // driving this job. Resolved via MaskingService so the in-app Setting and
        // any number-changeover cutover (old number for pre-cutover jobs) apply.
        if (filled($line = app(\App\Services\Telephony\MaskingService::class)->customerLine($this))) {
            return $line;
        }

        try {
            return $this->proxySessions()->open()->latest('opened_at')->value('customer_masked_number');
        } catch (\Throwable) {
            return null; // masking tables not migrated yet — never break a booking
        }
    }

    /**
     * Other LIVE bookings that look like the same journey (a likely duplicate), by
     * EITHER signal:
     *   • same pickup minute AND same customer OR same drop-off; or
     *   • the SAME flight number AND same customer within a couple of days — which
     *     catches an arrival (or departure) entered twice, INCLUDING a paired a/b
     *     where both legs ended up on the same flight. A genuine return has a
     *     DIFFERENT flight each way, so it is never false-flagged.
     * Cancelled / no-show jobs are ignored.
     */
    public function duplicateCandidates(): \Illuminate\Support\Collection
    {
        if (! $this->pickup_at) {
            return collect();
        }

        $name = \Illuminate\Support\Str::lower(trim((string) ($this->displayCustomerName() ?? '')));
        $dropoff = \Illuminate\Support\Str::lower(trim((string) $this->destination_address));
        $flight = strtoupper(trim((string) $this->flight_number));
        $myNotDupe = $this->notDuplicateKeys();
        $myKeys = $this->bookingKeys();

        return static::query()
            ->where('id', '!=', $this->id)
            ->whereNotIn('status', [BookingStatus::Cancelled->value, BookingStatus::NoShow->value])
            ->where(function ($q) use ($flight) {
                // Close in time (the original signal)…
                $q->whereBetween('pickup_at', [$this->pickup_at->copy()->subMinute(), $this->pickup_at->copy()->addMinute()]);
                // …or the same flight within a couple of days.
                if ($flight !== '') {
                    $q->orWhere(function ($q2) use ($flight) {
                        $q2->whereRaw('UPPER(flight_number) = ?', [$flight])
                            ->whereBetween('pickup_at', [$this->pickup_at->copy()->subDays(2), $this->pickup_at->copy()->addDays(2)]);
                    });
                }
            })
            ->with(['customer', 'calendarEvent'])
            ->get()
            ->filter(function (self $b) use ($name, $dropoff, $flight, $myNotDupe, $myKeys) {
                $bName = \Illuminate\Support\Str::lower(trim((string) ($b->displayCustomerName() ?? '')));
                $bDrop = \Illuminate\Support\Str::lower(trim((string) $b->destination_address));
                $bFlight = strtoupper(trim((string) $b->flight_number));

                // Same flight + same customer = a duplicate leg (not a real return,
                // which flies a different number each way).
                $sameFlight = $flight !== '' && $bFlight === $flight && $name !== '' && $bName === $name;

                // Same minute + same customer/drop-off = a classic double-entry.
                $closeInTime = $b->pickup_at
                    && abs($b->pickup_at->diffInSeconds($this->pickup_at)) <= 60
                    && (($name !== '' && $bName === $name) || ($dropoff !== '' && $bDrop === $dropoff));

                if (! $sameFlight && ! $closeInTime) {
                    return false;
                }

                // The operator confirmed this pair is NOT a duplicate — two real
                // separate jobs. Stay quiet (checked both ways; the flag is written
                // on both records).
                $bKeys = $b->bookingKeys();
                if (array_intersect($bKeys, $myNotDupe) || array_intersect($myKeys, $b->notDuplicateKeys())) {
                    return false;
                }

                return true;
            })
            ->values();
    }

    /** Stable identifiers for this booking (its own ref + any external ref). */
    public function bookingKeys(): array
    {
        return array_values(array_filter([$this->reference, $this->external_reference], fn ($v) => filled($v)));
    }

    /** References the operator has confirmed are NOT the same journey as this one. */
    public function notDuplicateKeys(): array
    {
        return array_map('strval', (array) ($this->meta['not_duplicate_refs'] ?? []));
    }

    /**
     * Record that $other is a genuinely separate booking (not a duplicate of
     * this one) so it's never flagged again. Keyed by stable reference so it
     * survives a re-import. Symmetric — call once per side.
     */
    public function markNotDuplicateOf(self $other): void
    {
        $keys = array_values(array_unique(array_merge($this->notDuplicateKeys(), $other->bookingKeys())));
        $this->forceFill(['meta' => array_merge($this->meta ?? [], ['not_duplicate_refs' => $keys])])->save();
    }

    /** True when another live booking looks like the same journey. */
    public function looksDuplicated(): bool
    {
        return $this->duplicateCandidates()->isNotEmpty();
    }

    /** The fare for this job (agreed final, else the quote), or null. */
    public function fareAmount(): ?float
    {
        $amount = $this->final_price ?? $this->quoted_price;

        return $amount !== null ? (float) $amount : null;
    }

    /* ---- Cancellation charge -------------------------------------------------
     * A job cancelled late is often still charged (e.g. 50%), and the driver
     * still earns their share. Recorded here so a charged cancellation counts on
     * payroll (driver's cut) and in revenue (the fee), instead of vanishing like
     * a free cancellation. Stored in meta (no migration). */

    /** The amount charged to the customer for a cancelled/no-show job, or null. */
    public function cancellationFee(): ?float
    {
        $v = $this->meta['cancellation']['fee'] ?? null;

        return $v !== null ? (float) $v : null;
    }

    /** The driver's pay for a charged cancellation, or null. */
    public function cancellationDriverPay(): ?float
    {
        $v = $this->meta['cancellation']['driver_pay'] ?? null;

        return $v !== null ? (float) $v : null;
    }

    /** The full fare the job would have been, before the cancellation charge. */
    public function cancellationOriginalFare(): ?float
    {
        $v = $this->meta['cancellation']['original_fare'] ?? null;

        return $v !== null ? (float) $v : null;
    }

    /** True when this is a cancelled/no-show job that still carries a charge. */
    public function hasCancellationCharge(): bool
    {
        return in_array($this->status, [BookingStatus::Cancelled, BookingStatus::NoShow], true)
            && $this->cancellationFee() !== null && $this->cancellationFee() > 0.001;
    }

    /**
     * Record (or update) a cancellation charge: the fee kept from the customer
     * and the driver's share. The fee becomes the job's final price so revenue
     * counts it; the driver's cut goes through the normal payroll block so it
     * shows on Payroll and can be marked paid like any other job.
     */
    public function setCancellationCharge(float $fee, ?float $driverPay, ?User $by = null): void
    {
        $meta = $this->meta ?? [];
        $existing = $meta['cancellation'] ?? [];
        $meta['cancellation'] = [
            'fee' => round($fee, 2),
            'driver_pay' => $driverPay !== null ? round($driverPay, 2) : null,
            // Remember the original fare once, so re-editing the charge keeps it.
            'original_fare' => $existing['original_fare'] ?? $this->fareAmount(),
            'at' => now()->toIso8601String(),
            'by' => $by?->id,
        ];
        // A charge and a refund are independent — keep any recorded refund in place.
        if (isset($existing['refund'])) {
            $meta['cancellation']['refund'] = $existing['refund'];
        }
        if ($driverPay !== null) {
            $payroll = $meta['payroll'] ?? [];
            $payroll['pay'] = round($driverPay, 2);
            $meta['payroll'] = $payroll;
        }
        $this->final_price = round($fee, 2);
        $this->forceFill(['meta' => $meta])->save();
    }

    /** Remove a cancellation charge, restoring the original fare. Any refund stays. */
    public function clearCancellationCharge(): void
    {
        $meta = $this->meta ?? [];
        $cancellation = $meta['cancellation'] ?? [];
        $original = $cancellation['original_fare'] ?? null;
        $refund = $cancellation['refund'] ?? null;

        if ($refund !== null) {
            // Keep the refund record (and the original fare it relates to).
            $meta['cancellation'] = ['original_fare' => $original, 'refund' => $refund];
        } else {
            unset($meta['cancellation']);
        }
        if ($original !== null) {
            $this->final_price = $original;
        }
        $this->forceFill(['meta' => $meta])->save();
    }

    /* ---- Cancellation refund -------------------------------------------------
     * Sometimes a cancellation is a FULL (or part) refund to the customer. The
     * actual card refund is processed by hand in Square — this records what went
     * back and why, and (when it covers what was paid) flips the job to
     * 'refunded' so money returned to the customer isn't counted as revenue. */

    /** The amount refunded to the customer on a cancelled/no-show job, or null. */
    public function cancellationRefund(): ?float
    {
        $v = $this->meta['cancellation']['refund']['amount'] ?? null;

        return $v !== null ? (float) $v : null;
    }

    /** Why the refund was given (operator's note), or null. */
    public function cancellationRefundReason(): ?string
    {
        return $this->meta['cancellation']['refund']['reason'] ?? null;
    }

    /** True when a refund has been recorded on this cancelled/no-show job. */
    public function hasCancellationRefund(): bool
    {
        return in_array($this->status, [BookingStatus::Cancelled, BookingStatus::NoShow], true)
            && $this->cancellationRefund() !== null && $this->cancellationRefund() > 0.001;
    }

    /**
     * Record a refund to the customer for a cancelled/no-show job. Logs the amount,
     * reason and who did it; the real card refund is done by hand in Square. When
     * the refund covers what the customer actually paid, the job is marked
     * 'refunded' so it doesn't read as money still held.
     */
    public function setCancellationRefund(float $amount, ?string $reason, ?User $by = null): void
    {
        $meta = $this->meta ?? [];
        $cancellation = $meta['cancellation'] ?? [];
        $cancellation['original_fare'] = $cancellation['original_fare'] ?? $this->fareAmount();
        $cancellation['refund'] = [
            'amount' => round($amount, 2),
            'reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
            // Remember what the job's payment status was, so removing the refund can
            // put it back (marking it 'refunded' loses the fact that it was paid).
            'prior_payment_status' => $this->payment_status !== 'refunded'
                ? $this->payment_status
                : ($cancellation['refund']['prior_payment_status'] ?? $this->payment_status),
            'at' => now()->toIso8601String(),
            'by' => $by?->id,
        ];
        $meta['cancellation'] = $cancellation;

        $update = ['meta' => $meta];
        $paid = $this->transactionsPaidTotal();
        if ($paid > 0 && $amount + 0.01 >= $paid) {
            $update['payment_status'] = 'refunded';
        }
        $this->forceFill($update)->save();
    }

    /** Remove a recorded refund (and undo the 'refunded' flag if it was set). */
    public function clearCancellationRefund(): void
    {
        $meta = $this->meta ?? [];
        if (! isset($meta['cancellation']['refund'])) {
            return;
        }
        $prior = $meta['cancellation']['refund']['prior_payment_status'] ?? null;
        unset($meta['cancellation']['refund']);
        // If no charge is left either, drop the whole cancellation block.
        if (empty($meta['cancellation']['fee'])) {
            unset($meta['cancellation']);
        }

        $update = ['meta' => $meta];
        if ($this->payment_status === 'refunded') {
            // Put back the status the job had before the refund (it was 'refunded'
            // that hid the paid state); fall back to the ledger if we never stored it.
            $update['payment_status'] = $prior
                ?? ($this->transactionsPaidTotal() > 0 ? 'paid' : 'pending');
        }
        $this->forceFill($update)->save();
    }

    /**
     * A wa.me deep link to message THIS job's driver (admin-side — the office
     * has the driver's real number). Null when there's no usable driver number.
     */
    public function driverWhatsAppLink(): ?string
    {
        $wa = \App\Support\Phone::wa($this->driverRealPhone());

        return $wa ? 'https://wa.me/'.$wa : null;
    }

    /**
     * The driver's REAL phone number for office contact (driver link, brief,
     * WhatsApp). SAFETY: an allocated login driver is the single source of truth —
     * use THEIR own saved number only, NEVER the manually-typed driver_details
     * (that can be a different person, e.g. a second driver with the same first
     * name). Only a job with no allocated login driver uses the manual cover
     * details. Returns null (not a wrong number) when the allocated driver has no
     * phone saved — the caller must warn, not guess.
     */
    public function driverRealPhone(): ?string
    {
        if ($this->driver_id) {
            // Drivers directory (up-to-date, office-maintained) first, then the
            // account's own field. Both are keyed to THIS driver by id, so there's
            // no wrong-person risk. Never the manual driver_details for a login
            // driver. Null (not a guess) when neither has a number.
            return $this->driver?->coverDriver?->phone
                ?: (filled($this->driver?->phone) ? $this->driver->phone : null);
        }

        return $this->meta['driver_details']['phone'] ?? null;
    }

    /** Who a driver message will actually reach — "Name (REG)" — for confirmation. */
    public function driverContactLabel(): ?string
    {
        if ($this->driver_id) {
            $reg = $this->driverVehicleReg();

            return trim(($this->driver?->name ?? 'Driver').($reg ? ' ('.$reg.')' : ''));
        }

        return $this->meta['driver_details']['name'] ?? null;
    }

    /**
     * If this job is completed but has NO review request, explain why (so the
     * office isn't left wondering). Returns null when a review exists, the job
     * isn't complete, or a review is simply still to be prepared.
     */
    /**
     * Has the office turned OFF review requests for this booking? Used when a
     * customer had a bad experience (or is one we'd rather not ask) — nothing is
     * ever auto-queued and the manual "Request a review" button is hidden. Stored
     * in meta so it needs no migration.
     */
    public function reviewSuppressed(): bool
    {
        return (bool) ($this->meta['no_review'] ?? false);
    }

    /**
     * Turn review requests off (or back on) for this booking. Turning them off also
     * removes any review request that's still QUEUED (not yet sent) so it drops off
     * the office's send list. An already-sent review is left alone — it's gone out.
     */
    public function setReviewSuppressed(bool $off): void
    {
        $meta = $this->meta ?? [];
        if ($off) {
            $meta['no_review'] = true;
        } else {
            unset($meta['no_review']);
        }
        $this->forceFill(['meta' => $meta])->save();

        if ($off) {
            $this->messages()->where('type', 'review_request')->whereNull('sent_at')->delete();
        }
    }

    public function reviewSkipReason(): ?string
    {
        if ($this->status->value !== 'complete') {
            return null;
        }
        if ($this->reviewSuppressed()) {
            return 'Review requests are turned OFF for this booking — the customer won’t be asked.';
        }
        if ($this->messages()->where('type', 'review_request')->exists()) {
            return null; // it has one
        }
        if (blank($this->customer?->phone)) {
            return 'No review request — no phone number on file for this customer.';
        }
        if ($this->customer_id) {
            $otherIds = static::where('customer_id', $this->customer_id)
                ->where('id', '!=', $this->id)->pluck('id');
            if ($otherIds->isNotEmpty()
                && \App\Models\Message::where('type', 'review_request')->whereIn('booking_id', $otherIds)->exists()) {
                return 'No review request — this customer was already asked on an earlier booking (once per customer).';
            }
        }

        return null;
    }

    // ----- Scopes --------------------------------------------------------

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', [
            BookingStatus::Accepted->value,
            BookingStatus::EnRoute->value,
            BookingStatus::Arrived->value,
            BookingStatus::Collected->value,
        ]);
    }

    /**
     * Jobs worth a customer reminder. Directors (24 Nov 2026): a website QUOTE REQUEST
     * the customer hasn't paid for yet (still pending) must never prompt "send reminder".
     * Once it's paid or allocated it's a real job and reminders resume.
     */
    public function scopeReminderWorthy(Builder $query): Builder
    {
        return $query->whereNot(fn (Builder $q) => $q
            ->where('status', BookingStatus::Pending->value)
            ->whereNotNull('meta->quote_request')->where('meta->quote_request', true)
            ->where(fn (Builder $p) => $p->whereNull('payment_status')->orWhere('payment_status', '!=', 'paid')));
    }

    /**
     * Website bookings still waiting for the customer to pay: card (or a quote
     * request) placed online, still pending and not paid. Directors (24 Nov 2026):
     * these must stay OFF the jobs list until paid. Cash and account bookings are
     * real jobs straight away.
     */
    public function scopeAwaitingWebPayment(Builder $query): Builder
    {
        return $query->where('source', 'web')
            ->where('status', BookingStatus::Pending->value)
            ->where(fn (Builder $p) => $p->whereNull('payment_status')->orWhere('payment_status', '!=', 'paid'))
            ->where(fn (Builder $m) => $m->where('payment_method', 'card')
                ->orWhere(fn (Builder $q) => $q->whereNotNull('meta->quote_request')->where('meta->quote_request', true)));
    }

    /** Everything except AwaitingWebPayment (null-safe, so nothing else drops out). */
    public function scopeNotAwaitingWebPayment(Builder $query): Builder
    {
        return $query->whereNotIn('id', fn ($sub) => $sub->select('id')->from('bookings')
            ->where('source', 'web')
            ->where('status', BookingStatus::Pending->value)
            ->where(fn ($p) => $p->whereNull('payment_status')->orWhere('payment_status', '!=', 'paid'))
            ->where(fn ($m) => $m->where('payment_method', 'card')
                ->orWhere(fn ($q) => $q->whereNotNull('meta->quote_request')->where('meta->quote_request', true))));
    }

    /** Jobs in a GPS-tracked state — from the Set off tap until Complete. */
    public function scopeTracked(Builder $query): Builder
    {
        return $query->whereIn('status', [
            BookingStatus::EnRoute->value,
            BookingStatus::Arrived->value,
            BookingStatus::Collected->value,
        ]);
    }

    public function scopeForDriver(Builder $query, int $driverId): Builder
    {
        return $query->where('driver_id', $driverId);
    }

    /**
     * A booking the office has PARKED for a reschedule (e.g. the customer's
     * flight was cancelled and they'll rebook once they have new details).
     * It sits in the Cancelled lifecycle state — so it's off every live list,
     * its reminders are dropped and its masked line is closed — but it is NOT a
     * true cancellation: the record and any payment are held, ready to carry
     * over to the new date via Reschedule. The flag is what tells the two apart.
     */
    public function isPostponed(): bool
    {
        return $this->status === BookingStatus::Cancelled
            && ! empty($this->meta['postponed']);
    }

    /** Status label for the office UI — "Postponed" for a parked job, else the raw label. */
    public function statusLabel(): string
    {
        return $this->isPostponed() ? 'Postponed' : $this->status->label();
    }

    /**
     * Undo a return pairing — clears the return flag and the link on BOTH legs and
     * sets them back to one-way. For the rare case where ETO's a/b suffix linked two
     * bookings that aren't actually a return. Safe on an already-unpaired booking.
     */
    public function unlinkReturnPair(): void
    {
        $sibling = $this->linkedBooking;
        foreach (array_filter([$this, $sibling]) as $leg) {
            $meta = $leg->meta ?? [];
            unset($meta['matched_return']); // stop combining cash on the outbound
            $leg->forceFill([
                'is_return_leg' => false,
                'linked_booking_id' => null,
                'journey_type' => 'one_way',
                'meta' => $meta ?: null,
            ])->save();
        }
    }

    /**
     * Match TWO existing separate bookings as an outbound + return pair, so the
     * cash combines on the outbound (the outbound driver collects both legs' cash;
     * the return reads "collect nothing"). The EARLIER pickup is the outbound, the
     * later is the return leg.
     */
    public function linkAsReturnPair(self $other): void
    {
        if ($other->id === $this->id) {
            return;
        }

        $thisFirst = $this->pickup_at && $other->pickup_at && $this->pickup_at->lte($other->pickup_at);
        $outbound = $thisFirst ? $this : $other;
        $return = $thisFirst ? $other : $this;

        $outbound->forceFill(['linked_booking_id' => $return->id, 'journey_type' => 'return', 'is_return_leg' => false])->save();

        // Flag the return as part of an OFFICE-MATCHED pair. The cash only combines
        // on the outbound when the SAME driver does both legs (one hand-over); with
        // DIFFERENT drivers each driver collects their own leg. Driver PAY is always
        // per-leg and untouched either way. (Distinct from "Create return leg", which
        // stays priced/collected separately.)
        $return->forceFill([
            'linked_booking_id' => $outbound->id,
            'journey_type' => 'return',
            'is_return_leg' => true,
            'meta' => array_merge($return->meta ?? [], ['matched_return' => true]),
        ])->save();
    }

    /**
     * Bring a RETURN leg in line with its outbound (directors, 10 Dec 2026): same
     * passengers, luggage, passenger name/mobile, booker, vehicle and child seats,
     * and the SAME DRIVER as the outbound (rotation: a paired return inherits the
     * outbound driver and never advances the pointer). Anything the office already
     * changed by hand on the return (edited_fields) is left alone, and a return
     * that's already running or finished is never touched. Returns what changed.
     *
     * @return array<int, string>
     */
    public function syncReturnFromOutbound(self $outbound, bool $driverOnly = false): array
    {
        if ($this->status->isTerminal() || ! in_array($this->status->value, ['pending', 'allocated'], true)) {
            return [];
        }
        $edited = (array) ($this->meta['edited_fields'] ?? []);
        $meta = $this->meta ?? [];
        $om = $outbound->meta ?? [];
        $changed = [];
        if (! $driverOnly) {

            if (! in_array('passengers', $edited, true) && $outbound->passengers && (int) $this->passengers !== (int) $outbound->passengers) {
                $this->passengers = $outbound->passengers;
                $changed[] = 'passengers';
            }
            if (! in_array('luggage', $edited, true)) {
                [$s, $h] = $outbound->displayLuggageCounts();
                if (((int) ($meta['suitcases'] ?? -1)) !== $s || ((int) ($meta['hand_luggage'] ?? -1)) !== $h) {
                    $meta['suitcases'] = $s;
                    $meta['hand_luggage'] = $h;
                    $this->luggage = $s + $h;
                    $changed[] = 'luggage';
                }
            }
            foreach (['lead_name', 'lead_phone', 'booked_by', 'booker_name', 'booker_phone', 'booker_email',
                'child_seats', 'booster_seats', 'infant_seats'] as $k) {
                if (! in_array($k, $edited, true) && filled($om[$k] ?? null) && ($meta[$k] ?? null) !== $om[$k]) {
                    $meta[$k] = $om[$k];
                    $changed[] = $k;
                }
            }
            if (! in_array('vehicle', $edited, true) && $outbound->vehicle_type_id && $this->vehicle_type_id !== $outbound->vehicle_type_id) {
                $this->vehicle_type_id = $outbound->vehicle_type_id;
                $changed[] = 'vehicle';
            }
            $this->meta = $meta;
            $this->save();
        }

        // Same driver as the outbound (the driver who did the job, or whose job it was).
        if (! $this->driver_id && $outbound->driver_id) {
            $this->refresh();
            $driver = app(\App\Services\RotationService::class)->allocate($this);
            if (! $driver) {
                // Non-rotation vehicle (V-Class, minibus, cover): same driver, no pointer change.
                $this->forceFill(['driver_id' => $outbound->driver_id])->save();
                $this->applyDefaultDriverPay();
            }
            $changed[] = 'driver';
        }

        return $changed;
    }

    /** True when this is the return leg of an OFFICE-MATCHED pair. */
    public function isMatchedReturnLeg(): bool
    {
        return $this->is_return_leg && ! empty($this->meta['matched_return']);
    }

    /** Status key for the UI badge CSS class — "postponed" for a parked job. */
    public function statusKey(): string
    {
        return $this->isPostponed() ? 'postponed' : $this->status->value;
    }

    // ----- Helpers -------------------------------------------------------

    /**
     * Deep link that opens this flight on Flightradar24 (free, no API key) — the
     * live tracker the office already uses. Null when there's no flight number.
     */
    public static function flightRadarLink(?string $flightNumber): ?string
    {
        $fn = self::normaliseFlightNumberForFr24($flightNumber);

        return $fn !== '' ? 'https://www.flightradar24.com/data/flights/'.$fn : null;
    }

    /**
     * ICAO (3-letter) → IATA (2-letter) for the carriers a UK transfer firm
     * actually sees. Extend as needed.
     *
     * @return array<string, string>
     */
    private static function icaoToIata(): array
    {
        return [
            'BAW' => 'BA', 'VIR' => 'VS', 'EZY' => 'U2', 'RYR' => 'FR', 'EXS' => 'LS',
            'TOM' => 'BY', 'DLH' => 'LH', 'AFR' => 'AF', 'KLM' => 'KL', 'UAE' => 'EK',
            'QTR' => 'QR', 'ETD' => 'EY', 'DAL' => 'DL', 'UAL' => 'UA', 'AAL' => 'AA',
            'ACA' => 'AC', 'SWR' => 'LX', 'IBE' => 'IB', 'TAP' => 'TP', 'THY' => 'TK',
            'ELY' => 'LY', 'SAS' => 'SK', 'AUA' => 'OS', 'BEL' => 'SN', 'EIN' => 'EI',
            'WZZ' => 'W6', 'FIN' => 'AY', 'ICE' => 'FI', 'QFA' => 'QF', 'SIA' => 'SQ',
            'CPA' => 'CX', 'ANA' => 'NH', 'JAL' => 'JL', 'ETH' => 'ET', 'MSR' => 'MS',
            'RJA' => 'RJ', 'SVA' => 'SV', 'GFA' => 'GF', 'OMA' => 'WY', 'PIA' => 'PK',
            'AIC' => 'AI', 'THA' => 'TG', 'MAS' => 'MH', 'CCA' => 'CA', 'CES' => 'MU',
            'CSN' => 'CZ', 'KAL' => 'KE', 'AZA' => 'AZ', 'ITY' => 'AZ', 'LOT' => 'LO',
            // Sister airlines that fly under their own codes (16 Dec 2026: easyJet
            // Europe flights came through as EJU…, Flightradar24 found nothing).
            'EJU' => 'EC', 'EZS' => 'DS', 'WUK' => 'W9', 'WMT' => 'W4', 'JAF' => 'TB',
            'TUI' => 'X3', 'TFL' => 'OR', 'LDM' => 'OE', 'RYS' => 'RR', 'AMQ' => 'AL',
            'LOG' => 'LM', 'NOZ' => 'DY', 'EWG' => 'EW', 'VLG' => 'VY', 'AEE' => 'A3',
            'BCY' => 'WX', 'JBU' => 'B6', 'WJA' => 'WS',
        ];
    }

    /**
     * Pull the airline code + flight number + optional suffix out of a value that
     * may carry extra text — "QR027 (Qatar Airways)", "BA 1234", "U22366 arrives
     * 19:10". Handles IATA codes that contain a DIGIT (easyJet U2, Wizz W6) and
     * 3-letter ICAO codes. Returns the IATA form, the ICAO callsign (when known)
     * and the bare number. Null when there's no recognisable flight code.
     *
     * @return array{iata: string, icao: ?string, number: string, suffix: string}|null
     */
    private static function parseFlight(?string $flightNumber): ?array
    {
        // Drop bracketed airline names so "(Qatar Airways)" can't be mis-parsed.
        $raw = preg_replace('/\(.*?\)/', ' ', strtoupper((string) $flightNumber));

        // Airline code = 3-letter ICAO, OR a 2-char IATA code with at least one
        // letter (letter+letter BA, letter+digit U2, or digit+letter 4U), then
        // the flight number (leading zeros stripped) and an optional suffix.
        if (! preg_match('/([A-Z]{3}|[A-Z]\d|\d[A-Z]|[A-Z]{2})\s*0*(\d{1,4})([A-Z]?)/', $raw, $m)) {
            return null;
        }

        $code = $m[1];
        $icaoToIata = self::icaoToIata();
        $iataToIcao = array_flip($icaoToIata);

        if (isset($icaoToIata[$code])) {          // gave us the ICAO code
            $iata = $icaoToIata[$code];
            $icao = $code;
        } elseif (isset($iataToIcao[$code])) {    // gave us a known IATA code
            $iata = $code;
            $icao = $iataToIcao[$code];
        } else {                                  // unknown carrier
            $iata = $code;
            $icao = null;
        }

        return ['iata' => $iata, 'icao' => $icao, 'number' => $m[2], 'suffix' => $m[3]];
    }

    /**
     * The tidy IATA flight code (e.g. "QR027 (Qatar Airways)" → "QR27", easyJet
     * "U22366" → "U22366"), leading zeros stripped, extra text ignored. '' when
     * there's no recognisable flight code.
     */
    public static function cleanFlightCode(?string $flightNumber): string
    {
        $p = self::parseFlight($flightNumber);

        return $p ? $p['iata'].$p['number'].$p['suffix'] : '';
    }

    /**
     * Flightradar24's /data/flights/ URL wants a clean airline code + number with
     * no leading zeros. FR24 indexes every flight under its IATA code — easyJet
     * is "u2542", NOT the ICAO callsign "ezy542" (which returns "No flights
     * found"). So we ALWAYS use the IATA form here, even for carriers whose IATA
     * code carries a digit (easyJet U2, Wizz W6). ETO stores the ICAO form
     * ("EZY542"); parseFlight() maps it back to IATA so the link resolves.
     */
    public static function normaliseFlightNumberForFr24(?string $flightNumber): string
    {
        $p = self::parseFlight($flightNumber);
        if ($p) {
            return strtolower($p['iata'].$p['number'].$p['suffix']);
        }

        // Unrecognised format → a clean slug of whatever we were given.
        return strtolower(preg_replace('/[^A-Za-z0-9]/', '', (string) $flightNumber));
    }

    /**
     * The flight code to SHOW the driver/office — the clean IATA form ("U2542"),
     * which is exactly what the Flightradar24 and Google links resolve to. ETO
     * feeds us the ICAO callsign ("EZY542"); showing that while the tracker needs
     * "U2542" was the source of endless confusion, so we display the IATA code to
     * match the link. Falls back to the raw stored value if we can't parse it.
     */
    public function flightDisplayCode(): ?string
    {
        $raw = $this->displayFlightNumber();
        if ($raw === null) {
            return null;
        }

        $clean = self::cleanFlightCode($raw);

        return $clean !== '' ? $clean : $raw;
    }

    /** Google live flight-status search (shows the status card) for a flight number. */
    public static function flightSearchLink(?string $flightNumber): ?string
    {
        // Use the clean code ("QR27") where we can recognise it, so Google gets a
        // tidy query instead of "QR027(QATARAIRWAYS)".
        $fn = self::cleanFlightCode($flightNumber)
            ?: strtoupper(preg_replace('/\s+/', '', (string) $flightNumber));

        return $fn !== '' ? 'https://www.google.com/search?q='.rawurlencode('flight '.$fn.' status') : null;
    }

    public function flightRadarUrl(): ?string
    {
        // A codeshare (DL5980 sold by Delta, flown by Virgin as VS128) is filed under
        // the airline that FLIES it, so open that one (cet:resolve-codeshares).
        return self::flightRadarLink($this->operatingFlight() ?? $this->displayFlightNumber());
    }

    /**
     * The flight that actually operates this booking's codeshare number ("VS128"
     * for DL5980), found by cet:resolve-codeshares — null when it isn't a codeshare,
     * hasn't been looked up yet, or the flight number has changed since.
     */
    public function operatingFlight(): ?string
    {
        $c = $this->meta['codeshare'] ?? null;
        $fn = self::cleanFlightCode($this->displayFlightNumber());

        return is_array($c) && $fn !== '' && ($c['for'] ?? null) === $fn && ! empty($c['operating'])
            ? (string) $c['operating'] : null;
    }

    /** Store the result of a codeshare lookup for the current flight number. */
    public function recordCodeshare(?string $operating): void
    {
        $fn = self::cleanFlightCode($this->displayFlightNumber());
        if ($fn === '') {
            return;
        }
        $op = $operating ? self::cleanFlightCode($operating) : '';
        $this->forceFill(['meta' => array_merge($this->meta ?? [], ['codeshare' => [
            'for' => $fn,
            'operating' => $op !== '' && $op !== $fn ? $op : null,
            'at' => now()->toIso8601String(),
        ]])])->save();
    }

    public function flightSearchUrl(): ?string
    {
        return self::flightSearchLink($this->displayFlightNumber());
    }

    /**
     * The name to display for this job — the LEAD PASSENGER (who's travelling)
     * from meta['lead_name'] where set, else the customer/booker on the booking.
     * Keeps the dispatch board and calendar showing the same person.
     */
    public function displayName(): string
    {
        return $this->passengerNotBooker($this->resolveDisplayName());
    }

    private function resolveDisplayName(): string
    {
        // A name the office typed on Edit booking always wins (BookingService::updateFromForm).
        if (filled($this->meta['name_override'] ?? null)) {
            return (string) $this->meta['name_override'];
        }
        // THE OFFICE IS THE BOSS: a manually-edited customer name overrides the
        // stored lead_name (which comes from import). Without this, renaming a
        // booking updated the customer record — and the admin page — but the
        // driver link kept showing the old imported lead_name.
        // Booked for someone else: the PASSENGER is who the driver meets, never the booker.
        // (Edit booking saves the booker as the customer name, which used to win here and
        // put "Claire Green" on the driver's job instead of her passenger — 23 Nov 2026.)
        if (filled($this->meta['booked_by'] ?? null) && filled($this->meta['lead_name'] ?? null)
            && self::normaliseName($this->meta['booked_by']) !== self::normaliseName($this->meta['lead_name'])) {
            return (string) $this->meta['lead_name'];
        }
        if ($this->fieldEdited('customer_name') && filled($this->customer?->name)) {
            return $this->customer->name;
        }

        return $this->meta['lead_name'] ?? $this->customer?->name ?? 'Customer';
    }

    /**
     * The BOOKER — the person who placed the booking and pays, as opposed to the
     * lead passenger who travels. Used for invoice "Bill to" (whoever paid gets
     * billed). Prefers an explicit stored booker — meta['booked_by'] (widget, when
     * a booking is made for someone else) or meta['booker_name'] (the ETO email
     * ingest, which puts the lead passenger on the customer record and keeps the
     * booker here) — else the customer on the booking (who IS the booker on a
     * normal booking). The lead passenger still shows as "Attn:" on the invoice
     * when they differ.
     */
    public function bookerName(): string
    {
        $booker = $this->storedBookerName();
        if ($booker !== '') {
            return $booker;
        }

        return $this->customer?->name ?? 'Customer';
    }

    /**
     * Swap a person's name in this booking's STORED name fields (lead passenger and
     * booker) wherever they hold $old — so a renamed customer stops showing their
     * old name on invoices and the driver sheet. Names that belong to someone else
     * (a different passenger or booker) are left alone. Returns true if changed.
     */
    public function replaceStoredName(string $old, string $new): bool
    {
        $old = trim($old);
        $new = trim($new);
        if ($old === '' || $new === '' || strcasecmp($old, $new) === 0) {
            return false;
        }

        $meta = $this->meta ?? [];
        $changed = false;
        foreach (['lead_name', 'booked_by', 'booker_name'] as $key) {
            if (isset($meta[$key]) && strcasecmp(trim((string) $meta[$key]), $old) === 0) {
                $meta[$key] = $new;
                $changed = true;
            }
        }
        if ($changed) {
            $this->meta = $meta;
        }

        return $changed;
    }

    /** The explicitly stored booker name (widget or ETO ingest), or '' if none. */
    private function storedBookerName(): string
    {
        return trim((string) ($this->meta['booked_by'] ?? $this->meta['booker_name'] ?? ''));
    }

    /** True when the booker is a DIFFERENT person from the booking's customer record. */
    public function hasDistinctBooker(): bool
    {
        $booker = $this->storedBookerName();

        return $booker !== '' && strcasecmp($booker, (string) ($this->customer?->name ?? '')) !== 0;
    }

    /**
     * The booker's email for the invoice. When the booker is a distinct person
     * (e.g. an ETO "Customer" who booked for a different passenger) we use the
     * booker's own email where captured, and never fall back to the passenger's.
     * On a normal booking the customer IS the booker, so their email is used.
     */
    public function bookerEmail(): ?string
    {
        if ($this->hasDistinctBooker()) {
            $e = trim((string) ($this->meta['booker_email'] ?? ''));

            return $e !== '' ? $e : null;
        }

        return $this->customer?->email;
    }

    /** The booker's phone for the invoice — see bookerEmail() for the distinct-booker rule. */
    public function bookerPhone(): ?string
    {
        if ($this->hasDistinctBooker()) {
            $p = trim((string) ($this->meta['booker_phone'] ?? ''));

            return $p !== '' ? $p : null;
        }

        return $this->customerContactNumber();
    }

    /**
     * Bill two (or more) separate bookings on ONE invoice — e.g. an outbound and a
     * return that came in as separate jobs, or several jobs for the same client.
     * Stored reciprocally in meta['invoice_with'] so viewing either one shows the
     * combined invoice. This is invoice-only: it does NOT touch rotation, the
     * return-leg logic or the calendar (unlike linked_booking_id).
     */
    public function addToInvoiceGroup(self $other): void
    {
        if ($other->id === $this->id) {
            return;
        }
        $this->setInvoiceWith(collect($this->invoiceWithIds())->push($other->id));
        $other->setInvoiceWith(collect($other->invoiceWithIds())->push($this->id));
    }

    /** Remove a booking from this one's combined invoice (both directions). */
    public function removeFromInvoiceGroup(self $other): void
    {
        $this->setInvoiceWith(collect($this->invoiceWithIds())->reject(fn ($id) => $id === $other->id));
        $other->setInvoiceWith(collect($other->invoiceWithIds())->reject(fn ($id) => $id === $this->id));
    }

    /** @return array<int, int> */
    private function invoiceWithIds(): array
    {
        return collect((array) ($this->meta['invoice_with'] ?? []))
            ->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
    }

    private function setInvoiceWith(\Illuminate\Support\Collection $ids): void
    {
        $clean = $ids->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
        $meta = $this->meta ?? [];
        if ($clean === []) {
            unset($meta['invoice_with']);
        } else {
            $meta['invoice_with'] = $clean;
        }
        $this->forceFill(['meta' => $meta])->save();
    }

    /**
     * Every booking that belongs on this one's invoice, pickup order: this booking,
     * its linked return leg, and any bookings manually combined with it (and theirs),
     * de-duplicated. One level of expansion is enough because the grouping is stored
     * reciprocally.
     *
     * @return \Illuminate\Support\Collection<int, self>
     */
    /**
     * The LIVE legs of this trip: the invoice group without cancelled / no-show
     * legs. A customer who cancels the return mustn't be charged for it by the
     * trip pay link, or see it in the trip total.
     */
    /**
     * How much is still owed by CARD on a live job (directors, 4 Dec 2026: "unpaid
     * bookings need a big marker so they aren't done without payment", e.g. Matt Carr).
     * Null when nothing is owed, or the money isn't collected up front: cash (the driver
     * collects), account (invoiced monthly), no price yet, or the job is finished.
     */
    public function unpaidCardAmount(): ?float
    {
        if ($this->status->isTerminal() || $this->amountPayable() === null) {
            return null;
        }
        // A cover job: the passenger paid the other company; THAT company owes us, on
        // the cover invoice. Never "NOT PAID, don't carry out" (5 Dec 2026, Silverline).
        if ($this->isCoverJob()) {
            return null;
        }
        $method = $this->payment_method?->value ?? (string) $this->payment_method;
        if (in_array($method, ['cash', 'account'], true)) {
            return null;
        }
        $due = round((float) ($this->transactionsAmountDue() ?? 0), 2);
        if ($due <= 0.009) {
            return null;
        }

        return $due;
    }

    /**
     * A home/street pickup with no postcode anywhere (directors, 3 Dec 2026): the
     * website no longer blocks on it, so the office asks for it afterwards.
     */
    public function pickupPostcodeMissing(): bool
    {
        $addr = (string) $this->pickup_address;
        if ($addr === '' || filled($this->pickup_postcode) || \App\Services\GeocodingService::postcodeIn($addr)) {
            return false;
        }

        return ! \App\Support\AirportMatcher::isAirport($addr);
    }

    /**
     * What the customer still owes for the WHOLE trip, leg by leg — exactly what the
     * customer pay link (widget.pay) charges (directors, 2 Dec 2026: "show me the full
     * price so I can request the full amount").
     *
     * @return array{total: float, legs: array<int, array{ref: string, return: bool, due: float}>}
     */
    public function tripAmountDue(): array
    {
        $legs = $this->tripBookings();
        $legs = $legs->isNotEmpty() ? $legs : collect([$this]);
        $rows = $legs->filter(fn (self $b) => $b->payment_status !== 'refunded'
            && (! $b->fareIsPaid() || ($b->transactionsAmountDue() ?? 0) > 0.009))
            ->map(fn (self $b) => ['ref' => $b->external_reference ?: $b->reference, 'return' => (bool) $b->is_return_leg,
                'due' => round((float) ($b->transactionsAmountDue() ?? $b->amountPayable() ?? 0), 2)])
            ->filter(fn ($r) => $r['due'] > 0.009)->values()->all();

        return ['total' => round(array_sum(array_column($rows, 'due')), 2), 'legs' => $rows];
    }

    public function tripBookings(): \Illuminate\Support\Collection
    {
        return $this->invoiceGroupBookings()
            ->reject(fn (self $b) => in_array($b->status, [BookingStatus::Cancelled, BookingStatus::NoShow], true))
            ->values();
    }

    public function invoiceGroupBookings(): \Illuminate\Support\Collection
    {
        $ids = collect([$this->id]);
        if ($this->linked_booking_id) {
            $ids->push($this->linked_booking_id);
        }
        $ids = $ids->merge($this->invoiceWithIds());

        // Expand once via the members we found, so grouping reaches across the set.
        $members = self::whereIn('id', $ids->unique()->all())->get();
        foreach ($members as $b) {
            if ($b->linked_booking_id) {
                $ids->push($b->linked_booking_id);
            }
            $ids = $ids->merge($b->invoiceWithIds());
        }

        return self::whereIn('id', $ids->unique()->values()->all())
            ->with(['customer', 'vehicleType'])
            ->get()
            ->sortBy(fn (self $b) => $b->pickup_at?->getTimestamp() ?? 0)
            ->values();
    }

    /**
     * Suitcase + hand-luggage counts, resolved from the most reliable source in
     * turn: the discrete meta counts (new bookings + the form), then the
     * descriptive "N Suitcases + N Hand Luggage" text that built the calendar
     * event — so a booking made before the counts were stored still shows the
     * exact split that's on its calendar. Returns [null, null] when unknown.
     *
     * @return array{0:?int,1:?int}
     */
    public function luggageCounts(): array
    {
        $suitcases = $this->meta['suitcases'] ?? null;
        $hand = $this->meta['hand_luggage'] ?? null;
        if ($suitcases !== null || $hand !== null) {
            return [(int) $suitcases, (int) $hand];
        }

        // Fall back to the descriptive luggage text mirrored onto the calendar,
        // e.g. "2 Suitcases + 1 Hand Luggage".
        $text = (string) ($this->meta['luggage_text'] ?? '');
        if ($text !== '' && strcasecmp(trim($text), 'None') !== 0) {
            preg_match('/(\d+)\s*suitcase/i', $text, $s);
            preg_match('/(\d+)\s*hand/i', $text, $h);
            if ($s || $h) {
                return [(int) ($s[1] ?? 0), (int) ($h[1] ?? 0)];
            }
        }

        return [null, null];
    }

    /**
     * The calendar's own Luggage line (e.g. "2 Suitcases and 2 Hand Luggage"),
     * or null when there's no event or it reads as "None". The source of truth.
     */
    private function calendarLuggageLine(): ?string
    {
        $cal = trim((string) $this->calendarEvent?->descriptionValue('Luggage'));

        return ($cal !== '' && strcasecmp($cal, 'None') !== 0) ? $cal : null;
    }

    /**
     * Has the office actually entered luggage of its own (a non-zero count)?
     * A calendar-sourced booking has 0/0 stored, so this stays false — which
     * lets the calendar keep winning even after the booking is edited for some
     * OTHER reason (e.g. allocating a driver). Only a real luggage entry (or a
     * genuine total) counts. Stops an edit silently blanking luggage to "0 · 0".
     */
    private function ownLuggageEntered(): bool
    {
        [$suitcases, $hand] = $this->luggageCounts();
        if (($suitcases !== null || $hand !== null) && ((int) $suitcases + (int) $hand) > 0) {
            return true;
        }

        return (int) $this->luggage > 0;
    }

    /** True when the calendar's Luggage line should win for display right now. */
    private function calendarLuggageWins(): bool
    {
        // The office changing the luggage on the edit form always wins — including
        // setting it to 0 (9 Nov 2026: "0 cabin bags" kept reverting to the calendar's
        // "1 Hand Luggage"). An edit that leaves luggage alone never marks it edited
        // (the form pre-fills the shown counts), so it still can't blank it.
        if ($this->calendarLuggageLine() === null) {
            return false;
        }
        $edited = $this->meta['edited_fields'] ?? null;
        if (is_array($edited)) {
            return ! in_array('luggage', $edited, true);
        }

        // Older edits (no per-field record): only real luggage the office entered wins.
        return ! ($this->manuallyEdited() && $this->ownLuggageEntered());
    }

    /**
     * Suitcase / hand-luggage counts to SHOW (and to pre-fill the edit form
     * with), parsed from the calendar's Luggage line when that's the winning
     * source, else the booking's own counts. Ensures editing a calendar-sourced
     * booking pre-fills the real luggage instead of 0 — so an edit never blanks
     * it. Returns [suitcases, hand].
     *
     * @return array{0:int,1:int}
     */
    public function displayLuggageCounts(): array
    {
        if ($this->calendarLuggageWins()) {
            $line = (string) $this->calendarLuggageLine();
            preg_match('/(\d+)\s*suitcase/i', $line, $s);
            preg_match('/(\d+)\s*hand/i', $line, $h);
            if ($s || $h) {
                return [(int) ($s[1] ?? 0), (int) ($h[1] ?? 0)];
            }
        }

        [$suitcases, $hand] = $this->luggageCounts();

        return [(int) $suitcases, (int) $hand];
    }

    public function displaySuitcases(): int
    {
        return $this->displayLuggageCounts()[0];
    }

    public function displayHandLuggage(): int
    {
        return $this->displayLuggageCounts()[1];
    }

    /**
     * Luggage shown as a suitcases + hand-luggage breakdown, e.g.
     * "2 suitcases · 1 hand luggage" — both counts matter to the driver and the
     * vehicle choice. Falls back to the combined "N bags" total only when no
     * breakdown is known anywhere.
     */
    public function luggageBreakdown(): string
    {
        // The calendar is the source of truth — mirror its Luggage line verbatim.
        // It only yields to the booking's own counts when the office has manually
        // edited the booking AND actually entered luggage of its own; a blank
        // 0/0 (a calendar-sourced booking never captured counts) never overrides
        // the calendar, so an unrelated edit can't blank the luggage.
        if ($this->calendarLuggageWins()) {
            return $this->calendarLuggageLine();
        }

        [$suitcases, $hand] = $this->luggageCounts();

        if ($suitcases !== null || $hand !== null) {
            $suitcases = (int) $suitcases;
            $hand = (int) $hand;

            return $suitcases.' suitcase'.($suitcases === 1 ? '' : 's')
                .' · '.$hand.' hand luggage';
        }

        $total = (int) $this->luggage;

        return $total > 0 ? $total.' bag'.($total === 1 ? '' : 's') : 'No luggage';
    }

    /** Compact luggage for the bookings table, e.g. "2 case · 1 hand" or "—". */
    public function luggageShort(): string
    {
        // Same rule as luggageBreakdown: the calendar wins unless the office has
        // manually edited the booking AND entered luggage of its own.
        if ($this->calendarLuggageWins()) {
            return $this->calendarLuggageLine();
        }

        [$suitcases, $hand] = $this->luggageCounts();

        if ($suitcases !== null || $hand !== null) {
            $suitcases = (int) $suitcases;
            $hand = (int) $hand;

            return $suitcases.' case'.($suitcases === 1 ? '' : 's').' · '.$hand.' hand';
        }

        $total = (int) $this->luggage;

        return $total > 0 ? $total.' bag'.($total === 1 ? '' : 's') : '—';
    }

    /**
     * The passenger count to show — the calendar is the source of truth, so its
     * "Passengers" line wins where there's a linked event, falling back to the
     * booking's own column. Keeps the booking page from disagreeing with the
     * calendar details shown right below it.
     */
    public function passengerCount(): ?int
    {
        $own = $this->passengers !== null ? (int) $this->passengers : null;
        $cal = null;
        $fromCalendar = $this->calendarEvent?->descriptionValue('Passengers');
        if ($fromCalendar !== null && preg_match('/\d+/', $fromCalendar, $m)) {
            $cal = (int) $m[0];
        }

        // The calendar wins unless the office actually changed the passenger
        // count — so a stored default (1) can't hide the calendar's real figure.
        return $this->fieldEdited('passengers') ? ($own ?? $cal) : ($cal ?? $own);
    }

    /**
     * A single field mirrored from the calendar description (the operator's
     * source of truth), or null when there's no linked event or no such line.
     * Underpins the display accessors below so every field on the booking page
     * agrees with the "Full details (from the calendar)" block beneath it.
     */
    public function calendarField(string $label): ?string
    {
        return $this->calendarEvent?->descriptionValue($label);
    }

    /**
     * Has the office manually edited this booking in the app? Set by
     * BookingService::updateFromForm. When true the operator's edited values win
     * over the calendar in the display accessors — otherwise the calendar (the
     * source of truth for un-touched imports) wins. This is what makes an edit
     * actually show: without it, a booking that came from the calendar always
     * displayed the calendar value and the edit looked like it did nothing.
     */
    public function manuallyEdited(): bool
    {
        return ! empty($this->meta['manually_edited_at']);
    }

    /**
     * Has a PERSON set this booking's status in the app (office or driver)? Set by
     * BookingStatusService on every in-app transition. When true, the automated
     * ETO email ingestion must not silently override the status — the office's
     * decision (e.g. un-cancelling a job) wins and sticks.
     */
    public function statusManuallyLocked(): bool
    {
        return ! empty($this->meta['status_locked_at']);
    }

    /**
     * Did the office actually change THIS field when it edited the booking?
     *
     * The calendar is the source of truth, so a field only stops mirroring the
     * calendar when the operator genuinely changed it — recorded per-field in
     * meta['edited_fields'] by BookingService::updateFromForm. This is what makes
     * "every field matches the calendar" true: an edit to one field (say the
     * drop-off) never blanks or sta-les any OTHER field.
     *
     * Legacy edits (marked before per-field tracking existed — a
     * manually_edited_at with no edited_fields list) keep the old whole-booking
     * behaviour so an existing edit is never silently lost; re-saving the booking
     * upgrades it to per-field.
     */
    public function fieldEdited(?string $field): bool
    {
        $edited = $this->meta['edited_fields'] ?? null;
        if (is_array($edited)) {
            return $field !== null && in_array($field, $edited, true);
        }

        return $this->manuallyEdited();
    }

    /**
     * THE OFFICE IS THE BOSS. A value a person sets in Command Centre is FINAL:
     * no automatic source (ETO email re-ingest, CSV import, calendar sync,
     * flight monitor) may ever silently overwrite it. This maps each editable
     * field to the booking column(s) and/or meta key(s) it owns, so every
     * background writer can enforce the same rule from ONE place.
     */
    public const OFFICE_OWNED_FIELDS = [
        'pickup_at' => ['columns' => ['pickup_at']],
        'pickup_address' => ['columns' => ['pickup_address']],
        'destination_address' => ['columns' => ['destination_address']],
        'flight_number' => ['columns' => ['flight_number']],
        'passengers' => ['columns' => ['passengers']],
        'vehicle_type' => ['columns' => ['vehicle_type_id']],
        'customer_name' => ['columns' => ['customer_id']],
        'luggage' => ['columns' => ['luggage'], 'meta' => ['suitcases', 'hand_luggage', 'luggage_text']],
        'child_seats' => ['meta' => ['child_seats', 'infant_seats', 'booster_seats', 'child_seat']],
        // Added Oct 2026 — these were reverting after an edit because no background
        // writer was protecting them. The office is the boss: once changed, they win.
        'airport' => ['columns' => ['airport_id']],
        'payment_method' => ['columns' => ['payment_method']],
        'price' => ['columns' => ['quoted_price', 'final_price']],
        'special_requests' => ['columns' => ['special_requests']],
        'driver_notes' => ['meta' => ['driver_notes']],
    ];

    /**
     * Strip office-edited fields out of an AUTOMATIC update so a person's edit in
     * the app is never reverted by a background source. Pass the [column => value]
     * array the automatic source wants to write (its 'meta' entry is filtered
     * per-key too, keeping the office's own value); get back only what it may
     * still write. EVERY non-office writer must run its update through this.
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    /**
     * Mark a field as office-owned so a background ETO re-ingest never overwrites
     * it (see applyOfficeEdits / OFFICE_OWNED_FIELDS). Used when the office re-files
     * a booking under the right customer, so the fix sticks.
     */
    public function markFieldEdited(string $field): void
    {
        $meta = $this->meta ?? [];
        $edited = array_values(array_unique(array_merge((array) ($meta['edited_fields'] ?? []), [$field])));
        $meta['edited_fields'] = $edited;
        $meta['manually_edited_at'] = now()->toDateTimeString();
        $this->forceFill(['meta' => $meta])->save();
    }

    public function applyOfficeEdits(array $fields): array
    {
        $existingMeta = $this->meta ?? [];
        foreach (self::OFFICE_OWNED_FIELDS as $editedKey => $owns) {
            if (! $this->fieldEdited($editedKey)) {
                continue;
            }
            foreach ($owns['columns'] ?? [] as $column) {
                unset($fields[$column]);
            }
            if (isset($fields['meta']) && is_array($fields['meta'])) {
                foreach ($owns['meta'] ?? [] as $metaKey) {
                    if (array_key_exists($metaKey, $existingMeta)) {
                        $fields['meta'][$metaKey] = $existingMeta[$metaKey]; // office value wins
                    } else {
                        unset($fields['meta'][$metaKey]);
                    }
                }
            }
        }

        return $fields;
    }

    /**
     * Choose which source to display for one field. THE COMMAND CENTRE IS THE
     * SOURCE OF TRUTH: the booking's own value always wins, and the calendar is
     * only a fallback that fills a genuine blank. (It used to be the other way
     * round — the calendar won unless a field had been explicitly edited — but the
     * Command Centre is now the control tower, so the app leads and the calendar
     * merely mirrors it.) Empty strings and the "Unknown" placeholder count as
     * blank, so a calendar value still fills in where the app truly has nothing.
     */
    private function editable(?string $calendar, ?string $own, ?string $field = null): ?string
    {
        $blank = fn ($v) => $v === null || trim((string) $v) === '' || strcasecmp(trim((string) $v), 'Unknown') === 0;

        return $blank($own) ? ($blank($calendar) ? null : $calendar) : $own;
    }

    /** Pickup address — a manual edit wins, else the calendar, else our own. */
    public function displayPickupAddress(): ?string
    {
        return $this->editable($this->calendarField('Pickup Location'), $this->pickup_address, 'pickup_address');
    }

    /**
     * The address as the DRIVER sees it: the display address plus its UK postcode
     * when the text has none ("19 High View, Sheffield, UK" → "…, S2 3AB"), so the
     * driver can confirm the right street. Looked up from Google once (cached);
     * airports and hourly "as directed" are left as they are. Display only —
     * never written back to the booking or the calendar.
     */
    public function driverAddress(string $which = 'pickup'): ?string
    {
        $addr = $which === 'dropoff' ? $this->displayDropoffAddress() : $this->displayPickupAddress();
        $addr = trim((string) $addr);
        if ($addr === '' || \App\Services\GeocodingService::postcodeIn($addr)
            || \App\Support\AirportMatcher::isAirport($addr) || stripos($addr, 'as directed') !== false) {
            return $addr !== '' ? $addr : null;
        }
        $pc = app(\App\Services\GeocodingService::class)->postcode($addr);

        return $pc ? $addr.', '.$pc : $addr;
    }

    /** Drop-off address — a manual edit wins, else the calendar, else our own. */
    public function displayDropoffAddress(): ?string
    {
        return $this->editable($this->calendarField('Drop-off Location'), $this->destination_address, 'destination_address');
    }

    /** Flight number — a manual edit wins, else the calendar, else our own. */
    public function displayFlightNumber(): ?string
    {
        // The flight was deliberately moved off this leg (a web return's arrival flight
        // belongs on the airport pickup) — don't fall back to the stale calendar block.
        if (! empty($this->meta['flight_cleared']) && blank($this->flight_number)) {
            return null;
        }
        $flight = $this->editable($this->calendarField('Flight Number'), $this->flight_number, 'flight_number');

        // The builder prints "N/A" where there's no flight — treat that as none.
        return ($flight && strcasecmp(trim($flight), 'N/A') !== 0) ? $flight : null;
    }

    /** Vehicle type name — a manual edit wins, else the calendar, else our own. */
    public function displayVehicleType(): ?string
    {
        return $this->editable($this->calendarField('Vehicle Type'), $this->vehicleType?->name, 'vehicle_type');
    }

    /**
     * The name to show for this booking — the booking's OWN lead passenger first,
     * so a booking that happens to be filed under a shared/wrong customer record
     * never shows that record's name (e.g. "Neil" leaking onto Huzayfa's job). An
     * explicit office edit to the name still wins. Falls back to the calendar's
     * Customer Name, then the linked record. Mirrors displayName() so every screen
     * agrees. Null only when nothing is known.
     */
    public function displayCustomerName(): ?string
    {
        $name = $this->resolveDisplayCustomerName();

        return $name === null ? null : $this->passengerNotBooker($name);
    }

    /** Lower-case, single-spaced, for comparing names typed slightly differently. */
    public static function normaliseName(?string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $name)));
    }

    /**
     * The people known to have BOOKED this job for someone else (meta booked_by /
     * booker_name, or "Booked by X" in the calendar notes). Normalised.
     */
    public function knownBookerNames(): array
    {
        $names = [$this->meta['booked_by'] ?? null, $this->meta['booker_name'] ?? null];
        if (preg_match('/booked\s+by[:\s]+([^\n,(*]+)/i', (string) $this->calendarEvent?->description, $m)) {
            $names[] = $m[1];
        }

        return array_values(array_filter(array_unique(array_map([self::class, 'normaliseName'], $names))));
    }

    /**
     * Booked for someone else: the driver meets the PASSENGER, never the booker. If the
     * resolved name is the booker (e.g. Edit booking saved the booker's name as an
     * override, or the contact form re-saved it as lead_name) and a different passenger
     * is known (lead_name, else the calendar's Customer Name), show the passenger.
     * CET-B3411F, 23 Nov 2026: My Jobs showed "Claire Green" instead of her passenger.
     */
    public function passengerNotBooker(string $name): string
    {
        $bookers = $this->knownBookerNames();
        if ($bookers === [] || ! in_array(self::normaliseName($name), $bookers, true)) {
            return $name;
        }
        foreach ([$this->meta['lead_name'] ?? null, $this->calendarField('Customer Name')] as $candidate) {
            if (filled($candidate) && ! in_array(self::normaliseName($candidate), $bookers, true)) {
                return trim((string) $candidate);
            }
        }

        return $name;
    }

    private function resolveDisplayCustomerName(): ?string
    {
        if (filled($this->meta['name_override'] ?? null)) {
            return (string) $this->meta['name_override'];
        }
        // Booked for someone else: the PASSENGER is who the driver meets, never the booker.
        // (Edit booking saves the booker as the customer name, which used to win here and
        // put "Claire Green" on the driver's job instead of her passenger — 23 Nov 2026.)
        if (filled($this->meta['booked_by'] ?? null) && filled($this->meta['lead_name'] ?? null)
            && self::normaliseName($this->meta['booked_by']) !== self::normaliseName($this->meta['lead_name'])) {
            return (string) $this->meta['lead_name'];
        }
        if ($this->fieldEdited('customer_name') && filled($this->customer?->name)) {
            return $this->customer->name;
        }

        return ($this->meta['lead_name'] ?? null)
            ?: $this->editable($this->calendarField('Customer Name'), $this->customer?->name, 'customer_name');
    }

    /** Contact number — the calendar's "Contact No" wins, else the customer's. */
    public function displayContact(): ?string
    {
        // A per-booking office override wins (e.g. set from a number found in the
        // notes) — then the calendar's Contact No, then the customer record.
        return ($this->meta['contact_override'] ?? null)
            ?: ($this->calendarField('Contact No') ?: $this->customer?->phone);
    }

    /**
     * The number to actually MESSAGE the customer on for THIS booking.
     *
     * This is deliberately the booking's OWN contact — the calendar "Contact No",
     * which is the number shown on the booking page — falling back to the linked
     * customer record's phone only when the booking carries no contact of its own.
     *
     * Why: a customer record can be shared across bookings (matched by email or
     * phone on import), so its stored phone may belong to a different/earlier
     * booker. Sending to it would text the WRONG person. Routing every customer
     * message through this method guarantees the reminder/confirmation goes to the
     * exact number the operator sees on the booking — never a stale merged number.
     */
    public function customerContactNumber(): ?string
    {
        return $this->displayContact();
    }

    /* ---- Per-leg masking for shared / multi-pickup jobs --------------------
     * A shared car can pick up more than one PARTY (different people, different
     * numbers) on the way. Each extra pickup is a via stop that carries its own
     * ADMIN-ONLY contact in meta['stop_contacts'][<via index>] = ['name'=>…,
     * 'phone'=>…]. These numbers are NEVER shown to a (non-admin) driver — they
     * exist only so masking can follow the journey: the party being collected is
     * live, and once they're aboard their number drops and the next pickup's goes
     * live. An ordinary single-customer job has no stop_contacts and behaves
     * exactly as before. */

    /**
     * Pickup parties in journey order. Index 0 is the lead (the booking's own
     * customer + contact); each later entry is a via stop that has its own
     * person. Numbers are admin-only.
     *
     * @return array<int, array{name: ?string, phone: ?string, stop: ?int}>
     */
    public function pickupParties(): array
    {
        $parties = [[
            'name' => $this->displayCustomerName(),
            'phone' => $this->leadContactNumber(),
            'stop' => null, // the lead pickup (pickup_address)
        ]];

        $contacts = (array) ($this->meta['stop_contacts'] ?? []);
        foreach (array_keys($this->viaStops()) as $i) {
            $phone = $contacts[$i]['phone'] ?? null;
            if (blank($phone)) {
                continue; // a plain waypoint, not a separate customer
            }
            $parties[] = [
                'name' => $contacts[$i]['name'] ?? null,
                'phone' => $phone,
                'stop' => $i,
            ];
        }

        return $parties;
    }

    /** More than one pickup PARTY (each a different person with their own number). */
    public function hasMultiplePickupParties(): bool
    {
        return count($this->pickupParties()) > 1;
    }

    /**
     * The name(s) to print on the meet & greet name board, in priority order:
     *   1. An explicit office instruction in the notes — a line starting
     *      "Board:", "Sign:", "Signboard:" or "Name board:" is used verbatim
     *      (split into one line per name on commas / & / "and").
     *   2. Every named pickup party on a shared multi-pickup job.
     *   3. The lead passenger's name.
     *
     * @return array<int, string>
     */
    public function signboardNames(): array
    {
        // 1) Explicit office instruction in the notes.
        $notes = trim(((string) ($this->special_requests ?? ''))."\n".((string) $this->driverNotes()));
        if ($notes !== '' && preg_match('/(?:^|\n)\s*(?:sign\s*board|name\s*board|board|sign)\s*[:\-]\s*(.+)/i', $notes, $m)) {
            $names = $this->splitSignboardNames($m[1]);
            if ($names) {
                return $names;
            }
        }

        // 2) Prose in the notes that asks us to display name(s) — pull the names out
        //    ("... please display all their names at collection", "show James Carter").
        if ($notes !== '' && ($prose = $this->proseSignboardNames($notes))) {
            return $prose;
        }

        // 3) Every named pickup party on a shared multi-pickup job.
        if ($this->hasMultiplePickupParties()) {
            $names = array_values(array_filter(array_map(
                fn ($p) => trim((string) ($p['name'] ?? '')),
                $this->pickupParties(),
            )));
            if (count($names) > 1) {
                return $names;
            }
        }

        // 3) The lead passenger.
        return array_values(array_filter([trim((string) $this->displayName())]));
    }

    /** Split an office board instruction ("Smith, Jones & Lee") into names. */
    private function splitSignboardNames(string $raw): array
    {
        $raw = trim(rtrim(trim($raw), '.'));
        $parts = preg_split('/\s*(?:,|&|\/|\band\b|\n)\s*/i', $raw) ?: [];

        return array_values(array_filter(array_map('trim', $parts)));
    }

    /**
     * Best-effort: when the notes ASK us to display name(s) but without the "Board:"
     * prefix ("please display all their names at collection", "show James Carter"),
     * pull the person names out of the prose. Only runs when a display/board/sign
     * intent is present, so ordinary notes don't put stray text on the board.
     *
     * @return array<int, string>
     */
    private function proseSignboardNames(string $notes): array
    {
        // Must read like a request to display a name / hold a sign.
        $intent = preg_match('/\b(?:display|show|hold(?:ing)?|put)\b[^.\n]*\bnames?\b/i', $notes)
            || preg_match('/\bnames?\b[^.\n]*\b(?:board|sign|collection|arrivals?)\b/i', $notes)
            || preg_match('/\b(?:name\s*board|sign\s*board)\b/i', $notes);
        if (! $intent) {
            return [];
        }

        // Capitalised "First Last" (optionally a middle name) sequences.
        if (! preg_match_all('/\b([A-Z][a-z]+(?:\s+[A-Z][a-z]+){1,2})\b/', $notes, $mm)) {
            return [];
        }

        // Drop capitalised phrases that clearly aren't a passenger's name.
        $stop = ['airport', 'terminal', 'arrival', 'arrivals', 'collection', 'please', 'meet',
            'greet', 'flight', 'gate', 'display', 'names', 'name', 'board', 'sign', 'central',
            'executive', 'transfers', 'manchester', 'sheffield', 'leeds', 'birmingham', 'london'];
        $names = [];
        foreach ($mm[1] as $cand) {
            $cand = trim($cand);
            $words = preg_split('/\s+/', mb_strtolower($cand));
            if (array_intersect($words, $stop)) {
                continue;
            }
            $names[$cand] = true; // de-dupe, keep order
        }

        return array_slice(array_keys($names), 0, 6);
    }

    /**
     * The party NAME set for a via stop (admin-entered) — so the driver's screen
     * can show WHO they're collecting at each stop. Name only; the number is never
     * exposed to the driver.
     */
    public function stopContactName(int $i): ?string
    {
        $name = $this->meta['stop_contacts'][$i]['name'] ?? null;

        return is_string($name) && trim($name) !== '' ? trim($name) : null;
    }

    /** True once the lead passenger (the first pickup) is aboard. */
    public function leadPickupCollected(): bool
    {
        return in_array($this->status, [BookingStatus::Collected, BookingStatus::Complete], true);
    }

    /**
     * Index (into pickupParties()) of the party the driver is currently heading
     * to / should be able to reach: the first one not yet collected, in order.
     * Once everyone's aboard it stays on the last party (harmless — they're in
     * the car with the driver already).
     */
    public function activePickupIndex(): int
    {
        $parties = $this->pickupParties();
        foreach ($parties as $idx => $party) {
            $collected = $party['stop'] === null
                ? $this->leadPickupCollected()
                : ($this->stopPickedUpAt($party['stop']) !== null);
            if (! $collected) {
                return $idx;
            }
        }

        return max(0, count($parties) - 1);
    }

    /**
     * The number masking should bridge the driver to RIGHT NOW. For an ordinary
     * single-customer job this is just the customer's number (unchanged); for a
     * multi-pickup job it follows the journey — a collected passenger's number
     * drops and the next pickup's goes live. Admin-only.
     */
    public function currentCustomerContactNumber(): ?string
    {
        $parties = $this->pickupParties();
        if (count($parties) <= 1) {
            return $this->leadContactNumber();
        }

        return $parties[$this->activePickupIndex()]['phone'] ?? $this->leadContactNumber();
    }

    /**
     * The lead PASSENGER's own mobile, when the office (or the website's "booking for
     * someone else") gave one (directors, 10 Dec 2026: Usha booked for Sai). Admin-only.
     */
    public function leadPhone(): ?string
    {
        $p = trim((string) ($this->meta['lead_phone'] ?? ''));

        return $p !== '' ? $p : null;
    }

    /**
     * Who the DRIVER is connected to on the day (masking): the lead passenger's own
     * mobile when we have one, else the booking's contact. Confirmations, invoices and
     * payment links still go to the booker (customerContactNumber).
     */
    /**
     * Who gets the DRIVER messages (driver details, the live tracking link): the
     * person being met. Booked for someone else, that's the lead passenger's own
     * mobile, not the booker (directors, 17 Dec 2026: Bob Feeser at MAN arrivals,
     * not Steve who booked). Confirmations, invoices and pay links stay with the
     * booker (customerContactNumber).
     */
    /**
     * True when the person the driver's masked line reaches has a US/Canada (+1)
     * number: texts from the UK line never deliver there (Twilio 21612 — Zee → Bob
     * Feeser, 17 Dec 2026), so the driver must RING. Calls do connect.
     */
    public function passengerTextsDontDeliver(): bool
    {
        return str_starts_with((string) \App\Support\Phone::e164($this->currentCustomerContactNumber()), '+1');
    }

    public function driverMessageNumber(): ?string
    {
        return $this->leadPhone() ?: $this->customerContactNumber();
    }

    public function leadContactNumber(): ?string
    {
        return $this->leadPhone() ?: $this->customerContactNumber();
    }

    /** True once every pickup party is aboard (lead + each via-stop pickup). */
    public function pickupsAllCollected(): bool
    {
        foreach ($this->pickupParties() as $party) {
            $done = $party['stop'] === null
                ? $this->leadPickupCollected()
                : ($this->stopPickedUpAt($party['stop']) !== null);
            if (! $done) {
                return false;
            }
        }

        return true;
    }

    /** The current leg's party NAME only — safe to show a driver (no number). */
    public function currentPickupName(): ?string
    {
        $parties = $this->pickupParties();
        if (count($parties) <= 1) {
            return $this->displayCustomerName();
        }

        return $parties[$this->activePickupIndex()]['name'] ?? $this->displayCustomerName();
    }

    /**
     * Data-integrity check: the calendar's "Contact No" for this booking when it
     * DISAGREES with the linked customer record's stored phone — otherwise null.
     *
     * A mismatch means the booking is filed under a customer record carrying a
     * different number (e.g. an old email-merge), so anything that reads the
     * record's phone instead of the booking would reach the wrong person. The
     * calendar is the source of truth, so this returns the calendar number to
     * show/repair to. Null when there's no calendar contact, no record phone, or
     * they already agree.
     */
    public function contactNumberMismatch(): ?string
    {
        // The number messages / masking ACTUALLY use: a per-booking office override
        // wins, otherwise the calendar's Contact No. So once the office sets this
        // booking to the customer's saved number, the warning clears by itself.
        $effective = ($this->meta['contact_override'] ?? null) ?: $this->calendarField('Contact No');
        $record = $this->customer?->phone;
        if (blank($effective) || blank($record)) {
            return null;
        }

        return \App\Support\Phone::wa($effective) !== \App\Support\Phone::wa($record)
            ? $effective
            : null;
    }

    /** Meet & greet note as printed on the calendar, if present. */
    public function displayMeetAndGreet(): ?string
    {
        // Prefer the synced calendar line (the operator's source of truth); fall
        // back to the live flag + board/point so a just-created admin booking
        // still shows meet & greet before any calendar event exists.
        // Never on a leg that doesn't collect from an airport — not even when an
        // older calendar event (written before the arrivals-only fix) carries a
        // "Meet & Greet" line on a drop-off.
        if (! $this->collectsFromAirport()) {
            return null;
        }

        return $this->calendarField('Meet & Greet') ?: $this->meetGreetLabel();
    }

    /**
     * Is this an airport PICK-UP (an arrival) — i.e. the customer is being
     * collected from an airport? Used to add the "text us LANDED" instructions to
     * the booking reminder. Detected from the calendar's Arrival label, the
     * pickup address mentioning an airport, or the linked airport code appearing
     * in the pickup location.
     */
    /**
     * The customer's number for this booking is a NON-UK number — the driver's
     * masked line can't bridge it and they won't find each other on WhatsApp, so
     * these customers must be coordinated through the office.
     */
    public function customerHasForeignNumber(): bool
    {
        return \App\Support\Phone::isForeign($this->customerContactNumber());
    }

    public function isAirportPickup(): bool
    {
        if (str_contains(strtolower((string) ($this->meta['journey_label'] ?? '')), 'arrival')) {
            return true;
        }

        // The shared matcher (not a bare "airport" substring): "Terminal 5,
        // Longford" IS an airport pickup; "15 Airport Road" or "Terminal House"
        // is not — that mislabelled home pickups as an "Arrival".
        $pickup = strtolower((string) $this->displayPickupAddress());
        if ($pickup !== '' && \App\Support\AirportMatcher::isAirport($pickup)) {
            return true;
        }

        $code = strtolower((string) ($this->airport?->code ?? ''));
        if ($code !== '' && $pickup !== ''
            && (str_contains($pickup, '('.$code.')') || preg_match('/\b'.preg_quote($code, '/').'\b/', $pickup))) {
            return true;
        }

        return false;
    }

    /**
     * The airport this job touches (to OR from), as its 3-letter code — for
     * counting how often a driver ran an airport. Prefers the linked airport
     * record; falls back to a "(MAN)" style code in the pickup/drop-off address,
     * validated against the known airport list. This catches calendar-imported
     * and pasted jobs, which never set airport_id. Null when it's not an airport
     * run at all. Each leg of a round trip is its own booking, so an outbound
     * drop-off at MAN and a return pickup from MAN each resolve to MAN and count
     * as two separate jobs.
     */
    public function airportCode(): ?string
    {
        if (filled($this->airport?->code)) {
            return strtoupper($this->airport->code);
        }

        // The canonical matcher: a bracketed "(MAN)" code, an airport name or
        // postcode area, OR a terminal next to a city/locality — e.g. the ETO
        // Heathrow drop-off "Terminal 5, Wallis Road, Longford, Hounslow" → LHR,
        // which the old name-only check missed (no "airport" word), leaving the
        // job mis-classified as FREE ROAM. One matcher keeps the title, job-type,
        // rotation grouping and this method all in agreement.
        if ($code = \App\Support\AirportMatcher::codeFor($this->pickup_address, $this->destination_address)) {
            return $code;
        }

        // Fallback: a DB airport whose NAME appears alongside the word "airport"
        // (covers any custom airport the office added that the matcher doesn't list).
        $lower = strtolower(trim(((string) $this->pickup_address).' '.((string) $this->destination_address)));
        if (str_contains($lower, 'airport')) {
            foreach (self::knownAirports() as $code => $name) {
                if ($name !== '' && str_contains($lower, strtolower($name))) {
                    return $code;
                }
            }
        }

        return null;
    }

    /** Number of hours booked for an hourly-hire job, or null when it isn't one. */
    public function hourlyHours(): ?int
    {
        $h = $this->meta['hourly_hours'] ?? null;

        return $h !== null && (int) $h > 0 ? (int) $h : null;
    }

    /** True when this is an hourly-hire ("as directed") booking. */
    public function isHourlyHire(): bool
    {
        return $this->journey_type === 'hourly' || $this->hourlyHours() !== null;
    }

    /** A short label for an hourly hire — "4 hours (as directed)" — or null. */
    public function hourlyHireLabel(): ?string
    {
        if (! $this->isHourlyHire()) {
            return null;
        }
        $h = $this->hourlyHours();

        return ($h !== null ? $h.' '.str('hour')->plural($h) : 'Hourly hire').' (as directed)';
    }

    /**
     * A grouping key for "jobs of the same kind on the same route", used for the
     * rotation-history list on the booking page. An airport job groups by its IATA
     * code; everything else groups by how it was classified and allocated — HOURLY
     * for an hourly hire, else FREEROAM (the distance-priced / general-pool
     * rotation that every non-airport executive job shares). Never null, so the
     * history list shows on EVERY booking — not only airport ones (free-roam jobs
     * used to show nothing because they have no airport code).
     */
    public function routeGroupKey(): string
    {
        if ($code = $this->airportCode()) {
            return $code;
        }

        return $this->isHourlyHire() ? 'HOURLY' : 'FREEROAM';
    }

    /**
     * The rotation group this job is counted in. A job linked to another leg follows
     * the FIRST leg of the pair (directors, 9 Dec 2026): a local job with a Heathrow
     * return sits in the free-roam rotation with its partner, and the Heathrow leg
     * never shows in (or counts towards) the Heathrow order. $pool lets a caller that
     * has already loaded the jobs avoid a query per row.
     */
    public function rotationGroupKey(?\Illuminate\Support\Collection $pool = null): string
    {
        $partner = null;
        if ($this->linked_booking_id) {
            $partner = $pool?->firstWhere('id', $this->linked_booking_id) ?? static::find($this->linked_booking_id);
        } else {
            $partner = $pool?->firstWhere('linked_booking_id', $this->id);
            if (! $partner && $this->exists && ! $pool) {
                $partner = static::where('linked_booking_id', $this->id)->first();
            }
        }
        if ($partner && $partner->pickup_at && $this->pickup_at && $partner->pickup_at->lt($this->pickup_at)
            && ! in_array($partner->status, [BookingStatus::Cancelled, BookingStatus::NoShow], true)) {
            return $partner->routeGroupKey();
        }

        return $this->routeGroupKey();
    }

    /**
     * Base query for OTHER jobs on the same route as this one — used to show the
     * rotation order (which job came before, and who it was assigned to). An
     * AIRPORT route narrows cheaply in SQL (the linked airport, or the "(CODE)" in
     * either address, so calendar/pasted jobs that never set airport_id are still
     * caught). FREEROAM/HOURLY routes have no such column to filter on, so their
     * candidates are narrowed in PHP by routeGroupKey() in the callers.
     */
    private function sameRouteQuery(): ?\Illuminate\Database\Eloquent\Builder
    {
        if (! $this->pickup_at) {
            return null;
        }
        $key = $this->rotationGroupKey();

        $q = static::query()
            ->where('id', '!=', $this->id)
            ->whereNotIn('status', [BookingStatus::Cancelled->value, BookingStatus::NoShow->value]);

        if (preg_match('/^[A-Z]{3}$/', $key)) {
            $q->where(function ($w) use ($key) {
                $w->where('pickup_address', 'like', '%('.$key.')%')
                    ->orWhere('destination_address', 'like', '%('.$key.')%');
                if ($this->airport_id) {
                    $w->orWhere('airport_id', $this->airport_id);
                }
            });
        }

        return $q;
    }

    /** A short display name for whoever this job is assigned to, or "Unassigned". */
    public function assignedDriverLabel(): string
    {
        return $this->driver?->nameWithNickname()
            ?? ($this->meta['driver_details']['name'] ?? null)
            ?? 'Unassigned';
    }

    /** The immediately previous job on the same route/airport, or null. */
    public function previousRouteJob(): ?self
    {
        $key = $this->routeGroupKey();
        $q = $this->sameRouteQuery();
        if (! $q) {
            return null;
        }

        return $q->where('pickup_at', '<', $this->pickup_at)
            ->orderByDesc('pickup_at')->with('driver')->limit(50)->get()
            ->first(fn (self $b) => $b->routeGroupKey() === $key);
    }

    /**
     * The rotation sequence around this job on the same route/airport: a few jobs
     * before, this one, and a couple after — chronological — each with the driver
     * it was assigned to, so the office (and driver) can confirm the order. This
     * booking is included in the list (mark it by id in the view).
     *
     * @return \Illuminate\Support\Collection<int, self>
     */
    /**
     * Recent jobs on the same route/airport, ordered by when they CAME THROUGH
     * (created/allocated) — newest first — each with the driver the rotation gave
     * it. This booking is included in the list (mark it by id in the view).
     * rotationOnly keeps just the rotation class (executive).
     *
     * @return \Illuminate\Support\Collection<int, self>
     */
    public function routeSequence(int $limit = 12, bool $rotationOnly = false): \Illuminate\Support\Collection
    {
        $key = $this->rotationGroupKey();
        $q = $this->sameRouteQuery();
        if (! $q) {
            return collect();
        }

        $keep = fn (self $b) => $b->rotationGroupKey() === $key
            && (! $rotationOnly || (bool) $b->vehicleType?->affects_rotation);

        // Eager-load each row's driver (with callsign) and its rotation log + both
        // logged drivers, so the list can show whose turn it was without an N+1.
        $others = (clone $q)
            ->orderByDesc('created_at')
            ->with(['driver.driverProfile', 'vehicleType', 'rotationLogs.fromDriver.driverProfile', 'rotationLogs.toDriver.driverProfile'])
            ->limit($limit * 3 + 10)->get()
            ->filter($keep)->take($limit);

        return $others->push($this)->unique('id')->sortByDesc('created_at')->values();
    }

    /**
     * The COMPLETE rotation order for this route (directors, 4 Dec 2026: jobs were
     * missing because only addresses containing "(MAN)" were matched, and the list
     * stopped at 12). Every live executive job on the same route that came in over
     * the last $days days, outbound AND return legs, newest first, each with:
     *   did   — who is on the job;
     *   turn  — whose turn it was MEANT to be: the rotation log (an "advance" records
     *           whose turn it was, a "substitution" records the original), a return leg
     *           follows its outbound, and a job with no log continues the Abdi/Maj
     *           alternation from the job before it;
     *   why   — a short plain-English reason.
     *
     * @return \Illuminate\Support\Collection<int, array{booking: self, did: ?\App\Models\User, turn: ?\App\Models\User, why: string, ok: ?bool}>
     */
    public function rotationOrder(int $days = 120, int $limit = 40): \Illuminate\Support\Collection
    {
        $key = $this->rotationGroupKey();
        $since = now()->subDays($days);
        $rows = static::query()
            ->whereNotIn('status', [BookingStatus::Cancelled->value, BookingStatus::NoShow->value])
            ->where(fn ($w) => $w->where('created_at', '>=', $since)->orWhere('id', $this->id))
            ->whereHas('vehicleType', fn ($v) => $v->where('affects_rotation', true))
            ->with(['driver.driverProfile', 'vehicleType', 'rotationLogs.fromDriver.driverProfile', 'rotationLogs.toDriver.driverProfile'])
            ->orderBy('created_at')->orderBy('id')
            ->get();
        $rows = $rows->filter(fn (self $b) => $b->rotationGroupKey($rows) === $key)->values();

        $drivers = app(\App\Services\RotationService::class)->order()->values();
        $other = function (?\App\Models\User $u) use ($drivers) {
            // Same rule as the engine (RotationService::otherRotationDriver).
            return $u ? $drivers->firstWhere('id', '!=', $u->id) : null;
        };

        $byId = $rows->keyBy('id');
        // Strict Abdi/Maj alternation, one pointer per car type (as RotationState keeps
        // it per airport × vehicle type). Old rotation logs sometimes hold from/to the
        // wrong way round, so the expected order is REPLAYED, not read from them.
        $lastTurn = [];
        $out = [];
        foreach ($rows as $b) {
            $vt = (int) $b->vehicle_type_id;
            $linked = $b->linked_booking_id ? ($byId[$b->linked_booking_id] ?? static::with('driver.driverProfile')->find($b->linked_booking_id)) : null;
            $kept = $b->rotationLogs->contains(fn ($l) => in_array($l->reason, ['paired_return_no_advance', 'paired_same_driver', 'same_customer_continuity'], true));

            if ($b->is_return_leg && $linked) {
                $turn = $linked->driver;
                $why = 'return leg: same driver as the outbound';
            } elseif ($kept) {
                $turn = $b->driver;
                $why = 'kept the same driver (linked leg / same customer)';
            } elseif (isset($lastTurn[$vt])) {
                $turn = $other($lastTurn[$vt]) ?? $b->driver;
                $why = 'next in the Abdi/Maj order';
                $lastTurn[$vt] = $turn;
            } else {
                $turn = $b->driver; // the first job in the window sets the starting point
                $why = 'start of this list';
                if ($turn) {
                    $lastTurn[$vt] = $turn;
                }
            }
            $out[] = ['booking' => $b, 'did' => $b->driver, 'turn' => $turn, 'why' => $why,
                'ok' => ($turn && $b->driver) ? $turn->id === $b->driver->id : null];
        }

        return collect($out)->reverse()->take($limit)->values();
    }

    /** True when this is a free-roam (non-fixed, hourly/roaming) job, not a transfer. */
    public function isFreeRoam(): bool
    {
        foreach ([$this->meta['where'] ?? '', $this->meta['journey_label'] ?? '', $this->calendarEvent?->title ?? ''] as $s) {
            if (str_contains(strtolower((string) $s), 'roam')) {
                return true;
            }
        }

        return false;
    }

    /**
     * A single tag for grouping/filtering a job by what it is: the airport code
     * (to or from), "Free Roam", or null for a plain point-to-point transfer.
     */
    public function journeyFilterTag(): ?string
    {
        return $this->airportCode() ?? ($this->isFreeRoam() ? 'Free Roam' : null);
    }

    /**
     * A plain-English label for what KIND of job this is, auto-recognised from the
     * addresses — a specific airport (to or from), an hourly hire, or a free-roam
     * (distance-priced) run. Shown on the booking so the office can see at a glance
     * how the job was classified (and spot a mis-detection).
     */
    public function jobTypeLabel(): string
    {
        if ($code = $this->airportCode()) {
            $name = self::knownAirports()[$code] ?? null;

            return $name
                ? 'Airport transfer — '.$name.' ('.$code.')'
                : 'Airport transfer — '.$code;
        }
        if ($this->isHourlyHire()) {
            return $this->hourlyHireLabel() ?? 'Hourly hire (as directed)';
        }

        return 'Free-roam job (distance priced)';
    }

    /** True when the office allocates this job by the Abdi↔Maj executive rotation. */
    public function onDriverRotation(): bool
    {
        return (bool) $this->vehicleType?->affects_rotation;
    }

    /** Configured airports as code => name (cached, upper-cased codes). */
    private static function knownAirports(): array
    {
        return \Illuminate\Support\Facades\Cache::remember('airport_code_names', 1800, fn () => \App\Models\Airport::query()
            ->get(['code', 'name'])->filter(fn ($a) => filled($a->code))
            ->mapWithKeys(fn ($a) => [strtoupper((string) $a->code) => (string) $a->name])->all());
    }

    /**
     * Child/booster/infant seats for the driver — the calendar's counts win,
     * else the booking's own meta. e.g. "4 child · 1 booster", or null when none.
     */
    public function displayChildSeats(): ?string
    {
        $cal = $this->calendarChildSeats();
        $calResult = $cal === null
            ? null
            : (($cal === '' || preg_match('/^(none|n\/?a|no\b|nil|0)/i', $cal)) ? null : $cal);

        // Only an actual edit of the child seats uses the office's own counts
        // (falling back to the calendar). Otherwise the calendar's office-verified
        // line is authoritative whenever present (FAILSAFE #1 — a stale/wrong meta
        // count can never surface as "7 child seats"), falling back to the counts
        // only when the calendar has no seats line at all.
        if ($this->fieldEdited('child_seats')) {
            return $this->childSeatsFromMeta() ?? $calResult;
        }

        return $cal !== null ? $calResult : $this->childSeatsFromMeta();
    }

    /**
     * Child-seat text from the structured meta counts. FAILSAFE #2: a count at
     * or above the passenger total is the tell-tale sign of the
     * "child_seats = passengers" corruption, so it is DROPPED (never shown);
     * anything else is capped at the passenger total. So the driver can never see
     * "7 child seats" even if the calendar can't be read.
     */
    private function childSeatsFromMeta(): ?string
    {
        $pax = max(1, (int) ($this->passengers ?? 8));
        $parts = [];
        foreach (['child_seats' => 'child', 'booster_seats' => 'booster', 'infant_seats' => 'infant'] as $metaKey => $word) {
            $n = (int) ($this->meta[$metaKey] ?? 0);
            if ($pax >= 3 && $n >= $pax) {
                $n = 0; // corrupt "= passengers" value — drop it
            }
            $n = min($n, $pax);
            if ($n > 0) {
                $parts[] = $n.' '.$word.' '.\Illuminate\Support\Str::plural('seat', $n);
            }
        }

        if ($parts === []) {
            return (bool) ($this->meta['child_seat'] ?? false) ? '1 child seat' : null;
        }

        return implode(' · ', $parts);
    }

    /**
     * The child-seat text from the calendar description, parsed flexibly so any
     * label wording works ("Child Seats / Booster Seats / Infant Seats:",
     * "Child Seat:", etc.). Returns the cleaned value (e.g. "1 Child Seat", or
     * "None"), or null when the description has no seats line at all.
     */
    public function calendarChildSeats(): ?string
    {
        $desc = (string) ($this->calendarEvent?->description ?? '');
        if ($desc === '') {
            return null;
        }
        // Capture EVERY seat line (Child / Infant / Booster) — a job can carry more
        // than one type at once (e.g. "Child Seats: 1" AND "Infant Seats: 1"), and
        // grabbing only the first silently dropped the others. `\*?` consumes the
        // calendar's closing markdown-bold asterisk ("• *Child Seats:* 1").
        if (! preg_match_all('/(child|infant|booster)[^\n:]*seats?[^\n:]*:\*?\s*([^\n]+)/i', $desc, $ms, PREG_SET_ORDER)) {
            return null;
        }
        // Clean each seat line's value (strip emoji + the closing markdown "*").
        $items = [];
        foreach ($ms as $m) {
            $val = preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}]/u', '', $m[2]);
            $val = trim(preg_replace('/\s+/', ' ', $val), " *");
            if ($val === '' || preg_match('/^(none|n\/?a|no\b|nil|0)/i', $val)) {
                continue;
            }
            $items[] = ['word' => strtolower($m[1]), 'val' => $val];
        }
        if ($items === []) {
            return null;
        }
        // A single seat line: a bare number ("1") is spelled out ("1 child seat")
        // so it reads properly everywhere ("This job needs 1 child seat", not
        // "needs a 1"); a value that's already descriptive is kept verbatim (the
        // calendar is the office-verified source of truth).
        if (count($items) === 1) {
            $it = $items[0];
            if (preg_match('/^\d+$/', $it['val'])) {
                $n = (int) $it['val'];

                return $n.' '.$it['word'].' '.\Illuminate\Support\Str::plural('seat', $n);
            }

            return $it['val'];
        }
        $parts = [];
        foreach ($items as $it) {
            $n = preg_match('/(\d+)/', $it['val'], $nm) ? (int) $nm[1] : 1;
            $parts[] = $n.' '.$it['word'].' '.\Illuminate\Support\Str::plural('seat', $n);
        }

        return implode(' · ', $parts);
    }

    /** Whether this job carries any child/booster/infant seat (for the 🚼 mark). */
    public function hasChildSeat(): bool
    {
        return $this->displayChildSeats() !== null;
    }

    /**
     * Free-form notes the office adds for the DRIVER (extra info the customer
     * gave — "call on arrival", "side entrance", etc.). Stored in meta so an ETO
     * re-import or calendar sync never wipes it. Shown on the driver's job screen.
     */
    public function driverNotes(): ?string
    {
        $notes = trim((string) ($this->meta['driver_notes'] ?? ''));

        return $notes !== '' ? $notes : null;
    }

    /**
     * The note the driver must READ and confirm, taken from the first source that
     * has one: the office "Notes for the driver" field, the customer's special
     * requests, then the CALENDAR's own "Notes" line (the source of truth). So a
     * job synced from the calendar surfaces its note without any ETO re-import.
     */
    public function driverReadNotes(): ?string
    {
        // First source with something the DRIVER needs (admin-only lines don't count).
        foreach ([$this->driverNotes(), $this->special_requests, $this->calendarNotes()] as $src) {
            if (($text = $this->driverFacing($src)) !== null) {
                return $text;
            }
        }

        return null;
    }

    /** The full note for the OFFICE (nothing stripped): first source that has one. */
    public function officeNotes(): ?string
    {
        foreach ([$this->driverNotes(), $this->special_requests, $this->calendarNotes()] as $src) {
            if (trim((string) $src) !== '') {
                return trim((string) $src);
            }
        }

        return null;
    }

    /**
     * A note with the office-only lines taken out, or null if nothing is left. Who
     * booked it, the passenger line (name + phone) and discount codes are admin
     * information; the driver's notes are only about the pickup and drop-off
     * (directors, 7 Dec 2026). The passenger's name is on the job sheet already.
     */
    public function driverFacing(?string $text): ?string
    {
        $lines = [];
        foreach (preg_split('/\R/', (string) $text) as $line) {
            if (preg_match('/^\s*(Passenger:|Discount code:)/i', $line)) {
                continue;
            }
            // "Booked by X." / "· Booked by X" anywhere in a line.
            $line = preg_replace('/\s*(?:·\s*)?\bBooked by [^.·\n]+\.?/iu', '', $line) ?? $line;
            if (trim($line) !== '') {
                $lines[] = rtrim($line);
            }
        }
        $out = trim(implode("\n", $lines));

        return $out !== '' ? $out : null;
    }

    /**
     * Phone numbers found in the driver-visible notes. A note that carries a real
     * number would defeat masking (the driver would see the customer's number), so
     * we detect them: any run of 10+ digits (spaces/dashes allowed) or a +44…
     * number. Returns the matched strings, trimmed.
     *
     * @return list<string>
     */
    public function notePhoneNumbers(): array
    {
        // Scan EVERY driver-visible note source, not just the first one — a number
        // in special requests must be caught even when driver_notes is clean.
        $text = trim(implode("\n", array_filter([
            $this->driverNotes(),
            (string) ($this->special_requests ?? ''),
            $this->calendarNotes(),
        ])));
        if ($text === '') {
            return [];
        }

        // International first (+33…, 0049 151 204 22619 — up to 15 digits, E.164), then UK.
        // The old UK-only pattern cut a German mobile to "0049 151 204 22" (CET-B3411F,
        // 23 Nov 2026), so masking would have rung a wrong number.
        // (A wider pattern tried on 25 Nov merged two numbers side by side and then
        // dropped both — reverted. driverSafeText() adds a catch-all for drivers.)
        preg_match_all('/(?:\+|00)[1-9](?:[\s-]?\d){6,14}|(?:\+?44|0)\s?(?:\d[\s-]?){9,10}\d/', $text, $m);
        // Keep a leading "(" (it belongs to "(0114)"); drop trailing separators only.
        $found = array_map(function ($x) {
            $x = rtrim(ltrim($x), " \t\n-.(");
            // Drop a bracket that only wraps the number in the sentence: "(0049 …)".
            while (str_starts_with($x, '(') && substr_count($x, '(') > substr_count($x, ')')) {
                $x = ltrim(substr($x, 1));
            }
            while (str_ends_with($x, ')') && substr_count($x, ')') > substr_count($x, '(')) {
                $x = rtrim(substr($x, 0, -1));
            }
            if (str_starts_with($x, '(') && str_ends_with($x, ')') && substr_count($x, '(') === 1) {
                $x = trim(substr($x, 1, -1));
            }

            return $x;
        }, $m[0] ?? []);

        return array_values(array_unique(array_filter($found, function ($s) {
            $digits = strlen(preg_replace('/\D/', '', $s));

            return $digits >= 10 && $digits <= 15;
        })));
    }

    /** Text with every phone number replaced, safe to show a DRIVER (masking). */
    public function driverSafeText(?string $text): string
    {
        $text = (string) $this->driverFacing($text);
        foreach ($this->notePhoneNumbers() as $num) {
            $text = str_replace($num, '(number via the office)', $text);
        }
        // Belt and braces: if ANY run of 9+ digits (spaces, dashes or brackets between)
        // is still there, hide the whole text rather than risk showing a customer's
        // number to the driver (review 25 Nov 2026). Dotted numbers (07700.900.999) count;
        // a date or time (28.11.2026 14:30) doesn't.
        if (preg_match('/\d(?:[\s\-()]*\d){8,}/', $text) || preg_match('/\d(?:\.?\d){9,}/', $text)) {
            return '(notes via the office — please call the office)';
        }

        return $text;
    }

    /** True when the driver-visible notes contain a phone number (masking risk). */
    public function notesContainNumber(): bool
    {
        return $this->notePhoneNumbers() !== [];
    }

    /** Every note source, lower-cased and joined — for scanning (ribbon, waiting…). */
    private function notesBlob(): string
    {
        return strtolower(trim(implode(' ', array_filter([
            $this->driverReadNotes(),
            $this->special_requests,
            (string) ($this->meta['notes'] ?? ''),
        ]))));
    }

    /**
     * A wedding/prom RIBBON job — the car needs ribbons fitted. Set explicitly by
     * the office tick-box (meta['ribbon']); falls back to the word "ribbon" in the
     * notes so older/imported jobs still flag.
     */
    public function isRibbonJob(): bool
    {
        return ! empty($this->meta['ribbon']) || str_contains($this->notesBlob(), 'ribbon');
    }

    /**
     * Whether meet & greet applies. The flag has been stored under two keys over
     * the life of the app: ETO imports use meta['meet_and_greet'], the booking
     * form / widget use meta['meet_greet']. Read both so a meet & greet ticked on
     * the admin form reaches the driver sheet and the calendar title, not just
     * ETO-imported jobs.
     */
    public function isMeetGreet(): bool
    {
        if (empty($this->meta['meet_and_greet']) && empty($this->meta['meet_greet'])) {
            return false;
        }

        // Meet & greet only ever applies on a leg that COLLECTS from an airport (an
        // arrival). A flag that reached a drop-off/departure leg — an ETO/Outlook
        // import, a widget return copying it onto both legs, an edit that moved the
        // pickup off the airport — must never show on the driver sheet, calendar or
        // emails (a Doncaster home → EMA run showed and charged it).
        return $this->collectsFromAirport();
    }

    /**
     * Does this leg COLLECT from an airport (an arrival)? The Arrival label, the
     * linked airport code in the pickup, or the shared matcher on the pickup
     * (calendar copy or our own). The gate for meet & greet.
     */
    public function isAirportSitePickup(): bool
    {
        return \App\Support\AirportMatcher::isAirportSite($this->pickup_address);
    }

    public function collectsFromAirport(): bool
    {
        return $this->isAirportPickup()
            || \App\Support\AirportMatcher::isAirport($this->pickup_address);
    }

    /**
     * The name the driver holds up in arrivals (meet & greet), and where to wait.
     * Office-entered on the booking form; null when not set.
     */
    public function meetingBoardName(): ?string
    {
        $board = trim((string) ($this->meta['meeting_board'] ?? ''));

        return $board !== '' ? $board : null;
    }

    public function meetingPoint(): ?string
    {
        $point = trim((string) ($this->meta['meeting_point'] ?? ''));

        return $point !== '' ? $point : null;
    }

    /**
     * How the booking came in (phone / WhatsApp / email / …), as the office chose
     * on the form — a readable label, or null when not recorded.
     */
    public function enquirySourceLabel(): ?string
    {
        return match ($this->meta['enquiry_source'] ?? null) {
            'phone' => 'By phone',
            'whatsapp' => 'WhatsApp',
            'email' => 'Email',
            'website' => 'Website',
            'repeat' => 'Repeat / direct',
            'other' => 'Other',
            default => null,
        };
    }

    /**
     * The meet & greet line, ready to show: "Required", plus the name board and
     * meeting point when set. Null when the job isn't meet & greet. The single
     * source of truth for both the calendar event and the booking page.
     */
    public function meetGreetLabel(): ?string
    {
        if (! $this->isMeetGreet()) {
            return null;
        }

        // Airport hotel / private-jet handler: collected at the door, no name board.
        if ($this->isAirportSitePickup()) {
            $point = $this->meetingPoint();

            return 'Airport pickup — collect at the pickup address, no name board'.($point ? ' (meet at '.$point.')' : '');
        }

        $detail = [];
        if ($board = $this->meetingBoardName()) {
            $detail[] = 'board “'.$board.'”';
        }
        if ($point = $this->meetingPoint()) {
            $detail[] = 'meet at '.$point;
        }

        return $detail === [] ? 'Required' : 'Required — '.implode(', ', $detail);
    }

    /**
     * The job carries waiting time the driver should know about — set by the
     * office tick-box (meta['waiting_time']); falls back to the word "wait" in the
     * notes so jobs where it's only written in the notes still flag.
     */
    public function hasWaitingTime(): bool
    {
        return $this->waitingTimeInfo() !== null || (bool) preg_match('/\bwait/', $this->notesBlob());
    }

    /** The structured waiting-time detail from the tick-box: ['where'=>, 'minutes'=>], or null. */
    public function waitingTimeInfo(): ?array
    {
        $info = $this->meta['waiting_time'] ?? null;

        return is_array($info) && $info !== [] ? $info : null;
    }

    /**
     * A short human label for the waiting time — "20 min at pickup", "at a stop",
     * "20 min" — from the structured tick-box detail, or null when only the notes
     * mention it (the detail then lives in the notes themselves).
     */
    public function waitingTimeLabel(): ?string
    {
        $info = $this->waitingTimeInfo();
        if ($info === null) {
            return null;
        }
        $mins = isset($info['minutes']) ? (int) $info['minutes'] : 0;
        $where = match ($info['where'] ?? null) {
            'pickup' => 'at pickup',
            'stop' => 'at a stop',
            default => '',
        };
        $parts = array_filter([$mins > 0 ? $mins.' min' : null, $where]);

        return $parts === [] ? 'Yes' : implode(' ', $parts);
    }

    /**
     * The driver-relevant note from the calendar event's "Notes" line, with the
     * "Booked by X" booker prefix stripped (the driver wants the instruction, not
     * who placed the booking). Null when the line is only the booker or absent.
     */
    public function calendarNotes(): ?string
    {
        $raw = trim((string) $this->calendarEvent?->descriptionValue('Notes'));
        if ($raw === '') {
            return null;
        }
        // Drop a leading "Booked by X." (booker), keeping any real instruction.
        $note = trim((string) preg_replace('/^\s*Booked by [^.]+\.\s*/i', '', $raw));

        return $note !== '' ? $note : null;
    }

    /* ---- Driver notes read-receipt -------------------------------------------
     * When the office leaves notes for the driver, the driver taps to confirm
     * they've read them (like the child-seat pickup confirm), so the office knows
     * it landed. Booking-level for the lead driver; per-car for extra drivers. */

    /** Whether the lead driver has confirmed reading the office notes. */
    public function driverNotesAcknowledged(): bool
    {
        return isset($this->meta['driver_notes_ack']['at']);
    }

    /** When the lead driver confirmed reading the notes, or null. */
    public function driverNotesAckAt(): ?\Illuminate\Support\Carbon
    {
        $at = $this->meta['driver_notes_ack']['at'] ?? null;

        return $at ? \Illuminate\Support\Carbon::parse($at) : null;
    }

    /**
     * Set (or clear, with null) the office "Notes for the driver". When the text
     * actually changes, the driver's previous "read" acknowledgement is cleared
     * so they must re-confirm they've seen the new note. Stored in meta so an ETO
     * re-import or calendar sync never wipes it.
     */
    public function setDriverNotes(?string $notes): void
    {
        $notes = trim((string) $notes);
        $meta = $this->meta ?? [];
        $current = trim((string) ($meta['driver_notes'] ?? ''));

        if ($notes === $current) {
            return; // no change — keep any existing read-ack
        }

        if ($notes === '') {
            unset($meta['driver_notes']);
        } else {
            $meta['driver_notes'] = $notes;
        }
        unset($meta['driver_notes_ack']); // note changed → driver re-reads

        $this->forceFill(['meta' => $meta])->save();
    }

    /** Record the driver confirming they've read the office notes. */
    public function confirmDriverNotesRead(?User $by = null): void
    {
        if ($this->driverReadNotes() === null) {
            return;
        }
        $meta = $this->meta ?? [];
        $meta['driver_notes_ack'] = ['at' => now()->toIso8601String(), 'by' => $by?->id];
        $this->forceFill(['meta' => $meta])->save();
    }

    /* ---- "Getting ready / I'm on it" checkpoint ----------------------------
     * A lightweight confirmation the assigned driver taps roughly 30 min before
     * pickup so the office knows the job is covered. It is NOT a decline — there
     * is no "can't make it". Setting off (En Route or beyond) counts as
     * confirmed on its own. If neither happens by the escalate window the
     * watchdog fires the emergency escalation. */

    /**
     * Whether the getting-ready checkpoint + emergency escalation apply to this
     * job, per the pilot scope (cet.checkpoint.scope):
     *   'super_admins' → only jobs whose driver is a super admin (Abdi, on his
     *                    one combined account) — the default pilot,
     *   'all'          → every driver (full rollout),
     *   or a comma-list of driver login emails.
     */
    public function checkpointActive(): bool
    {
        return $this->driverInScope((string) config('cet.checkpoint.scope', 'super_admins'));
    }

    /**
     * Should the automated emergency PHONE CALL ring for this job? Narrower than
     * the checkpoint: it only rings for a driver in `call_scope` (default: Abdi's
     * own account, so the call only ever reaches him for his own jobs).
     */
    public function emergencyCallActive(): bool
    {
        return $this->driverInScope((string) config('cet.checkpoint.call_scope', 'super_admins'));
    }

    /**
     * WHERE the at-risk emergency call rings for THIS job's driver:
     *   'office' — the business line (which forwards to the on-call director) —
     *              used for the drivers listed in checkpoint.office_call_drivers
     *              (default: the owner, abdi@…). Their missed jobs ring the office.
     *   'driver' — the assigned driver's OWN phone — everyone else (e.g. Maj), so
     *              their missed jobs ring them directly, not the office line.
     */
    public function emergencyCallTarget(): string
    {
        $officeDrivers = array_filter(array_map(
            fn ($e) => strtolower(trim($e)),
            explode(',', (string) config('cet.checkpoint.office_call_drivers', 'admin@centralexecutivetransfers.co.uk'))
        ));
        $email = strtolower((string) $this->driver?->email);

        return ($email !== '' && in_array($email, $officeDrivers, true)) ? 'office' : 'driver';
    }

    /**
     * Is the assigned driver within a scope string? 'all' (everyone), '' (everyone),
     * 'super_admins' (any super admin), or a comma-list of login emails.
     */
    private function driverInScope(string $scope): bool
    {
        $scope = strtolower(trim($scope));
        if ($scope === 'all' || $scope === '') {
            return true;
        }

        $driver = $this->driver;
        if (! $driver) {
            return false;
        }

        if ($scope === 'super_admins') {
            return (bool) $driver->is_super_admin;
        }

        // Otherwise treat the scope as a comma-list of specific login emails.
        $only = array_filter(array_map('trim', explode(',', $scope)));

        return in_array(strtolower((string) $driver->email), array_map('strtolower', $only), true);
    }

    /** True once the driver has confirmed they're on it — or has already set off. */
    public function gettingReadyConfirmed(): bool
    {
        // Already on the way (or further) is the strongest possible confirmation.
        if (in_array($this->status, [
            BookingStatus::EnRoute, BookingStatus::Arrived,
            BookingStatus::Collected, BookingStatus::Complete,
        ], true)) {
            return true;
        }

        return isset($this->meta['getting_ready']['at']);
    }

    /** When the driver tapped "I'm on it", or null. */
    public function gettingReadyConfirmedAt(): ?\Illuminate\Support\Carbon
    {
        $at = $this->meta['getting_ready']['at'] ?? null;

        return $at ? \Illuminate\Support\Carbon::parse($at) : null;
    }

    /** Record the driver confirming they're on it. Idempotent. */
    public function confirmGettingReady(?User $by = null): void
    {
        if (isset($this->meta['getting_ready']['at'])) {
            return; // already checked in — notify the office only once
        }
        $meta = $this->meta ?? [];
        $meta['getting_ready'] = ['at' => now()->toIso8601String(), 'by' => $by?->id];
        $this->forceFill(['meta' => $meta])->save();

        // Tell the office the driver has checked in (info ping, once). Best-effort:
        // a notification hiccup must never fail the driver's confirmation tap.
        try {
            $driver = $this->driverPublicName() ?: 'The driver';
            $time = $this->pickup_at?->format('H:i');
            $body = $driver.' has checked in (getting ready) for the '.$time.' pickup'
                .($this->displayName() ? ' — '.$this->displayName() : '').'.';
            \App\Models\WatchdogEvent::log('driver_checked_in', $body, 'info', $this);
            app(\App\Services\Watchdog\AdminAlerts::class)
                ->notify('driver_checked_in', '🟢 '.$driver.' checked in', $body, 'info', $this);
        } catch (\Throwable) {
            // never block the check-in on an alerting problem
        }
    }

    /* ---- Lead time (the driver's alarm time for this job) -------------------
     * The clock time the "Getting ready" prompt + escalation key off. It's the
     * operator's explicit value when set, else the watchdog's smart drive-time
     * estimate (stored in meta['lead_time_effective']), else a last-resort
     * placeholder — so a booking ALWAYS has a lead time. Stored as ISO in the
     * app timezone. */

    /** The operator's explicitly-set lead time, or null (using the estimate). */
    public function explicitLeadTimeAt(): ?\Illuminate\Support\Carbon
    {
        $at = $this->meta['lead_time'] ?? null;

        return $at ? \Illuminate\Support\Carbon::parse($at) : null;
    }

    /** True when no operator lead time is set — the smart estimate is in use. */
    public function leadTimeIsAuto(): bool
    {
        return $this->explicitLeadTimeAt() === null;
    }

    /**
     * The effective lead time (alarm time) for this job — never null for a job
     * with a pickup. Explicit → watchdog smart estimate → pickup − default.
     */
    public function leadTimeAt(): ?\Illuminate\Support\Carbon
    {
        if ($explicit = $this->explicitLeadTimeAt()) {
            return $explicit;
        }
        if (! empty($this->meta['lead_time_effective'])) {
            return \Illuminate\Support\Carbon::parse($this->meta['lead_time_effective']);
        }

        return $this->pickup_at?->copy()->subMinutes((int) config('cet.getting_ready.default_lead_minutes', 90));
    }

    /** Store (or clear, with null) the operator's explicit lead time. */
    public function setLeadTime(?\Illuminate\Support\Carbon $at): void
    {
        $meta = $this->meta ?? [];
        if ($at) {
            $meta['lead_time'] = $at->toIso8601String();
        } else {
            unset($meta['lead_time']);
        }
        $this->forceFill(['meta' => $meta])->save();
    }

    /** When the "Getting ready" prompt/button becomes live — the lead time. */
    public function gettingReadyPromptAt(): ?\Illuminate\Support\Carbon
    {
        return $this->leadTimeAt();
    }

    /** When a still-unconfirmed job escalates — the lead time plus a short grace. */
    public function gettingReadyEscalateAt(): ?\Illuminate\Support\Carbon
    {
        return $this->leadTimeAt()?->copy()->addMinutes((int) config('cet.getting_ready.escalate_grace_minutes', 5));
    }

    /** Whether an extra car's driver has confirmed reading the office notes. */
    public function extraDriverNotesAcknowledged(string $token): bool
    {
        return isset($this->extraDriver($token)['notes_ack']['at']);
    }

    /** Record an extra car's driver confirming they've read the office notes. */
    public function confirmExtraDriverNotesRead(string $token, ?User $by = null): void
    {
        $this->updateExtraDriver($token, function (array $d) use ($by) {
            $d['notes_ack'] = ['at' => now()->toIso8601String(), 'by' => $by?->id];

            return $d;
        });
    }

    /**
     * Payment line exactly as printed on the calendar, e.g. "Paid £350 (Stripe)",
     * or null so the booking's own structured payment fields are shown instead.
     */
    public function displayPayment(): ?string
    {
        // The real paid state is authoritative: once a provider payment is
        // recorded (or the fare is marked paid), ALWAYS show "Paid" — so the main
        // booking header can never lag behind a payment the system already holds,
        // and never disagrees with the details block.
        if ($this->fareIsPaid()) {
            return 'Paid ('.($this->payment_method?->label() ?? 'Card').')';
        }

        return $this->calendarField('Payment');
    }

    /**
     * Heal a booking whose fare was really paid (a provider payment is on record)
     * but whose payment_status column still reads pending — e.g. after an edit or
     * a stale mirror. Makes the status column agree with the money we actually
     * hold. Never touches a refunded booking, and never invents a payment (a reset
     * clears square_payment, so a deliberate reset is respected). Returns true if
     * it changed anything.
     */
    public function reconcilePaidStatus(): bool
    {
        // Only when the money taken online covers the fare — a part payment (price
        // raised after paying) stays pending so the balance can still be charged.
        if ($this->onlinePaymentCoversFare()
            && ! in_array($this->payment_status, ['paid', 'refunded'], true)) {
            $this->forceFill(['payment_status' => 'paid'])->save();

            return true;
        }

        return false;
    }

    /**
     * Words in a payment line that mean money is (or may be) owed on the day —
     * a deposit was paid, a balance is pending, cash is due, and so on. Used by
     * the failsafe so the driver is never wrongly told "collect nothing".
     */
    private const OUTSTANDING_SIGNAL = '/deposit|balance|outstanding|remaining|owing|owed|\bcash\b|to collect|\bcollect\b|to pay|part[ -]?paid|\bdue\b|pending/i';

    /**
     * Words in a payment line that mean the DRIVER physically collects money on
     * the day — cash. A card/account balance that just reads "pending" does NOT
     * match, because that's paid to the OFFICE by card (the office chases it), not
     * collected by the driver.
     */
    private const CASH_COLLECT_SIGNAL = '/\bcash\b|to collect|\bcollect\b/i';

    /** True when the payment line explicitly involves the driver collecting cash. */
    private function mentionsCashCollection(): bool
    {
        $blob = $this->paymentBlob();

        return $blob !== '' && (bool) preg_match(self::CASH_COLLECT_SIGNAL, $blob);
    }

    /**
     * Does the DRIVER collect on this job at all? Only on a cash-method job, or
     * when a payment line explicitly mentions cash. A plain card/account job —
     * even one with a pending balance — is settled with the office by card, so the
     * driver collects nothing (the office takes the payment and chases it).
     */
    private function driverCollectsOnThisJob(): bool
    {
        return ($this->payment_method?->value ?? null) === 'cash'
            || $this->mentionsCashCollection();
    }

    /** All payment text we hold, lower-cased and joined, for signal scanning. */
    private function paymentBlob(): string
    {
        return trim(strtolower(implode("\n", $this->paymentLines())));
    }

    /**
     * There is a sign money is owed on the day that we could NOT turn into a
     * definite cash figure (a truncated "Deposit £10 Paid", a bare "Balance
     * Pending", the word "cash" with no readable amount…). In that case the
     * driver must confirm with the office — we must never say "collect nothing".
     */
    public function paymentNeedsChecking(): bool
    {
        // Flagged as settled elsewhere → nothing to collect, nothing to check.
        if ($this->fareSettledElsewhere()) {
            return false;
        }

        // A cash airport pickup is prepaid → nothing to collect or check.
        if ($this->isPrepaidAirportPickup()) {
            return false;
        }

        // A return leg collects nothing on the day — the fare was taken on the
        // outbound leg — so there is never anything uncertain to "check" here,
        // even when its calendar Payment line carries outstanding-balance wording
        // like "…covers both legs".
        if ($this->is_return_leg && ! $this->hasCashToCollect()) {
            return false;
        }

        // A known cash amount, or the office/ business having settled it, means
        // there's nothing uncertain to check.
        if ($this->hasCashToCollect() || $this->businessCollectedCash()) {
            return false;
        }

        // A card/account job the driver doesn't collect on: even a pending balance
        // is the OFFICE's to take by card and chase, so the driver collects
        // nothing and has nothing to check. (An explicit "cash" line would have
        // made driverCollectsOnThisJob true and kept the check below.)
        if (! $this->driverCollectsOnThisJob()) {
            return false;
        }

        $blob = $this->paymentBlob();
        if ($blob === '') {
            // A cash-method job with no readable fare still isn't "nothing".
            return ($this->payment_method?->value ?? null) === 'cash'
                && ($this->final_price ?? $this->quoted_price) === null;
        }

        return (bool) preg_match(self::OUTSTANDING_SIGNAL, $blob)
            && ! $this->paymentLooksFullySettled();
    }

    /**
     * Confident the fare is fully settled: a paid/settled word with NO
     * outstanding-balance language anywhere, or an account (invoiced) job with
     * none. Deliberately strict — anything that hints at a balance fails this,
     * so "collect nothing" is only ever shown when it's genuinely safe.
     */
    public function paymentLooksFullySettled(): bool
    {
        if ($this->businessCollectedCash()) {
            return true;
        }
        $blob = $this->paymentBlob();
        if ($blob !== '' && preg_match(self::OUTSTANDING_SIGNAL, $blob)) {
            return false; // any outstanding language → not confidently settled
        }
        // A cash-method job is never "confidently settled" off its own fields —
        // only the override / business-collected above can settle it.
        if (($this->payment_method?->value ?? null) === 'cash') {
            return false;
        }

        return $this->payment_status === 'paid'
            || ($this->payment_method?->value ?? null) === 'account'
            || ($blob !== '' && (bool) preg_match('/\bpaid\b|settled|prepaid/i', $blob));
    }

    /**
     * What the driver must physically COLLECT from the customer on this job.
     * Prefers the office-curated calendar Payment line (e.g. "Deposit £10 Paid
     * – £110 Cash Due"); otherwise derives a cash amount for an unpaid cash job.
     * Never claims "collect nothing" while any payment source hints a balance is
     * owed — it says "check with the office" instead (the failsafe).
     */
    public function driverCollectLine(): ?string
    {
        // 0) Office flagged the fare as settled elsewhere → collect nothing.
        if ($this->fareSettledElsewhere()) {
            return 'Paid — collect nothing';
        }

        // 1) A definite cash amount (an office override, or the outbound of a cash
        //    return carrying BOTH legs) → show it. Checked first so a real amount
        //    always wins over the "return leg"/"airport prepaid" wordings below.
        $cash = $this->cashDueToDriver();
        if ($cash !== null && $cash > 0.001) {
            $fmt = fn (float $n) => rtrim(rtrim(number_format($n, 2), '0'), '.');
            $amount = $fmt($cash);

            // A cash return (matched pair or a single round-trip booking) where the
            // outbound collects the whole trip: just show the one total — the driver
            // doesn't need the outbound/return split.
            if ($this->pairedReturnFare() > 0 || $this->isOutboundOfCashReturn()) {
                return '£'.$amount.' to collect (cash)';
            }

            return '£'.$amount.' to collect (cash)';
        }

        // 1b) A RETURN leg with nothing due → the DRIVER just sees "Paid — collect
        //     nothing", whether it was cash (taken on the outbound) or card (paid to
        //     the office), and even when it's an airport arrival. The "collected on
        //     the outbound" detail is OFFICE-ONLY (returnLegCollectedOnOutbound()) —
        //     telling a card-job driver "cash collected" would be wrong. Checked
        //     BEFORE the airport-prepaid line so a return arrival reads as a plain
        //     "Paid", not "Airport pickup".
        if ($this->is_return_leg || $this->isEtoReturnLeg()) {
            return 'Paid — collect nothing';
        }

        // 0c) A cash airport pickup (a one-way arrival) is prepaid up front.
        if ($this->isPrepaidAirportPickup()) {
            return 'Airport pickup — already paid, collect nothing';
        }

        // 2) FAILSAFE: never tell a driver "collect nothing" when money might be
        //    owed. If any payment source shows an outstanding balance we couldn't
        //    turn into a number (a truncated "Deposit £10 Paid", a bare "Balance
        //    Pending", the word "cash", etc.) tell them to CHECK — do not claim
        //    it's paid. This is what stops the "cash job says paid" error dead.
        if ($this->paymentNeedsChecking()) {
            return 'Payment may be due — check the amount with the office';
        }

        // 2b) A card/account job the driver doesn't collect on: the customer pays
        //     the OFFICE by card. Even if the balance is still pending, the office
        //     takes and chases it — the driver collects nothing. (A cash line would
        //     have shown a cash amount or a "check" above.)
        if (! $this->driverCollectsOnThisJob()) {
            return 'Paid — collect nothing';
        }

        // 3) Only say "collect nothing" when we're genuinely confident it's paid.
        if ($this->businessCollectedCash() || $this->paymentLooksFullySettled()) {
            return 'Paid — collect nothing';
        }

        // 4) Nothing known → say nothing (no false reassurance).
        return null;
    }

    /**
     * OFFICE-ONLY: a return leg whose fare was taken in CASH on the outbound leg.
     * The admin sees "Already collected on the outbound" so a £0 return isn't
     * mistaken for unpaid. A card/account return was simply paid, so this is
     * false for it — and the driver never sees any of this (they get "Paid").
     * Suppressed when an office override genuinely puts cash on this return.
     */
    public function returnLegCollectedOnOutbound(): bool
    {
        if (! ($this->is_return_leg || $this->isEtoReturnLeg())) {
            return false;
        }
        if ($this->hasCashToCollect()) {
            return false; // an override put real cash on this leg — not "already collected"
        }

        return $this->driverCollectsOnThisJob();
    }

    /** True when the driver has cash to physically collect from the customer. */
    public function hasCashToCollect(): bool
    {
        $cash = $this->cashDueToDriver();

        return $cash !== null && $cash > 0.001;
    }

    /** Just the cash amount to collect, formatted "£130" (or null if none). */
    public function cashToCollectDisplay(): ?string
    {
        $cash = $this->cashDueToDriver();
        if ($cash === null || $cash <= 0.001) {
            return null;
        }

        return '£'.rtrim(rtrim(number_format($cash, 2), '0'), '.');
    }

    /**
     * The driver has seen and OK'd the "collect the cash" reminder for the amount
     * currently due. If the amount later changes, this returns false again so the
     * driver is re-reminded for the new figure.
     */
    public function cashCollectAcknowledged(): bool
    {
        $ack = $this->meta['cash_ack'] ?? null;
        if (! $ack || ! isset($ack['amount'])) {
            return false;
        }
        $cash = $this->cashDueToDriver();

        return $cash !== null && abs((float) $ack['amount'] - $cash) < 0.01;
    }

    /** Record the driver acknowledging they'll collect the cash on this job. */
    public function acknowledgeCashCollect(?User $by = null): void
    {
        $cash = $this->cashDueToDriver();
        if ($cash === null || $cash <= 0.001) {
            return;
        }
        $meta = $this->meta ?? [];
        $meta['cash_ack'] = [
            'amount' => round($cash, 2),
            'at' => now()->toIso8601String(),
            'by' => $by?->id,
        ];
        $this->forceFill(['meta' => $meta])->save();
    }

    /** When the driver acknowledged the cash reminder, or null. */
    public function cashCollectAckAt(): ?\Illuminate\Support\Carbon
    {
        $at = $this->meta['cash_ack']['at'] ?? null;

        return $at ? \Illuminate\Support\Carbon::parse($at) : null;
    }

    /**
     * Driver records the CASH they actually collected from the customer (£). Logs
     * a PAID cash transaction on the ledger so Paid/Due stays accurate (e.g. a £105
     * balance where the driver takes £90 leaves £15 still due), and reconciles the
     * headline status. Admin-side tracking only — the customer is NOT emailed (they
     * know what they handed over). Returns the created transaction, or null if £0.
     */
    public function recordCashCollected(float $amount, ?User $by = null): ?Payment
    {
        if ($amount <= 0) {
            return null;
        }
        // The driver's figure is THE amount they collected, not an extra amount on
        // top: pressing Record again corrects it instead of adding it again (three
        // taps on a £95 job read "£285 recorded", 22 Nov 2026).
        $existing = $this->payments()->where('method', 'cash')->where('status', 'paid')
            ->get()->filter(fn ($p) => ($p->meta['source'] ?? null) === 'driver')->sortByDesc('id')->values();
        if ($existing->isNotEmpty()) {
            $payment = $existing->first();
            $existing->slice(1)->each->delete();
            $payment->forceFill([
                'amount' => round($amount, 2),
                'paid_at' => now(),
                'meta' => array_merge((array) $payment->meta, array_filter(['by' => $by?->id], fn ($v) => $v !== null)),
            ])->save();
            $this->load('payments');
            $this->reconcilePaymentStatusFromTransactions();

            return $payment;
        }
        $payment = $this->payments()->create([
            'method' => 'cash',
            'amount' => round($amount, 2),
            'status' => 'paid',
            'paid_at' => now(),
            'meta' => array_filter([
                'name' => 'Cash to driver',
                'by' => $by?->id,
                'source' => 'driver',
            ], fn ($v) => $v !== null),
        ]);
        $this->load('payments');
        $this->reconcilePaymentStatusFromTransactions();

        return $payment;
    }

    /** Total cash the driver has recorded as collected on this job (£). */
    public function cashCollectedTotal(): float
    {
        return (float) $this->payments
            ->where('method', 'cash')
            ->where('status', 'paid')
            ->sum('amount');
    }

    /* ---- Child-seat collection ----------------------------------------------
     * A job carrying a child/booster/infant seat needs the driver to physically
     * pick the seat up from the office. The driver confirms on their link; until
     * they do, the office is nudged to make sure it isn't forgotten. */

    /** Whether the driver has confirmed they've collected the child seat(s). */
    public function childSeatsCollected(): bool
    {
        return isset($this->meta['child_seats_collected']['at']);
    }

    /** When the driver confirmed child-seat collection, or null. */
    public function childSeatsCollectedAt(): ?\Illuminate\Support\Carbon
    {
        $at = $this->meta['child_seats_collected']['at'] ?? null;

        return $at ? \Illuminate\Support\Carbon::parse($at) : null;
    }

    /** Record the driver confirming they've collected the child seat(s) from the office. */
    public function confirmChildSeatsCollected(?User $by = null): void
    {
        if (! $this->hasChildSeat()) {
            return;
        }
        $meta = $this->meta ?? [];
        $meta['child_seats_collected'] = [
            'at' => now()->toIso8601String(),
            'by' => $by?->id,
        ];
        $this->forceFill(['meta' => $meta])->save();
    }

    /**
     * Whether ANY driver on the job (lead or an extra car) has confirmed the
     * child seat is collected. Used by the office nudge so a multi-car job where
     * a different car carries the seat doesn't keep alerting.
     */
    public function anyChildSeatConfirmed(): bool
    {
        if ($this->childSeatsCollected()) {
            return true;
        }
        foreach ($this->extraDrivers() as $d) {
            if (isset($d['child_seats_collected']['at'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * ---- Driver job offer ---------------------------------------------------
     * A short brief the office can send to a driver to OFFER the job — the vital
     * info plus "Fare to you". The fare is the driver's pay (driverPay), set in
     * the payroll section, so the offer and the payroll figure always match. If
     * the pay isn't set yet the amount is left blank on purpose.
     */

    /**
     * The "Fare to you" line value — simply the driver's pay for the job, e.g.
     * "£130", or a blank placeholder until it's set. This is what the driver
     * earns; whether they collect cash on the day is a SEPARATE concern shown on
     * the driver link's collect line, so it's deliberately kept out of the offer.
     */
    public function driverOfferFare(): string
    {
        $pay = $this->driverPay();
        if ($pay === null) {
            return '£____'; // set the driver's pay to fill this in
        }

        return '£'.rtrim(rtrim(number_format($pay, 2), '0'), '.');
    }

    /** Luggage line for the offer, appending a pram/buggy etc. spotted in notes. */
    private function offerLuggageLine(): ?string
    {
        // Keep the office's own wording ("2 Suitcases"), not the normalised
        // "2 bags" — prefer the calendar/booking text, fall back to the breakdown.
        // But once the luggage was changed on the booking (office edit or an applied
        // customer change), the booking's own counts win, the same rule as the job page
        // header: CET-FC1A88 said "2 cases" on the page but "3 Suitcases" in the offer.
        [$cases, $hand] = $this->luggageCounts();
        if (! $this->calendarLuggageWins() && ($cases !== null || $hand !== null)) {
            $bits = array_filter([
                (int) $cases > 0 ? (int) $cases.' '.((int) $cases === 1 ? 'Suitcase' : 'Suitcases') : null,
                (int) $hand > 0 ? (int) $hand.' Hand Luggage' : null,
            ]);
            $luggage = $bits ? implode(' + ', $bits) : 'No luggage';
        } else {
            $luggage = trim((string) ($this->calendarField('Luggage')
                ?: ($this->meta['luggage_text'] ?? '')
                ?: $this->luggage
                ?: $this->luggageBreakdown()));
        }
        $haystack = strtolower(($this->special_requests ?? '').' '.($this->meta['luggage_text'] ?? ''));
        $extras = [];
        foreach (['pram' => 'Pram', 'buggy' => 'Buggy', 'pushchair' => 'Pushchair', 'stroller' => 'Stroller', 'wheelchair' => 'Wheelchair', 'golf' => 'Golf clubs'] as $kw => $label) {
            if (str_contains($haystack, $kw) && ! str_contains(strtolower($luggage), strtolower($label))) {
                $extras[] = $label;
            }
        }
        $parts = array_filter(array_merge([$luggage !== '' ? $luggage : null], $extras));

        return $parts ? implode(' + ', $parts) : null;
    }

    /** Child-seat line for the offer (customer's own, or the seats we provide). */
    private function offerChildSeatLine(): ?string
    {
        $notes = strtolower(($this->special_requests ?? '').' '.($this->meta['notes'] ?? ''));
        if (preg_match('/own (car ?)?seat|bringing (a |their )?(own )?(car ?)?seat/i', $notes)) {
            return 'Customer has own car seat';
        }

        return $this->displayChildSeats() ?: null;
    }

    /**
     * The full "Job Available" offer message for a driver — vital info + the fare
     * to the driver. Ready to copy or send on WhatsApp.
     */
    public function driverOfferMessage(): string
    {
        $firstLine = 'Job Available – '.($this->pickup_at?->format('d/m/y') ?? '');
        // Flag imminent jobs clearly — bold *TODAY* / *TOMORROW* (WhatsApp bold)
        // so the driver sees the urgency at a glance. Compared on the wallclock
        // date (no timezone conversion), matching the rest of this message and the
        // UK-local rule in the project guide.
        if ($this->pickup_at) {
            $pickupDate = $this->pickup_at->format('Y-m-d');
            if ($pickupDate === now()->format('Y-m-d')) {
                $firstLine .= ' *(TODAY)*';
            } elseif ($pickupDate === now()->addDay()->format('Y-m-d')) {
                $firstLine .= ' *(TOMORROW)*';
            }
        }
        $lines = [$firstLine];
        $lines[] = '';

        $pickup = $this->displayPickupAddress() ?: $this->pickup_address;
        $dropoff = $this->displayDropoffAddress() ?: $this->destination_address;
        // Include any via stops in order so the driver sees the true route, not a
        // direct A→B that hides a detour.
        $route = array_merge(
            [trim((string) $pickup)],
            $this->viaStops(),
            [trim((string) $dropoff)],
        );
        $lines[] = '📍 '.implode(' → ', array_filter($route));

        if ($this->pickup_at) {
            // 24-hour, with " AM" appended before noon so an early start reads
            // clearly (e.g. "08:00 AM", "14:30") — matches the reminder wording.
            $time = $this->pickup_at->format('H:i');
            $lines[] = '🕒 Pickup: '.($this->pickup_at->hour < 12 ? $time.' AM' : $time);
        }

        $pax = (int) $this->passengerCount();
        if ($pax > 0) {
            $lines[] = '👥 '.$pax.' '.\Illuminate\Support\Str::plural('Passenger', $pax);
        }

        if ($luggage = $this->offerLuggageLine()) {
            $lines[] = '🧳 '.$luggage;
        }
        if ($seat = $this->offerChildSeatLine()) {
            $lines[] = '👶 '.$seat;
        }
        if ($vehicle = $this->displayVehicleType()) {
            $lines[] = '🚐 '.$vehicle;
        }
        if ($this->isRibbonJob()) {
            $lines[] = '🎀 Ribbon job';
        }
        if ($this->hasWaitingTime()) {
            $lines[] = '⏳ Waiting time'.($this->waitingTimeLabel() ? ': '.$this->waitingTimeLabel() : ' on this job — see notes');
        }

        $lines[] = '💷 Fare to you: '.$this->driverOfferFare();

        // Any driver notes (office notes / special requests / calendar note) —
        // this is where waiting-time detail like "waiting at stop for Nathan" and
        // other instructions reach the driver. A note containing a phone number is
        // withheld (it would defeat masking) — the office handles it.
        // A number is blanked out of the note itself, so the rest of the instruction
        // still reaches the driver (it used to hide the WHOLE note, e.g. "Meet & greet
        // required" on CET-535316, because another note source held a number).
        if ($notes = $this->driverReadNotes()) {
            foreach ($this->notePhoneNumbers() as $num) {
                $notes = str_replace($num, '(number via the office)', $notes);
            }
            $lines[] = '';
            $lines[] = '📝 Notes: '.$notes;
        }

        return implode("\n", $lines);
    }

    /**
     * Whether the DRIVER has been paid in full for this job — drives the flag on
     * the bookings list so the office can see who still needs paying without
     * opening each booking. True for a cash job the customer settled directly, or
     * a pay figure that's been fully recorded as paid.
     */
    public function driverFullyPaid(): bool
    {
        if ($this->driverSettledByCustomer()) {
            return true; // cash — the driver already has it
        }

        $pay = $this->driverPay();

        return $pay !== null && ($this->driverPayRemaining() ?? 1) <= 0;
    }

    /**
     * ---- Payroll (driver pay per job) --------------------------------------
     * Stored in meta['payroll'] so no migration is needed:
     *   ['pay' => 45.00, 'paid' => 20.00, 'history' => [{amount, at, by, note}]]
     */

    /** What this job pays the driver, or null when not set yet. */
    public function driverPay(): ?float
    {
        $pay = $this->meta['payroll']['pay'] ?? null;

        return $pay !== null ? (float) $pay : null;
    }

    /**
     * The standard share of the fare the DRIVER keeps (default 90% — the company
     * takes 10% commission). Tunable via the `driver_pay_percent` setting.
     */
    public function driverPayPercent(): float
    {
        return (float) \App\Models\Setting::get('driver_pay_percent', 90);
    }

    /**
     * The STANDARD driver pay suggestion — the driver's share of the fare (default
     * 90%). Pre-filled in the payroll box so the office just clicks to confirm, or
     * types a different figure. Null when there's no fare to base it on.
     */
    public function suggestedDriverPay(): ?float
    {
        // Directors' Manchester Airport jobs (to or from MAN, executive saloon, Abdi or
        // Maj driving) pay a flat figure, default £95 — directors, 13 Nov 2026, to
        // recoup commission. Setting: director_man_pay.
        if ($this->isDirectorManchesterJob()) {
            return $this->directorManchesterPay();
        }

        // A discounted booking leaves driver pay for the office to set by hand: the
        // company absorbs the goodwill, so we don't auto-suggest 90% of a fare that
        // a voucher has already reduced. The payroll box stays blank for a manual figure.
        if (! empty($this->meta['discount'])) {
            return null;
        }

        $fare = $this->fareAmount();
        if ($fare === null || $fare <= 0) {
            return null;
        }

        // Multi-car job: the lead driver gets one car's share, not the whole fare.
        return round($fare / max(1, $this->vehicleCount()) * $this->driverPayPercent() / 100, 2);
    }

    /** The flat pay for a director's Manchester Airport job (default £95). */
    public function directorManchesterPay(): float
    {
        return (float) \App\Models\Setting::get('director_man_pay', 95);
    }

    /**
     * A Manchester Airport job (either direction) on an executive saloon driven by
     * one of the directors (Abdi or Maj — the non-third-party rotation drivers).
     */
    public function isDirectorManchesterJob(): bool
    {
        if (! $this->driver_id || $this->airportCode() !== 'MAN') {
            return false;
        }
        if (! ($this->vehicleType?->affects_rotation)) {
            return false; // executive saloons only (the cars the directors drive)
        }
        $profile = $this->driver?->driverProfile;

        return $profile !== null && ! $profile->is_third_party;
    }

    /**
     * Auto-fill the driver's pay with the standard 90% share when it hasn't been
     * set yet — so upcoming jobs already show the right "driver owed" in payroll
     * without the office confirming each one. NEVER overwrites a pay already on the
     * job (a minibus/V-Class cover job carries its own offered price), and leaves a
     * discounted job blank (suggestedDriverPay returns null). The office can still
     * change it on the booking or when offering the job. Returns true if it set one.
     */
    public function applyDefaultDriverPay(): bool
    {
        if ($this->driverPay() !== null) {
            // An AUTO figure with nothing paid yet follows the rule for whoever now
            // drives it (e.g. a director's flat Manchester pay once allocated).
            // A hand-typed / cover price is never touched.
            $auto = ($this->meta['payroll']['pay_auto'] ?? null) === true;
            $new = $auto && (float) $this->driverPaidAmount() <= 0.001 ? $this->suggestedDriverPay() : null;
            if ($new === null || abs($new - (float) $this->driverPay()) < 0.01) {
                return false;
            }
            $this->forceFill(['meta' => array_merge($this->meta ?? [], [
                'payroll' => array_merge($this->meta['payroll'] ?? [], ['pay' => $new, 'pay_auto' => true]),
            ])])->save();

            return true;
        }
        $pay = $this->suggestedDriverPay();
        if ($pay === null) {
            return false;
        }
        $this->forceFill(['meta' => array_merge($this->meta ?? [], [
            // pay_auto marks this as the automatic 90% figure (not a hand-typed
            // cover price), so a later price correction can safely recompute it.
            'payroll' => array_merge($this->meta['payroll'] ?? [], ['pay' => $pay, 'pay_auto' => true]),
        ])])->save();

        return true;
    }

    /**
     * Recompute the driver's pay to the standard share of the CURRENT fare — used
     * when the office corrects a job's price so the driver income follows the new
     * figure immediately. Only touches pay that is the AUTO figure (never a hand-
     * typed cover price) and that nothing has been paid against yet. Returns the
     * new pay, or null when it left the figure alone.
     */
    public function recomputeAutoDriverPay(?float $previousFare): ?float
    {
        $pay = $this->driverPay();
        $pct = $this->driverPayPercent();
        $flagged = ($this->meta['payroll']['pay_auto'] ?? null) === true;
        // Treat pay as auto when flagged, OR (for older jobs with no flag) when it
        // still equals the standard % of the fare it was set from.
        $looksAuto = $pay !== null && $previousFare !== null && $previousFare > 0
            && (abs($pay - round($previousFare * $pct / 100, 2)) < 0.01
                || abs($pay - round($previousFare / max(1, $this->vehicleCount()) * $pct / 100, 2)) < 0.01);

        if ((! $flagged && ! $looksAuto) || (float) $this->driverPaidAmount() > 0.001) {
            return null; // a manual/cover price, or money already handed over — leave it
        }

        $newPay = $this->suggestedDriverPay();
        $payroll = $this->meta['payroll'] ?? [];
        $payroll['pay'] = $newPay;           // may be null (e.g. discounted job)
        $payroll['pay_auto'] = $newPay !== null;
        $this->forceFill(['meta' => array_merge($this->meta ?? [], ['payroll' => $payroll])])->save();
        if ($this->hasExtraDrivers()) {
            $this->syncAutoCarPays(); // extra cars follow the new fare too
        }

        return $newPay;
    }

    /**
     * Settle everything still owed to the driver on THIS job in one go — the job
     * pay remaining plus any card tip owed — recorded as handed over now. Returns
     * the amount settled (0.0 when there was nothing to pay). Used by the per-job
     * "Mark paid" and the per-driver "Mark all paid".
     */
    public function settleDriverPayOwed(string $byName): float
    {
        $payRemaining = $this->driverPayRemaining() ?? 0.0;
        $tipRemaining = $this->cardTipsRemaining();
        $total = round($payRemaining + $tipRemaining, 2);
        if ($total <= 0.001) {
            return 0.0;
        }

        $payroll = $this->meta['payroll'] ?? ['pay' => null, 'paid' => 0, 'history' => []];
        if ($payRemaining > 0.001) {
            $payroll['paid'] = round(((float) ($payroll['paid'] ?? 0)) + $payRemaining, 2);
            $payroll['history'][] = ['amount' => round($payRemaining, 2), 'at' => now()->toDateTimeString(), 'by' => $byName, 'note' => 'Marked paid in full'];
        }
        if ($tipRemaining > 0.001) {
            $payroll['tips_paid'] = round(((float) ($payroll['tips_paid'] ?? 0)) + $tipRemaining, 2);
            $payroll['history'][] = ['amount' => round($tipRemaining, 2), 'at' => now()->toDateTimeString(), 'by' => $byName, 'note' => 'Card tip paid to driver'];
        }
        $this->forceFill(['meta' => array_merge($this->meta ?? [], ['payroll' => $payroll])])->save();

        return $total;
    }

    /** How much of the driver's pay has been handed over so far. */
    public function driverPaidAmount(): float
    {
        return (float) ($this->meta['payroll']['paid'] ?? 0);
    }

    /**
     * Every "Payment" line held for this booking: from ALL calendar-event rows
     * (a booking can have more than one, with differing text) and the booking's
     * own stored payment_text. Reading every source — not just one arbitrary
     * calendar row — is what makes the driver's collect amount deterministic and
     * safe: a stale/duplicate "Paid" copy can never hide a real "Cash Due" line.
     *
     * @return string[]
     */
    public function paymentLines(): array
    {
        $lines = [];
        // After the office edits the payment method/price, older calendar copies are
        // out of date: only the line written by the edit counts (QA 25 Nov 2026).
        $editedAt = filled($this->meta['payment_edited_at'] ?? null)
            ? \Illuminate\Support\Carbon::parse($this->meta['payment_edited_at']) : null;
        foreach ($this->calendarEvents as $event) {
            if ($editedAt && $event->updated_at && $event->updated_at->lt($editedAt)) {
                continue;
            }
            $v = $event->descriptionValue('Payment');
            if (filled($v)) {
                $lines[] = $v;
            }
        }
        if (filled($this->meta['payment_text'] ?? null)) {
            $lines[] = $this->meta['payment_text'];
        }

        return $lines;
    }

    /**
     * The cash the driver physically collects from the customer on the day, as a
     * number (e.g. 90.00 from "Deposit £10 Paid – £90 Cash Due"). Null when the
     * job is fully prepaid / card, i.e. there's nothing for the driver to collect.
     *
     * DETERMINISTIC & SAFE: it scans every payment source we hold and, when they
     * disagree, always favours COLLECTING (an explicit cash figure from any
     * source wins; the largest is taken) — so opening the link twice can never
     * flip between "Paid" and a cash amount, and it never under-collects.
     */
    /**
     * The office has marked this job's fare as already settled elsewhere (e.g.
     * the cash was taken on the outbound of a separately-booked return, or paid
     * up front) — so the driver collects nothing, whatever the payment lines say.
     */
    public function fareSettledElsewhere(): bool
    {
        return (bool) ($this->meta['fare_settled'] ?? false);
    }

    /**
     * The shareable driver link hides ALL Central Executive Transfers branding —
     * for jobs handed to outsourced/third-party drivers who shouldn't see who the
     * work is for. The job details, navigation and status buttons still work.
     */
    public function driverLinkUnbranded(): bool
    {
        return (bool) ($this->meta['driver_link_unbranded'] ?? false);
    }

    /**
     * An airport PICK-UP (arrival) on a cash job is paid UP FRONT — arrivals are
     * always prepaid, never collected in the car — so the driver collects nothing.
     * An office cash override (meta.payroll.cash_collected) can still force a
     * figure if a specific job really is collect-on-arrival.
     */
    public function isPrepaidAirportPickup(): bool
    {
        return $this->isAirportPickup()
            && $this->driverCollectsOnThisJob() // cash job (by method OR payment text)
            && ($this->meta['payroll']['cash_collected'] ?? null) === null;
    }

    /**
     * The OUTBOUND leg of a cash RETURN trip — the driver collects the WHOLE
     * round-trip fare here (the return/arrival leg is then prepaid). The outbound
     * leg carries the journey total (the return leg's price is null), so the cash
     * figure is already the full amount; this just lets us say so.
     */
    public function isOutboundOfCashReturn(): bool
    {
        return $this->journey_type === 'return'
            && ! $this->is_return_leg
            && ($this->payment_method?->value ?? null) === 'cash';
    }

    /**
     * ETO return pairs share the SAME reference except the last letter: "A" is the
     * outbound, "B" is the return (e.g. TJG2SDA ↔ TJG2SDB). Returns 'A' or 'B'
     * when this booking's ETO reference (external_reference) follows that
     * convention AND its sibling actually exists — otherwise null.
     */
    public function etoReturnLeg(): ?string
    {
        return $this->etoSibling() ? strtoupper(substr((string) $this->external_reference, -1)) : null;
    }

    /** True when this is the OUTBOUND (…A) leg of an ETO return pair. */
    public function isEtoReturnOutbound(): bool
    {
        return $this->etoReturnLeg() === 'A';
    }

    /** True when this is the RETURN (…B) leg of an ETO return pair. */
    public function isEtoReturnLeg(): bool
    {
        return $this->etoReturnLeg() === 'B';
    }

    /**
     * The other leg of an ETO return pair — the booking whose ETO reference is
     * identical except the final A/B letter. Null when this reference doesn't end
     * in A/B or the sibling doesn't exist. Memoised.
     */
    public function etoSibling(): ?self
    {
        if ($this->etoSiblingLoaded) {
            return $this->etoSiblingCache;
        }
        $this->etoSiblingLoaded = true;

        $match = null;
        $ref = trim((string) $this->external_reference);
        $last = strtoupper(substr($ref, -1));
        if (strlen($ref) >= 2 && in_array($last, ['A', 'B'], true)) {
            $base = substr($ref, 0, -1);
            $sibling = $base.($last === 'A' ? 'B' : 'A');
            $match = static::query()
                ->where('id', '!=', $this->id)
                ->whereNotIn('status', [BookingStatus::Cancelled->value, BookingStatus::NoShow->value])
                ->where(function ($q) use ($sibling) {
                    $q->where('external_reference', $sibling)
                        ->orWhere('external_reference', strtolower($sibling))
                        ->orWhere('external_reference', strtoupper($sibling));
                })
                ->first();
        }

        return $this->etoSiblingCache = $match;
    }

    /**
     * When THIS is a cash airport DEPARTURE (drop-off), the matching cash airport
     * RETURN (arrival) for the same customer — booked as a separate one-way job.
     * Airport arrivals are prepaid, so the driver collects the return's fare on
     * the OUTBOUND leg too. Matched conservatively (same customer, same airport,
     * cash, an arrival, within a 30-day window) and only when there's exactly ONE
     * candidate — never guess a combined figure. Null otherwise. Memoised.
     */
    public function pairedAirportReturn(): ?self
    {
        if ($this->pairedReturnLoaded) {
            return $this->pairedReturnCache;
        }
        $this->pairedReturnLoaded = true;

        $match = null;
        $code = $this->airportCode();
        // Last 9 digits of the contact number — matches across 0.../+44... formats.
        $tail = substr(preg_replace('/\D/', '', (string) $this->customerContactNumber()), -9);
        if ($code
            && ! $this->isAirportPickup()          // this is an airport DEPARTURE
            && $this->driverCollectsOnThisJob()    // a cash job (by method OR text)
            && $this->pickup_at
            && ($this->customer_id || $tail !== '')) {
            $candidates = static::query()
                ->where('id', '!=', $this->id)
                ->whereNotIn('status', [BookingStatus::Cancelled->value, BookingStatus::NoShow->value])
                ->whereBetween('pickup_at', [$this->pickup_at->copy()->subDay(), $this->pickup_at->copy()->addDays(30)])
                ->where(function ($q) use ($tail) {
                    $q->where('customer_id', $this->customer_id);
                    if ($tail !== '') {
                        $q->orWhereHas('customer', fn ($c) => $c->where('phone', 'like', '%'.$tail));
                    }
                })
                ->get()
                ->filter(fn (self $b) => $b->isAirportPickup()
                    && $b->airportCode() === $code
                    && $b->driverCollectsOnThisJob()
                    && (float) ($b->final_price ?? $b->quoted_price ?? 0) > 0);

            $match = $candidates->count() === 1 ? $candidates->first() : null;
        }

        return $this->pairedReturnCache = $match;
    }

    /**
     * The return booking whose fare is collected on THIS (outbound) leg: the ETO
     * A/B sibling first (an exact link), else the cash airport-return heuristic
     * for separately-booked one-ways with no ETO reference.
     */
    public function pairedReturnForCollection(): ?self
    {
        if ($this->isEtoReturnOutbound()) {
            return $this->etoSibling();
        }
        // Office-matched pair: the OUTBOUND collects the whole round trip's cash
        // (one payment from the customer on the day), so combine the return's cash
        // here. Driver PAY is separate and per-leg — see driverPay().
        if ($this->linked_booking_id && ! $this->is_return_leg) {
            $linked = $this->linkedBooking;
            if ($linked && ! empty($linked->meta['matched_return'])) {
                return $linked;
            }
            // Its own RETURN LEG (a return booked in one go on the office form or the
            // website, refs …A/…B). The return leg never collects, so its cash MUST be
            // collected here or nobody takes it (QA 25 Nov 2026: a £60+£60 cash return
            // showed £60 on the outbound and "collect nothing" on the return).
            if ($linked && $linked->is_return_leg && (int) $linked->linked_booking_id === (int) $this->id
                && ! in_array($linked->status?->value, ['cancelled', 'no_show', 'declined'], true)) { // a cancelled return isn't collected
                return $linked;
            }
        }
        // Only heuristic-pair when this booking isn't itself an ETO return leg.
        return $this->etoReturnLeg() === null ? $this->pairedAirportReturn() : null;
    }

    /**
     * The CASH the driver collects for the paired return on the outbound — the
     * return's cash BALANCE (deposits already paid excluded), not its gross fare.
     * A "£150 fare, £15 deposit paid, £135 cash" return contributes £135, so the
     * outbound total is right (£125 + £135 = £260, never £275). 0 when no match.
     */
    public function pairedReturnFare(): float
    {
        $paired = $this->pairedReturnForCollection();

        return $paired ? $paired->parseCashBalance() : 0.0;
    }

    /**
     * The cash the driver collects from the customer. On the OUTBOUND of a cash
     * return this is the WHOLE round trip — this leg's own fare PLUS the matching
     * return's fare. The RETURN (…B) leg collects nothing (taken on the outbound).
     */
    public function cashDueToDriver(): ?float
    {
        // The return (…B) leg of an ETO return collects nothing on the day — the
        // whole fare is taken on the outbound. Only an office override can put cash
        // back on it.
        if ($this->isEtoReturnLeg() && ($this->meta['payroll']['cash_collected'] ?? null) === null) {
            return null;
        }

        $own = $this->ownCashDueToDriver();

        // Combine the paired return's fare ONLY when THIS leg genuinely collects
        // cash. A CARD/account job collects nothing (own === null) — pairing must
        // never turn it into a cash job, or the business would wrongly look
        // "settled" and stop owing the driver.
        if ($own !== null && $own > 0.001) {
            $paired = $this->pairedReturnFare();
            if ($paired > 0) {
                return round($own + $paired, 2);
            }
        }

        return $own;
    }

    /**
     * The cash the driver collects on THIS booking's own fare (before pairing).
     * The public cashDueToDriver() adds the matching airport return's fare on the
     * outbound, so the driver collects the whole round trip in one go.
     */
    private function ownCashDueToDriver(): ?float
    {
        // Manually flagged as settled elsewhere → the driver collects nothing.
        if ($this->fareSettledElsewhere()) {
            return null;
        }

        // An office-confirmed/corrected amount always wins over everything else.
        // (This is how a genuinely fully-prepaid cash job is set to £0, and the
        // only way to put a cash figure on a return leg.)
        $override = $this->meta['payroll']['cash_collected'] ?? null;
        if ($override !== null) {
            return (float) $override;
        }

        // A cash airport pickup is prepaid — nothing to collect on the day.
        if ($this->isPrepaidAirportPickup()) {
            return null;
        }

        // A RETURN leg collects nothing: the whole round trip's cash is taken once,
        // on the outbound leg — whoever drives the return, the customer has already
        // paid it all to the outbound driver. (That's why the calendar shows no
        // money emoji on a return.) Only the office override above can put cash on a
        // return (the rare collect-on-the-return case).
        if ($this->is_return_leg) {
            return null;
        }

        // The business took the money itself (e.g. card tapped in the car), so the
        // driver collects nothing from the customer.
        if ($this->businessCollectedCash()) {
            return null;
        }

        return $this->parseCashBalance() ?: null;
    }

    /**
     * The cash the customer still OWES on this booking (the balance, with any
     * deposit already paid excluded), parsed from its payment text — NO leg-type
     * suppression. Used two ways: ownCashDueToDriver() applies the suppression
     * rules then falls back to this; pairedReturnFare() uses it directly on the
     * matching return so the driver collects the return's CASH BALANCE, not its
     * gross fare. Returns 0.0 when nothing is clearly owed in cash.
     *
     * Why this matters: a return of "Deposit £15 Paid, Balance £135 (Cash)" has a
     * gross fare of £150 but only £135 to collect. Adding the £150 fare to the
     * outbound over-charged the customer (£275 instead of £260).
     */
    /**
     * A deposit the office has recorded on the booking as PAID (meta['deposit']),
     * in £. 0 when none is recorded or it isn't marked paid. This is the structured,
     * authoritative deposit — set on the booking edit form — as opposed to a deposit
     * merely mentioned in a payment line.
     */
    public function depositPaidAmount(): float
    {
        $d = $this->meta['deposit'] ?? null;
        if (! is_array($d) || empty($d['paid'])) {
            return 0.0;
        }

        return round(max(0.0, (float) ($d['amount'] ?? 0)), 2);
    }

    /** The deposit recorded on the booking (amount + paid), whether or not paid. */
    public function depositAmount(): float
    {
        return round(max(0.0, (float) ($this->meta['deposit']['amount'] ?? 0)), 2);
    }

    /**
     * What the customer has already paid towards the fare: a recorded deposit, or on a
     * cash job the fare minus the cash balance the payment lines leave (so a "Deposit £15
     * Paid, Balance £135 Cash" from ETO/the calendar counts £15). Used to rewrite the
     * payment line after an edit without losing a deposit (review 25 Nov 2026).
     */
    public function paidTowardsFare(): float
    {
        $fare = $this->final_price ?? $this->quoted_price;
        $paid = $this->depositPaidAmount();
        if (($this->payment_method?->value ?? null) === 'cash' && $fare !== null) {
            $paid = max($paid, (float) $fare - $this->parseCashBalance());
        } else {
            foreach ($this->paymentLines() as $line) {
                if (preg_match('/deposit\D*£\s?([\d,]+(?:\.\d{1,2})?)/i', $line, $dep)) {
                    $paid = max($paid, (float) str_replace(',', '', $dep[1]));
                }
            }
        }

        return round(max(0.0, $paid), 2);
    }

    private function parseCashBalance(): float
    {
        $isCashJob = ($this->payment_method?->value ?? null) === 'cash';
        $fare = $this->final_price ?? $this->quoted_price;

        // An office-recorded PAID deposit is authoritative: on a cash job the driver
        // collects the balance (fare − deposit), overriding whatever the payment text
        // says. A £150 fare with a £15 deposit recorded must bill £135, not £150.
        $recordedDeposit = $this->depositPaidAmount();
        if ($isCashJob && $fare !== null && $recordedDeposit > 0) {
            return round(max(0.0, (float) $fare - $recordedDeposit), 2);
        }

        // Parse every payment line we hold, gathering any explicit cash-to-collect
        // figures and any deposit figures.
        $cashAmounts = [];
        $deposits = [];
        foreach ($this->paymentLines() as $line) {
            // A bare "£320 Balance Pending" is NOT cash (may be a card balance);
            // an explicit CASH/collect word is required.
            if (preg_match('/£\s?([\d,]+(?:\.\d{1,2})?)\s*(?:cash due|cash|to collect|collect)/i', $line, $m)
                || preg_match('/(?:cash|collect)[^£]*£\s?([\d,]+(?:\.\d{1,2})?)/i', $line, $m)) {
                $cashAmounts[] = (float) str_replace(',', '', $m[1]);
            }
            if (preg_match('/deposit\D*£\s?([\d,]+(?:\.\d{1,2})?)/i', $line, $dep)) {
                $deposits[] = (float) str_replace(',', '', $dep[1]);
            }
        }

        // 1) An explicit cash figure in ANY source → take the largest. Never let
        //    a stale "Paid" copy make the driver under-collect.
        if ($cashAmounts) {
            return max($cashAmounts);
        }

        // 2) Deposit paid on a CASH job with a known fare → the balance is cash:
        //    fare − the smallest deposit seen (i.e. the most that could be owed).
        //    Covers a wrapped/truncated line where the cash amount was lost.
        if ($isCashJob && $fare && $deposits) {
            $deposit = min($deposits);
            if ((float) $fare > $deposit) {
                return round((float) $fare - $deposit, 2);
            }
        }

        // 3) It IS a cash job → the driver collects cash. Default to the whole
        //    fare when nothing more specific was found. NOT gated on
        //    payment_status: a deposit-paid cash job is wrongly stamped "paid" on
        //    import, and that must never read as "collect nothing". If a cash job
        //    was genuinely prepaid in full, the office sets the confirmed cash to
        //    £0 (the override above), which is the only thing that suppresses it.
        if ($isCashJob && $fare) {
            return (float) $fare;
        }

        // 4) Non-cash job with no cash figure anywhere → nothing to collect.
        return 0.0;
    }

    /**
     * The rare 0.01%: a job set up as cash where the customer actually paid the
     * BUSINESS by card (e.g. tapped a card in the car). The business collected
     * the money, so it owes the driver their pay — this job is NOT settled with
     * the driver. Set by the office from the booking's payroll section.
     */
    public function businessCollectedCash(): bool
    {
        // A fare paid online via Square went straight to the business, so the
        // driver must NOT also collect it in the car (that would double-charge the
        // customer). The business holds the money and settles the driver via
        // payroll — exactly the "company collected" case. Only when the card has
        // covered the fare: a part payment (a £10 deposit link on a £105 cash job)
        // leaves the balance for the driver to collect (fare − deposit), never £0.
        return (bool) ($this->meta['payroll']['company_collected'] ?? false)
            || (filled($this->meta['square_payment'] ?? null) && $this->onlinePaymentCoversFare());
    }

    /** The office has eyeballed/confirmed the cash the driver collects. */
    public function cashConfirmed(): bool
    {
        return (bool) ($this->meta['payroll']['cash_confirmed'] ?? false);
    }

    /**
     * Cash jobs settle themselves: the customer hands the balance straight to the
     * driver, so the driver already has their pay and the BUSINESS owes nothing.
     * Covers pure-cash jobs AND part-deposit/cash jobs ("… £90 Cash Due"). Only a
     * job paid entirely by CARD/account to the company leaves the business owing —
     * including a cash job the office has flagged as paid-by-card-to-the-business.
     */
    public function driverSettledByCustomer(): bool
    {
        if ($this->businessCollectedCash()) {
            return false;
        }

        return ($this->payment_method?->value ?? null) === 'cash'
            || $this->cashDueToDriver() !== null;
    }

    /**
     * What the BUSINESS still owes the driver for this job (never negative).
     * For cash jobs this is always 0 — the customer paid the driver directly,
     * nothing is sent from the business.
     */
    public function driverPayRemaining(): ?float
    {
        $pay = $this->driverPay();
        if ($pay === null) {
            return null;
        }
        if ($this->driverSettledByCustomer()) {
            return 0.0;
        }

        return max(0, round($pay - $this->driverPaidAmount(), 2));
    }

    /**
     * What this job costs the business in driver earnings — for the profit view.
     * On a cash job the driver keeps the cash they collect, so THAT is the cost
     * (plus any extra the business pays on top); on a card/account job the cost
     * is just the driver pay the business hands over. So fare − driverCost lands
     * on the business's real margin (a cash job nets the deposit it kept).
     */
    public function driverCost(): float
    {
        $pay = $this->driverPay() ?? 0.0;

        // Extra cars on a multi-car job are paid by the business too — a 3-car
        // wedding costs three drivers, not one. Include them so the margin isn't
        // overstated (the fare covers the whole job, so all its driver pay counts).
        $extras = array_sum(array_map(
            fn ($d) => (float) ($d['pay'] ?? 0),
            $this->extraDrivers()
        ));

        // A cash job: the driver keeps their PAY out of the cash and hands back the
        // rest (Cash & pay settles the difference), so the cost is the pay, not cash +
        // pay (QA 25 Nov 2026: £120 fare, £108 pay showed a £228 cost). With no pay
        // set yet, the cash they keep is the best measure of the cost.
        if ($this->driverSettledByCustomer() && $pay <= 0) {
            return round(($this->cashDueToDriver() ?? 0.0) + $extras, 2);
        }

        return round($pay + $extras, 2);
    }

    /** @return array<int, array{amount: float, at: string, by: ?string, note: ?string}> */
    public function driverPayHistory(): array
    {
        return $this->meta['payroll']['history'] ?? [];
    }

    /**
     * ---- Tips (driver gratuities per job) ----------------------------------
     * Stored in their OWN table (booking_tips) so a sync rewriting meta can never
     * wipe them. Tips are the DRIVER's, on top of job pay: a cash tip is already
     * in the driver's hand; a card tip is collected by the company and owed.
     */
    public function tipEntries(): HasMany
    {
        return $this->hasMany(BookingTip::class);
    }

    /**
     * Tip rows shaped for the views (newest last), from the ledger.
     *
     * @return array<int, array{amount: float, method: string, at: string, by: ?string, note: ?string}>
     */
    public function tips(): array
    {
        return $this->tipEntries()->orderBy('id')->get()->map(fn (BookingTip $t) => [
            'amount' => (float) $t->amount,
            'method' => $t->method,
            'at' => (string) $t->created_at,
            'by' => $t->logged_by,
            'note' => $t->note,
        ])->all();
    }

    /** Every tip on this job, cash + card. */
    public function tipsTotal(): float
    {
        // Use the eager-loaded rows when the page loaded them (payroll lists made one
        // SUM query per job — QA 25 Nov 2026).
        if ($this->relationLoaded('tipEntries')) {
            return round((float) $this->tipEntries->sum('amount'), 2);
        }

        return round((float) $this->tipEntries()->sum('amount'), 2);
    }

    /** Tips by method — 'cash' the driver already holds, 'card' the company collected. */
    public function tipsTotalBy(string $method): float
    {
        if ($this->relationLoaded('tipEntries')) {
            return round((float) $this->tipEntries->where('method', $method)->sum('amount'), 2);
        }

        return round((float) $this->tipEntries()->where('method', $method)->sum('amount'), 2);
    }

    /** Card tips are collected by the company, so they're owed to the driver. */
    public function cardTipsOwed(): float
    {
        return $this->tipsTotalBy('card');
    }

    /**
     * The customer told us (from the tip page) they've already tipped the driver
     * in cash. We don't know the amount, so nothing is logged as a tip — this is
     * just a flag so the office can confirm/log it with the driver if they want.
     */
    public function noteCustomerCashTip(): void
    {
        $this->forceFill(['meta' => array_merge($this->meta ?? [], [
            'customer_cash_tip_noted' => now()->toIso8601String(),
        ])])->save();
    }

    /** When (if ever) the customer said they'd left a cash tip, else null. */
    public function customerCashTipNotedAt(): ?\Illuminate\Support\Carbon
    {
        $at = $this->meta['customer_cash_tip_noted'] ?? null;

        return $at ? \Illuminate\Support\Carbon::parse($at) : null;
    }

    /** Card tips already handed to the driver (paid out on top of job pay). */
    public function cardTipsPaid(): float
    {
        return round((float) ($this->meta['payroll']['tips_paid'] ?? 0), 2);
    }

    /** Card tips STILL owed — total card tips the company holds, minus what's been paid out. */
    public function cardTipsRemaining(): float
    {
        return round(max(0.0, $this->cardTipsOwed() - $this->cardTipsPaid()), 2);
    }

    /**
     * The driver's TOTAL still owed for this job: job pay not yet handed over PLUS
     * card tips not yet paid out. Cash tips are excluded — they're already in the
     * driver's hand. This is the single figure "Mark paid in full" settles, so a
     * card tip flows into the driver's earnings for the job rather than sitting
     * to one side.
     */
    public function driverJobRemaining(): float
    {
        return round(($this->driverPayRemaining() ?? 0.0) + $this->cardTipsRemaining(), 2);
    }

    /** Log a tip against this job (cash or card). Returns the new ledger row. */
    public function logTip(float $amount, string $method, ?string $note = null, ?string $loggedBy = null, string $source = 'manual', ?string $squarePaymentId = null): BookingTip
    {
        return $this->tipEntries()->create([
            'amount' => round($amount, 2),
            'method' => $method,
            'source' => $source,
            'note' => $note,
            'logged_by' => $loggedBy,
            'square_payment_id' => $squarePaymentId,
        ]);
    }

    /**
     * A secret token for the customer TIP link (no login). Stored in a dedicated
     * indexed column (reliable) with a meta copy for back-compat, and generated
     * once — a shared link stays valid. Mirrors driverLinkToken().
     */
    public function tipToken(): string
    {
        // Prefer the indexed column; fall back to any legacy meta token so links
        // already sent keep working.
        if (filled($this->tip_token ?? null)) {
            return $this->tip_token;
        }

        // Short, clean token — this goes in a message a customer sees, so keep
        // the URL tidy. 10 url-safe chars is ~8×10^17 combinations: unguessable
        // for a tip link, and the worst case if one were guessed is a stranger
        // tipping a random driver.
        $token = $this->meta['tip_token'] ?? \Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(10));

        $updates = ['meta' => array_merge($this->meta ?? [], ['tip_token' => $token])];
        if (\Illuminate\Support\Facades\Schema::hasColumn('bookings', 'tip_token')) {
            $updates['tip_token'] = $token; // migrate/store on the indexed column
        }
        $this->forceFill($updates)->save();

        return $token;
    }

    /** The full customer tip-link URL. */
    public function tipUrl(): string
    {
        return route('tip.show', $this->tipToken());
    }

    /** Resolve a booking from a tip token, or null. Bulletproof: never misses. */
    public static function byTipToken(string $token): ?self
    {
        $token = trim($token);
        if ($token === '') {
            return null;
        }

        // Indexed column first (fast, reliable).
        try {
            if ($booking = static::where('tip_token', $token)->first()) {
                return $booking;
            }
        } catch (\Throwable) {
            // column not migrated yet — fall through to the meta lookup
        }

        // Legacy meta JSON lookup for links stored before the column existed.
        try {
            if ($booking = static::where('meta->tip_token', $token)->first()) {
                return $booking;
            }
        } catch (\Throwable) {
            // JSON query unsupported/odd on this DB — fall through to the scan.
        }

        // Safety net: scan bookings that carry a tip token and match in PHP, so a
        // valid link can never fail to resolve because of a JSON-query quirk.
        return static::whereNotNull('meta->tip_token')->get()
            ->first(fn ($b) => ($b->meta['tip_token'] ?? null) === $token);
    }

    /**
     * Log a card tip that came in through Square, keyed by the Square payment id
     * so a re-delivered webhook never double-counts. Returns true if it was newly
     * recorded, false if it was already logged.
     */
    /**
     * Mark the fare PAID from a Square card payment (web-widget checkout).
     * Idempotent by Square payment id held in meta, so a repeated webhook can't
     * double-record. Returns true when it actually marked it paid.
     */
    /**
     * Which company's Square account takes this booking's fare payment. A customer
     * who asked for a VAT invoice is billed by Central Executive TRANSFERS (VAT
     * registered); everyone else (no VAT added) is taken by the sister company
     * Central Executive CHAUFFEURS — the money lands in that account. Falls back to
     * transfers when the sister account isn't configured, so nothing breaks. The
     * customer-facing branding is identical either way.
     */
    public function billingEntity(): string
    {
        // A value stored at creation wins (so it never changes under a booking).
        $stored = $this->meta['billing_entity'] ?? null;
        if ($stored === 'transfers' || $stored === 'chauffeurs') {
            return $stored;
        }

        $noVat = ! (bool) ($this->meta['vat_invoice_requested'] ?? false);
        // The sister entity (Central Executive Transfers PVT LTD) is ready once its
        // payment provider is configured: Stripe (the current provider) or the
        // legacy Square sister account. Falls back to the VAT company otherwise.
        $stripeReady = filled(\App\Models\Setting::get('stripe_secret_key') ?: config('services.stripe.secret_key'));
        $squareSisterReady = filled(config('services.square_chauffeurs.access_token'))
            && filled(config('services.square_chauffeurs.location_id'));

        return ($noVat && ($stripeReady || $squareSisterReady)) ? 'chauffeurs' : 'transfers';
    }

    /**
     * The email address this booking's confirmations/links/invoices send FROM —
     * kept SEPARATE per company. The VAT company (transfers) sends from its own
     * address; the non-VAT sister (chauffeurs / PVT LTD) sends from the PVT
     * address, but ONLY once PVT sending has been set up and enabled in Settings
     * (so nothing breaks before the PVT mailbox exists). Otherwise it falls back
     * to the main address.
     */
    public function senderAddress(): string
    {
        return $this->senderAddressFor($this->billingEntity() === 'chauffeurs');
    }

    /**
     * The from-address for an email, given whether it's billed by the NON-VAT
     * sister company (PVT LTD): its own address once PVT sending is enabled, else
     * the main company address. Takes the PVT decision explicitly so a cover
     * invoice (whose PVT status comes from its payment provider, not the booking's
     * billing entity) can route the same way.
     */
    public function senderAddressFor(bool $pvt): string
    {
        $main = (string) (config('cet.company.email') ?: config('mail.from.address'));

        if ($pvt && \App\Models\Setting::get('mail_pvt_enabled', false)) {
            $address = (string) (\App\Models\Setting::get('mail_pvt_from_address') ?: config('cet.company_novat.email'));

            return $address !== '' ? $address : $main;
        }

        return $main;
    }

    /**
     * Which bank account this job's money ACTUALLY landed in — for paying drivers
     * from the right account. PVT LTD/Stripe only went live on
     * config('cet.pvt_live_from') (25 Oct 2026), so:
     *  1. a real online payment decides it: Stripe → PVT LTD, Square → Ltd (Tide);
     *  2. else cash → the driver holds it; account/VAT → Ltd;
     *  3. else ETO-taken, or booked before PVT went live → Ltd; booked after → PVT.
     *
     * @return array{key: string, label: string, why: string}
     */
    public function moneyAccount(): array
    {
        $ltd = fn (string $why) => ['key' => 'ltd', 'label' => 'Ltd (Tide)', 'why' => $why];
        $pvt = fn (string $why) => ['key' => 'pvt', 'label' => 'PVT LTD', 'why' => $why];

        // 1. A real (not hand-marked) online payment: where it went is a fact.
        $history = $this->meta['square_payment']['history'] ?? (isset($this->meta['square_payment']['id']) ? [$this->meta['square_payment']] : []);
        $real = array_values(array_filter((array) $history, fn ($h) => ! str_starts_with((string) ($h['id'] ?? ''), 'MANUAL-')));
        if ($real !== []) {
            $last = end($real);
            $id = (string) ($last['id'] ?? '');
            $isStripe = ($last['entity'] ?? null) === 'chauffeurs' || str_starts_with($id, 'cs_') || str_starts_with($id, 'pi_');

            return $isStripe ? $pvt('paid by Stripe') : $ltd('paid by Square');
        }

        // 2. No online payment.
        $method = $this->payment_method?->value ?? null;
        if ($method === \App\Enums\PaymentMethod::Cash->value) {
            return ['key' => 'cash', 'label' => 'Cash', 'why' => 'customer paid the driver in cash'];
        }
        if ($method === \App\Enums\PaymentMethod::Account->value || $this->vatInvoiceRequested()) {
            return $ltd('VAT / account job');
        }

        // 3. By when it was booked.
        if (filled($this->source_system)) {
            return $ltd('taken through '.strtoupper((string) $this->source_system));
        }
        $liveFrom = \Illuminate\Support\Carbon::parse((string) config('cet.pvt_live_from', '2026-10-25'), config('app.timezone'))->startOfDay();
        if ($this->created_at && $this->created_at->lt($liveFrom)) {
            return $ltd('booked before PVT/Stripe went live ('.$liveFrom->format('j M').')');
        }

        return $pvt('non-VAT, booked after '.$liveFrom->format('j M'));
    }

    /**
     * The office inbox that gets this booking's office notifications ("New
     * booking", "Payment received"). A NON-VAT booking goes to the PVT LTD inbox
     * once PVT email is switched on in Settings — so each company's bookings are
     * received in its own mailbox — else the main ops inbox.
     */
    public function officeInbox(): ?string
    {
        $main = trim((string) config('cet.ops_email')) ?: null;

        if ($this->billingEntity() === 'chauffeurs' && \App\Models\Setting::get('mail_pvt_enabled', false)) {
            $pvt = trim((string) (\App\Models\Setting::get('mail_pvt_from_address') ?: config('cet.company_novat.email')));

            return $pvt !== '' ? $pvt : $main;
        }

        return $main;
    }

    /** The display name shown to customers on emails (the brand, for both companies). */
    public function senderName(): string
    {
        return (string) (config('mail.from.name') ?: config('cet.company.name', 'Central Executive Transfers'));
    }

    /**
     * True when this booking's emails should go through the PVT LTD company's OWN
     * mailer (e.g. its Google Workspace) rather than the VAT company's sender — so
     * the two companies' email stays fully separate. Only once PVT sending is
     * enabled and its mailer is configured.
     */
    public function usesPvtMailer(): bool
    {
        return $this->pvtMailer() !== null;
    }

    /** The PVT mailer name for THIS booking (gmail / pvt), or null. */
    public function pvtMailer(): ?string
    {
        return $this->pvtMailerFor($this->billingEntity() === 'chauffeurs');
    }

    /**
     * Whether to send through the PVT LTD company's OWN mailer for a given PVT
     * decision — true only once PVT sending is enabled and set up, so nothing
     * breaks before that. Takes the decision explicitly for cover invoices (PVT
     * status from the payment provider, not the billing entity).
     */
    public function usesPvtMailerFor(bool $pvt): bool
    {
        return $this->pvtMailerFor($pvt) !== null;
    }

    /**
     * Which mailer the PVT company sends through: the Gmail API ('gmail',
     * preferred — works where the host blocks SMTP) when it's set up, else the
     * SMTP 'pvt' mailer, else null (nothing special → the default main mailer).
     * Only ever returns a mailer once PVT sending is switched on.
     */
    public function pvtMailerFor(bool $pvt): ?string
    {
        if (! $pvt || ! \App\Models\Setting::get('mail_pvt_enabled', false)) {
            return null;
        }
        // Prefer Resend (HTTPS, simplest — no Google Cloud), then the Gmail API,
        // then SMTP, else the default main mailer.
        if (app(\App\Services\Mail\ResendClient::class)->configured()) {
            return 'resend';
        }
        if (app(\App\Services\Mail\GmailApiClient::class)->configured()) {
            return 'gmail';
        }
        if (filled(\App\Models\Setting::get('mail_pvt_host'))) {
            return 'pvt';
        }

        return null;
    }

    /**
     * Was the latest recorded payment entered by the OFFICE — a hand "Mark paid"
     * (MANUAL-…) or a ledger payment settling a whole trip (GRP-…), including the
     * other legs it settled (…-L{id}) — rather than taken online? The customer is
     * never auto-emailed for these; the office sends that copy by hand.
     */
    public function latestPaymentIsOfficeRecorded(): bool
    {
        $id = (string) ($this->meta['square_payment']['id'] ?? '');

        return str_starts_with($id, 'MANUAL-') || str_starts_with($id, 'GRP-');
    }

    /**
     * Fold hand "Mark paid" placeholders (MANUAL-…) into the real provider
     * payments that later confirm them. Walks the history in order: each real
     * payment absorbs earlier manual entries up to its own amount, and any
     * "email sent for" markers pointing at an absorbed entry move to the real
     * payment. Returns the cleaned history; updates $meta's email markers.
     *
     * @param  array<int, array<string, mixed>>  $history
     * @param  array<string, mixed>  $meta
     * @return array<int, array<string, mixed>>
     */
    public static function absorbManualPayments(array $history, array &$meta): array
    {
        $isManual = fn ($h) => str_starts_with((string) ($h['id'] ?? ''), 'MANUAL-');
        $firstId = (string) ($history[0]['id'] ?? '');
        $kept = [];
        $pending = []; // manual entries not yet confirmed
        foreach ($history as $h) {
            if ($isManual($h)) {
                $pending[] = $h;

                continue;
            }
            $budget = (float) ($h['amount'] ?? 0) + 0.01;
            $absorbed = [];
            while ($pending && (float) ($pending[0]['amount'] ?? 0) <= $budget) {
                $m = array_shift($pending);
                $budget -= (float) ($m['amount'] ?? 0);
                $absorbed[] = (string) ($m['id'] ?? '');
            }
            if ($absorbed) {
                foreach (['paid_email_sent' => 'paid_email_for', 'office_email_paid_sent' => 'office_email_paid_for'] as $sent => $for) {
                    // No marker = sent for the first recorded payment (see BookingStatusService).
                    $sentFor = (string) ($meta[$for] ?? $firstId);
                    if (! empty($meta[$sent]) && in_array($sentFor, $absorbed, true)) {
                        $meta[$for] = (string) $h['id'];
                    }
                }
                $h['confirms'] = $absorbed;
            }
            $kept[] = $h;
        }

        return array_values(array_merge($kept, $pending));
    }

    public function markFarePaid(string $paymentId, float $amount, ?string $entity = null): bool
    {
        $meta = $this->meta ?? [];
        $prev = $meta['square_payment'] ?? null;
        // Every payment this booking has taken online. A booking re-priced after
        // paying can take a SECOND payment (the balance) — it must add to what was
        // paid, never overwrite it (£55 + £45 = £100 paid, not £45).
        $history = $prev['history'] ?? ($prev ? [array_intersect_key($prev, array_flip(['id', 'amount', 'at', 'entity']))] : []);
        if (in_array($paymentId, array_column($history, 'id'), true)) {
            return false; // already recorded
        }
        $entry = array_filter([
            'id' => $paymentId,
            'amount' => round($amount, 2),
            'at' => now()->toIso8601String(),
            // Which company's Square/Stripe account received the money (transfers/chauffeurs).
            'entity' => $entity ?? ($prev['entity'] ?? null),
        ], fn ($v) => $v !== null);
        $history[] = $entry;
        // A real Stripe/Square payment arriving for a booking the office already
        // MARKED PAID by hand is the same money, not a second payment — it
        // replaces the manual placeholder (and the emails already sent for it
        // count as sent for this payment), so nobody is emailed twice.
        $history = static::absorbManualPayments($history, $meta);

        $meta['square_payment'] = $entry + [
            'history' => $history,
        ];
        $meta['square_payment']['amount'] = round(array_sum(array_map(fn ($h) => (float) ($h['amount'] ?? 0), $history)), 2);
        $this->forceFill(['meta' => $meta]);
        // Paid only once what's been taken covers what's payable now; a part
        // payment (e.g. a deposit link) leaves it pending with the balance due.
        $this->payment_status = $this->onlinePaymentCoversFare() ? 'paid' : 'pending';
        $this->save();

        // Keep the Payment history ledger in step: mark any open card "Pay now"
        // transaction paid, so it never reads "Pending" after the money's in.
        $this->reconcileLedgerFromFarePaid();

        // The ledger may settle it (e.g. cash already recorded + this card balance).
        if ($this->payment_status !== 'paid' && $this->payments->isNotEmpty()
            && ($this->transactionsAmountDue() ?? 1) <= 0.009) {
            $this->forceFill(['payment_status' => 'paid'])->save();
        }

        // A card deposit on a cash job: the driver collects only the balance.
        $this->syncCardDepositOnCashJob();

        // More taken online than the whole trip is worth → very likely a double
        // payment (two links paid). Flag it so the office can refund the extra.
        $group = $this->tripBookings();
        $tripTotal = round(($group->isNotEmpty() ? $group : collect([$this]))
            ->sum(fn (Booking $b) => (float) ($b->amountPayable() ?? 0)), 2);
        if ($tripTotal > 0 && $this->onlinePaidTotal() > $tripTotal + 0.5) {
            \Illuminate\Support\Facades\Log::warning('[payments] possible double payment on '.$this->reference, ['paid' => $this->onlinePaidTotal(), 'due' => $tripTotal]);
            WatchdogEvent::log(
                'possible_double_payment',
                '💷 Possible double payment — '.($this->external_reference ?: $this->reference).': £'.number_format($this->onlinePaidTotal(), 2)
                    .' taken online for a £'.number_format($tripTotal, 2).' trip. Check Stripe/Square and refund the extra.',
                'warning',
                $this,
            );
        }

        return true;
    }

    /**
     * A card tip paid through Stripe (PVT LTD bookings). Same idempotency as Square:
     * the payment id is unique, so a re-sent webhook never logs it twice.
     */
    public function logStripeTip(float $amount, string $paymentId): bool
    {
        if (BookingTip::where('square_payment_id', $paymentId)->exists()) {
            return false;
        }
        $this->logTip($amount, 'card', note: 'Card tip via Stripe', loggedBy: 'Stripe', source: 'stripe', squarePaymentId: $paymentId);

        return true;
    }

    public function logSquareTip(float $amount, string $paymentId, ?string $note = null): bool
    {
        // Idempotent: the DB unique index on square_payment_id is the real guard.
        if (BookingTip::where('square_payment_id', $paymentId)->exists()) {
            return false;
        }

        $this->logTip(
            $amount,
            'card',
            note: $note ?: 'Card tip via Square',
            loggedBy: 'Square',
            source: 'square',
            squarePaymentId: $paymentId,
        );

        return true;
    }

    /**
     * The name payroll groups by — always the driver's FULL name so the same
     * person can't split into two groups. A linked driver gives it directly; a
     * job tagged only with a callsign/first name (e.g. "Abdi") is resolved to
     * the matching system driver's full name ("Abdirazak Hassan") so their jobs
     * total together. (Customer messages still show the short name — separate.)
     */
    public function payrollDriverName(): string
    {
        if ($this->driver) {
            return $this->driver->name;
        }

        $manual = trim((string) ($this->meta['driver_details']['name'] ?? ''));
        if ($manual === '') {
            return 'Unassigned';
        }

        return static::resolveDriverFullName($manual) ?? $manual;
    }

    /**
     * A payee this job's driver fee is paid TO instead of the driver themselves —
     * e.g. when Kash supplies the driver and we settle with Kash. Set per job.
     */
    public function payTo(): ?string
    {
        $payee = trim((string) ($this->meta['pay_to'] ?? ''));

        return $payee !== '' ? (static::resolveDriverFullName($payee) ?? $payee) : null;
    }

    /** Who this job's driver fee is settled with on payroll — the payee, else the driver. */
    public function payrollPayeeName(): string
    {
        return $this->payTo() ?? $this->driverCompany() ?? $this->payrollDriverName();
    }

    /** Directory driver → the company they work for (cached per request). */
    private static ?array $driverCompanies = null;

    /**
     * The company this job's driver works for, from the Drivers directory (e.g.
     * Silverline for Naveed): their pay is settled with that company (18 Dec 2026).
     */
    public function driverCompany(): ?string
    {
        // Per app instance (a request, a queue job, a test): never stale across them.
        if (static::$driverCompanies === null || (static::$driverCompanies['app'] ?? null) !== spl_object_id(app())) {
            static::$driverCompanies = ['user' => [], 'name' => [], 'app' => spl_object_id(app())];
            try {
                foreach (\App\Models\CoverDriver::whereNotNull('company')->where('company', '!=', '')->get(['user_id', 'name', 'company']) as $d) {
                    if ($d->user_id) {
                        static::$driverCompanies['user'][$d->user_id] = trim($d->company);
                    }
                    static::$driverCompanies['name'][mb_strtolower(trim($d->name))] = trim($d->company);
                }
            } catch (\Throwable) {
                // column not migrated yet: nobody has a company
            }
        }

        return ($this->driver_id ? (static::$driverCompanies['user'][$this->driver_id] ?? null) : null)
            ?? static::$driverCompanies['name'][mb_strtolower($this->payrollDriverName())] ?? null;
    }

    public static function forgetDriverCompanies(): void
    {
        static::$driverCompanies = null;
    }

    /** "Silverline Ltd" and "silverline" are the same company. */
    public static function sameCompany(?string $a, ?string $b): bool
    {
        $n = fn ($v) => preg_replace('/[^a-z0-9]/', '', preg_replace('/\b(ltd|limited|plc|llp|uk|chauffeurs?|cars?|services?)\b/i', '', mb_strtolower((string) $v)));
        [$x, $y] = [$n($a), $n($b)];

        return $x !== '' && $y !== '' && ($x === $y || (min(strlen($x), strlen($y)) >= 5 && (str_contains($x, $y) || str_contains($y, $x))));
    }

    /**
     * The actual vehicle assigned to the lead car — the job's own vehicle if
     * set, else the assigned driver's default vehicle. Null when nothing's been
     * assigned yet (so we never promise a vehicle we haven't allocated).
     */
    public function assignedVehicle(): ?Vehicle
    {
        return $this->vehicle ?? $this->driver?->driverProfile?->defaultVehicle;
    }

    /**
     * True when the customer booked ANY class OTHER than a V Class but we've
     * actually assigned one — a free upgrade we tell the customer about in the
     * reminder (executive, estate, minibus… anything that wasn't a V Class
     * booking). Only fires once a V Class driver/vehicle is on the job: detected
     * from the assigned vehicle's linked type, or its make+model / the manually-
     * entered car reading as a V Class.
     */
    public function isComplimentaryVClassUpgrade(): bool
    {
        // If they actually booked a V Class, it isn't an upgrade.
        if ($this->vehicleType?->slug === 'v-class') {
            return false;
        }

        return $this->assignedVehicleIsVClass();
    }

    /** Whether the vehicle actually assigned to this job reads as a Mercedes V Class. */
    private function assignedVehicleIsVClass(): bool
    {
        $vehicle = $this->assignedVehicle();
        if ($vehicle?->vehicleType?->slug === 'v-class') {
            return true;
        }

        $text = mb_strtolower(trim(implode(' ', array_filter([
            $this->meta['driver_details']['car'] ?? null,
            $vehicle?->make,
            $vehicle?->model,
        ]))));

        return $text !== '' && (
            str_contains($text, 'v class')
            || str_contains($text, 'v-class')
            || str_contains($text, 'vclass')
        );
    }

    /** This job's vehicle registration, from the manual details, the assigned driver, or ETO. */
    public function driverVehicleReg(): ?string
    {
        // A per-job reg override (the driver's in a different car today) wins, then
        // the driver's own record — the Drivers directory (up to date) then their
        // vehicle profile — then the ETO reg. (Reg is display-only, so unlike the
        // contact NUMBER it's safe to honour a typed-in override.)
        foreach ([
            $this->meta['driver_details']['reg'] ?? null,
            $this->driver?->coverDriver?->vehicle_reg,
            $this->driver?->driverProfile?->defaultVehicle?->registration,
            $this->meta['eto_vehicle_reg'] ?? null,
        ] as $candidate) {
            $reg = strtoupper(trim((string) $candidate));
            if ($reg !== '') {
                return $reg;
            }
        }

        return null;
    }

    /** Driver name with their vehicle reg in brackets — "Kash (AB19 XYZ)" — for easy ID. */
    public function driverLabel(): string
    {
        $name = $this->payrollDriverName();
        $reg = $this->driverVehicleReg();

        return $reg ? "{$name} ({$reg})" : $name;
    }

    /**
     * A driver-friendly label for a job — the customer's FIRST name + the airport
     * code (e.g. "Kerry EMA"), so a pay statement reads naturally to the driver
     * instead of an opaque reference. Falls back to the reference if neither is
     * known.
     */
    public function driverJobLabel(): string
    {
        $first = \App\Support\PersonName::short($this->displayName() ?: ($this->customer?->name ?? ''));
        $parts = array_filter([$first ?: null, $this->airportCode() ?: null]);

        return $parts === [] ? (string) ($this->external_reference ?? $this->reference) : implode(' ', $parts);
    }

    /**
     * Map a callsign / first name / full name onto a system driver's FULL name,
     * or null when there's no single clear match (so ambiguous names aren't
     * wrongly merged). Memoised per request via the container.
     */
    public static function resolveDriverFullName(string $name): ?string
    {
        $key = mb_strtolower(trim($name));
        if ($key === '') {
            return null;
        }

        return static::driverNameMap()[$key] ?? null;
    }

    /**
     * Resolve a calendar driver tag / callsign / name onto the actual system
     * driver (User), or null when it doesn't clearly map to one (e.g. "COVER").
     */
    public static function resolveDriverUser(string $name): ?User
    {
        $full = static::resolveDriverFullName($name);
        if ($full === null) {
            return null;
        }
        $target = mb_strtolower(trim($full));

        return User::whereHas('driverProfile')->get()
            ->first(fn (User $u) => mb_strtolower(trim($u->name)) === $target);
    }

    /**
     * The driver tag the calendar shows for this booking: the stored
     * meta['driver_tag'] if we captured one, else parsed straight from the linked
     * calendar event's title — the trailing "(TAG)", e.g. "…MAN Return (ABDI)".
     * A vehicle-type word in that position (V CLASS, EXECUTIVE, …) is not a driver
     * and returns null. This makes the tag work even for ETO-CSV bookings that
     * never had meta['driver_tag'] written at import.
     */
    public function calendarDriverTag(): ?string
    {
        $tag = trim((string) ($this->meta['driver_tag'] ?? ''));
        if ($tag !== '') {
            return $tag;
        }

        $title = (string) ($this->calendarEvent?->title ?? '');
        if ($title === '' || ! preg_match('/\(([^)]+)\)\*?\s*$/', $title, $m)) {
            return null;
        }
        $parsed = strtoupper(trim($m[1]));
        if ($parsed === '' || preg_match('/CLASS|MINIBUS|EXECUTIVE|ESTATE|ROLLS|SEATER|SALOON|MPV|COVER|V14/', $parsed)) {
            return null;
        }

        return $parsed;
    }

    /** The ALLOCATED driver's short callsign for the title tag, or null if none. */
    public function allocatedDriverCallsign(): ?string
    {
        if (! $this->driver) {
            return null;
        }
        if (filled($this->driver->driverProfile?->callsign)) {
            return strtoupper($this->driver->driverProfile->callsign);
        }
        $local = \Illuminate\Support\Str::before((string) $this->driver->email, '@');

        return strtoupper($local !== '' ? $local : \Illuminate\Support\Str::before($this->driver->name, ' '));
    }

    /**
     * The calendar-style title for the office screens, but with the trailing
     * "(TAG)" swapped to the ALLOCATED driver's callsign when a driver is on the
     * job — so an allocated job reads "… (KASH)" instead of "… (V CLASS)".
     * Display only: the Google Calendar title is NEVER changed. When no driver is
     * allocated it leaves the stored tag as-is (vehicle type / COVER). Empty when
     * there's no calendar title, so the caller can fall back to the name.
     */
    public function boardTitle(): string
    {
        // Built LIVE from the booking so a change to the airport, addresses or
        // driver shows immediately. The stored calendar-event title is a FROZEN
        // mirror from when the job first arrived — e.g. an ETO Heathrow job first
        // mis-read as FREE ROAM kept "FREE ROAM" on its event even after the
        // office set the airport, so editing it "did nothing" on this screen.
        // Falls back to the stored mirror only if the live build can't run.
        try {
            $live = trim((string) app(\App\Services\CalendarEventBuilder::class)->previewTitle($this), '* ');
            if ($live !== '') {
                return $live;
            }
        } catch (\Throwable) {
            // fall through to the stored copy
        }

        $title = trim((string) ($this->calendarEvent?->title ?? ''), '* ');
        if ($title === '') {
            return '';
        }

        $tag = $this->allocatedDriverCallsign();
        if ($tag === null) {
            return $title;
        }

        if (preg_match('/\(([^)]+)\)\s*$/', $title)) {
            return (string) preg_replace('/\(([^)]+)\)\s*$/', "({$tag})", $title);
        }

        return "{$title} ({$tag})";
    }

    /**
     * If the calendar named a driver (see calendarDriverTag) and this booking has
     * no driver yet, assign that driver here — matching the calendar WITHOUT
     * touching it. Returns true if a driver was assigned. Does NOT open masking or
     * push (those are for the manual allocate flow) — it just mirrors who the
     * calendar already shows.
     */
    public function autoAssignDriverFromCalendarTag(): bool
    {
        if (filled($this->driver_id)) {
            return false; // never override an existing assignment
        }

        return $this->reconcileDriverWithCalendarTag();
    }

    /**
     * Assign the driver the calendar names (ABDI/MAJ/a named driver) to a booking
     * that has NO driver yet — the calendar is the source of truth ONLY for
     * filling a blank. It NEVER changes a booking that already has a driver: once
     * anyone is on a job — assigned by the office, a last-minute cover swap, or
     * rotation — that stands, and the tag must not pull it back. (An earlier
     * version "corrected" an already-allocated job to the tag, which wrongly
     * reverted deliberate cover reassignments — that behaviour is gone.)
     * Returns true only when it filled an empty slot.
     */
    public function reconcileDriverWithCalendarTag(): bool
    {
        // Never touch a job that already has a driver — the human's decision (or
        // an existing allocation) always stands.
        if (filled($this->driver_id)) {
            return false;
        }
        // A deliberately-unassigned job stays unassigned (un-tie sets this lock).
        if (! empty($this->meta['driver_locked'])) {
            return false;
        }
        // Only an upcoming, still-pending job.
        if ($this->status !== BookingStatus::Pending) {
            return false;
        }

        $tag = $this->calendarDriverTag();
        if ($tag === null) {
            return false;
        }
        $driver = static::resolveDriverUser($tag);
        if (! $driver) {
            return false; // e.g. COVER, or a name we can't map to a system driver
        }

        $this->forceFill([
            'driver_id' => $driver->id,
            'status' => BookingStatus::Allocated->value,
        ])->save();

        return true;
    }

    /**
     * Record that a human deliberately set (or cleared) this booking's driver in
     * the app — so the calendar-tag auto-reconcile leaves it alone from now on.
     * The boss's choice wins. "Match calendar" clears this lock to force a revert.
     */
    public function lockDriverChoice(): void
    {
        $this->forceFill([
            'meta' => array_merge($this->meta ?? [], ['driver_locked' => true]),
        ])->save();
    }

    /** The {alias → full name} lookup, memoised per request. */
    public static function driverNameMap(): array
    {
        return app()->has('cet.driverNameMap')
            ? app('cet.driverNameMap')
            : app()->instance('cet.driverNameMap', static::buildDriverNameMap());
    }

    /**
     * Every name string that resolves to this driver's full name — the full
     * name plus any callsign / first name / login local-part that maps to it.
     * Lets a bookings filter catch exactly the jobs payroll groups under a
     * driver, callsign-tagged ones included.
     *
     * @return array<int, string> lower-cased
     */
    public static function driverNameAliases(string $fullName): array
    {
        $full = mb_strtolower(trim($fullName));
        $aliases = [$full];
        foreach (static::driverNameMap() as $key => $mapsTo) {
            if (mb_strtolower($mapsTo) === $full) {
                $aliases[] = $key;
            }
        }

        return array_values(array_unique($aliases));
    }

    /**
     * Build the lookup of {callsign|first name|full name} → full name across all
     * system drivers. A key that would point at two different drivers is dropped
     * so we never merge two people who happen to share a first name.
     *
     * @return array<string, string>
     */
    protected static function buildDriverNameMap(): array
    {
        $map = [];
        $ambiguous = [];

        User::query()->whereHas('driverProfile')->with('driverProfile')->get()
            ->each(function (User $d) use (&$map, &$ambiguous) {
                $full = $d->name;
                $local = mb_strtolower(\Illuminate\Support\Str::before((string) $d->email, '@'));
                $keys = array_filter([
                    mb_strtolower(trim((string) $d->driverProfile?->callsign)),
                    mb_strtolower(\Illuminate\Support\Str::before(trim($d->name), ' ')),
                    mb_strtolower(trim($d->name)),
                    ctype_alpha($local) ? $local : '',
                ]);
                foreach (array_unique($keys) as $k) {
                    if (isset($map[$k]) && $map[$k] !== $full) {
                        $ambiguous[$k] = true;
                    } else {
                        $map[$k] = $full;
                    }
                }
            });

        foreach (array_keys($ambiguous) as $k) {
            unset($map[$k]);
        }

        return $map;
    }

    /**
     * The driver name shown on the PUBLIC tracking page — first name/callsign
     * only, never the full name (privacy: the customer needs "Abdi is on the
     * way", not the driver's full identity).
     */
    public function driverPublicName(): ?string
    {
        $driver = $this->driver;
        if (! $driver) {
            $manual = $this->meta['driver_details']['name'] ?? null;

            return $manual ? \Illuminate\Support\Str::before(trim($manual), ' ') : null;
        }

        return $driver->driverProfile?->callsign
            ?: \Illuminate\Support\Str::before(trim($driver->name), ' ');
    }

    /**
     * The friendly journey message for the customer tracking page, keyed off
     * the booking status. Deliberately vague on internals — status only.
     */
    public function trackingMessage(): string
    {
        return match ($this->status->value) {
            'en_route' => 'Your driver is on the way',
            'arrived' => 'Your driver has arrived at the pickup',
            'collected' => 'Passenger on board — journey underway',
            'complete' => 'Journey completed — thank you for travelling with us',
            'cancelled', 'no_show' => 'This journey is closed',
            default => $this->driver_id ? 'Your driver has been allocated' : 'Your booking is confirmed',
        };
    }

    /**
     * Do the three pickup times agree — the booking (shown on the dashboard and
     * bookings list), the calendar event's slot (start_at), and the time printed
     * in the event's description? Returns each source's time for a notification
     * when they differ, or [] when they match (or there's no linked event).
     * Read-only — purely a consistency check.
     *
     * @return array<string, string>  e.g. ['Booking' => 'Wed 15 Jul, 07:45', ...]
     */
    public function pickupTimeMismatch(): array
    {
        $event = $this->calendarEvent;
        if (! $event || blank($event->google_event_id)) {
            return [];
        }

        $times = array_filter([
            'Booking' => $this->pickup_at,
            'Calendar event' => $event->start_at,
            'Calendar description' => $event->descriptionPickupAt(),
        ]);

        $distinct = collect($times)->map(fn ($t) => $t->format('Y-m-d H:i'))->unique();
        if ($distinct->count() <= 1) {
            return [];
        }

        return collect($times)->map(fn ($t) => $t->format('D d M, H:i'))->all();
    }

    /** Generate the next unique booking reference, e.g. CET-2A4F9C. */
    public static function generateReference(): string
    {
        do {
            $reference = 'CET-'.strtoupper(bin2hex(random_bytes(3)));
        } while (static::where('reference', $reference)->exists());

        return $reference;
    }

    /**
     * A paired reference for a return trip: the outbound and return share a base
     * and differ only in the last character — A for the outbound, B for the return
     * (e.g. CET-2A4F9A / CET-2A4F9B) — so a pair is obvious at a glance, the way
     * ETO's A/B references worked.
     *
     * @return array{0: string, 1: string} [outboundRef, returnRef]
     */
    public static function generateReferencePair(): array
    {
        do {
            $tail = strtoupper(substr(bin2hex(random_bytes(3)), 0, 5)); // 5 hex chars
            $out = 'CET-'.$tail.'A';
            $ret = 'CET-'.$tail.'B';
        } while (static::whereIn('reference', [$out, $ret])->exists());

        return [$out, $ret];
    }
}
