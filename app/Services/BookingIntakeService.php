<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\User;
use App\Models\VehicleType;
use App\Services\Ai\AnthropicService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Turns a pasted booking message (WhatsApp / email text) into a properly
 * formatted CET calendar block. The operator pastes the message, the free
 * parser (or AI) extracts the fields, and we render the EXACT calendar title,
 * location and details block for them to copy onto Google Calendar.
 *
 * It deliberately does NOT create a booking in the Command Centre. The calendar
 * is the single source of truth: the operator adds the event to the calendar
 * and the 5-minute sync imports it once — so the tool can never produce the
 * "two in the Command Centre, one on the calendar" duplicate.
 */
class BookingIntakeService
{
    public function __construct(
        private readonly AnthropicService $ai,
        private readonly CalendarEventBuilder $calendar,
        private readonly RotationService $rotation,
        private readonly \App\Services\Intake\FreeIntakeParser $freeParser,
    ) {}

    /**
     * Extract booking fields from pasted free text. The FREE deterministic
     * parser runs first and handles the formats the office actually pastes
     * (calendar blocks, ETO emails, labelled messages) at zero cost. The AI is
     * only consulted when the free parse found too little AND the operator has
     * explicitly enabled it (config cet.intake_use_ai) — by default nothing
     * here ever costs money.
     *
     * @return array<string, mixed>
     */
    public function parse(string $text): array
    {
        $free = $this->freeParser->parse($text);
        if ($this->freeParser->foundEssentials($free) || ! config('cet.intake_use_ai', false) || ! $this->ai->configured()) {
            return $this->normalise($free);
        }

        $system = 'You extract UK executive-taxi booking details from a pasted message. '
            .'Return ONLY a JSON object. Times are UK local (Europe/London). Use 24-hour HH:MM. '
            .'Keys: lead_name, contact_no, email, pickup_at (YYYY-MM-DD HH:MM), pickup_address, '
            .'destination_address, where (short airport code or destination word for the title, e.g. MAN, LHR, Sheffield), '
            .'flight_number, passengers (integer), suitcases (integer, large/hold bags), '
            .'hand_luggage (integer, cabin/small bags), vehicle (one of: Executive, Estate, V Class, '
            .'Standard Minibus, Rolls Royce Ghost), payment (cash|card|account), paid (true|false), '
            .'price (number — the fare/total in GBP, digits only, no £ sign), '
            .'booked_by, notes. Put ANY additional/accessibility/meet-and-greet/special '
            .'requirement (e.g. wheelchair, child seat, extra stops) into notes. '
            .'Use empty string when a field is not present.';

        $parsed = $this->ai->completeJson("Message:\n\n".$text, $system, ['max_tokens' => 800]) ?? [];

        // Merge: AI fills only the gaps the free parser couldn't.
        $merged = $this->normalise($parsed);
        foreach ($this->normalise($free) as $key => $value) {
            if ($value !== '' && $value !== 0 && $value !== false) {
                $merged[$key] = $value;
            }
        }

        return $merged;
    }

    /**
     * Normalise a raw field array (from the AI or from the edited form) into the
     * canonical shape used by preview() and confirm().
     *
     * @param  array<string, mixed>  $in
     * @return array<string, mixed>
     */
    public function normalise(array $in): array
    {
        $get = fn (string $k) => is_scalar($in[$k] ?? null) ? trim((string) $in[$k]) : '';

        return [
            'lead_name' => $get('lead_name'),
            'contact_no' => $get('contact_no'),
            'email' => $get('email'),
            'pickup_at' => $get('pickup_at'),
            'pickup_address' => $get('pickup_address'),
            'destination_address' => $get('destination_address'),
            'where' => $get('where'),
            'flight_number' => $get('flight_number'),
            'passengers' => (int) ($get('passengers') ?: 1) ?: 1,
            'suitcases' => (int) ($get('suitcases') ?: 0),
            'hand_luggage' => (int) ($get('hand_luggage') ?: 0),
            // Combined total kept in sync with the two counts (legacy fallback).
            'luggage' => ((int) ($get('suitcases') ?: 0) + (int) ($get('hand_luggage') ?: 0))
                ?: (int) ($get('luggage') ?: 0),
            'vehicle' => $get('vehicle') ?: 'Executive',
            'payment' => in_array($get('payment'), ['cash', 'card', 'account'], true) ? $get('payment') : 'card',
            'paid' => filter_var($in['paid'] ?? false, FILTER_VALIDATE_BOOL),
            // The fare/total — a number (£ sign and commas stripped), or '' if none.
            'price' => is_numeric($in['price'] ?? null)
                ? (float) $in['price']
                : ((float) preg_replace('/[^\d.]/', '', (string) ($in['price'] ?? '')) ?: ''),
            'booked_by' => $get('booked_by'),
            'notes' => $get('notes'),
            // A covering / non-ETO reference the operator wants on the calendar
            // block (e.g. another firm's ref) so the synced booking carries it.
            'reference' => $get('reference'),
            // The rotation-suggested driver tag (ABDI/MAJ/…) shown in the title,
            // so the copied calendar block already reads the right person.
            'driver_tag' => $get('driver_tag'),
        ];
    }

    /**
     * Build an UNSAVED booking carrying the parsed fields, so the calendar
     * builder can render a faithful preview without persisting anything.
     *
     * @param  array<string, mixed>  $f
     */
    public function draft(array $f): Booking
    {
        $vehicleType = $this->resolveVehicleType($f['vehicle'] ?? '');

        $booking = new Booking([
            'reference' => 'PREVIEW',
            // A supplied reference (covering job / non-ETO) prints as the calendar
            // "Booking Reference"; the sync then imports the job under it.
            'external_reference' => ! empty($f['reference']) ? $f['reference'] : null,
            'vehicle_type_id' => $vehicleType->id,
            'journey_type' => 'one_way',
            'is_return_leg' => false,
            'pickup_at' => $this->parseTime($f['pickup_at'] ?? ''),
            'pickup_address' => $f['pickup_address'] ?: null,
            'destination_address' => $f['destination_address'] ?: null,
            'flight_number' => $f['flight_number'] ?: null,
            'passengers' => (int) ($f['passengers'] ?? 1) ?: 1,
            'luggage' => (int) ($f['luggage'] ?? 0),
            'special_requests' => $f['notes'] ?: null,
            'status' => BookingStatus::Pending->value,
            'payment_method' => $f['payment'] ?? 'card',
            'payment_status' => ! empty($f['paid']) ? 'paid' : 'pending',
            'quoted_price' => is_numeric($f['price'] ?? null) ? (float) $f['price'] : null,
            'final_price' => (is_numeric($f['price'] ?? null) && ! empty($f['paid'])) ? (float) $f['price'] : null,
        ]);
        // In-memory relations + meta the calendar title/description read from.
        $booking->setRelation('vehicleType', $vehicleType);
        $booking->setRelation('customer', new Customer(['name' => $f['lead_name'] ?: 'Customer']));
        $booking->meta = array_filter([
            'lead_name' => $f['lead_name'] ?: null,
            'where' => $f['where'] ?: null,
            'contact_no' => $f['contact_no'] ?: null,
            'booked_by' => $f['booked_by'] ?: null,
            'suitcases' => (int) ($f['suitcases'] ?? 0),
            'hand_luggage' => (int) ($f['hand_luggage'] ?? 0),
            // Feeds the (TAG) in the calendar title so the copied block is ready.
            'driver_tag' => $f['driver_tag'] ?? null,
        ]);

        return $booking;
    }

    /**
     * The CET calendar preview (title, location, description) for the fields —
     * nothing is saved.
     *
     * @param  array<string, mixed>  $f
     * @return array{title: string, location: ?string, description: string}
     */
    public function preview(array $f): array
    {
        return $this->calendar->preview($this->draft($f));
    }

    /**
     * Create the booking straight in the Command Centre from the parsed fields —
     * for covering / non-ETO jobs the operator adds by hand. Builds the CET
     * calendar event too (so the sync keeps it in step), assigns a named driver
     * from the title tag if there is one, and never messages the customer or forces
     * a rotation slot (a covering job isn't ours to rotate). Idempotent on the
     * reference so a double-tap can't create two.
     *
     * @param  array<string, mixed>  $fields
     */
    public function create(array $fields, ?User $creator = null): Booking
    {
        $f = $this->normalise($fields);

        return \Illuminate\Support\Facades\DB::transaction(function () use ($f, $creator) {
            $ref = $f['reference'] ?: null;
            if ($ref) {
                // Match the DB unique key (source_system, external_reference) and
                // INCLUDE soft-deleted rows — a trashed booking still holds the key,
                // so skipping it caused a duplicate-key 500 on insert. If one exists,
                // reuse it (restoring a trashed one) instead of inserting a clash.
                $existing = Booking::withTrashed()
                    ->where('source_system', 'intake')
                    ->where('external_reference', $ref)
                    ->first();
                if ($existing) {
                    if (method_exists($existing, 'trashed') && $existing->trashed()) {
                        $existing->restore();
                    }

                    return $existing;
                }
            }

            $phone = $f['contact_no'] ?: null;
            $customer = ($phone ? (Customer::where('phone', $phone)->first() ?? Customer::whereIn('phone', \App\Support\Phone::variants($phone))->first()) : null)
                ?? Customer::create(array_filter([
                    'name' => $f['lead_name'] ?: 'Customer',
                    'phone' => $phone,
                    'email' => $f['email'] ?: null,
                ]));

            $vehicleType = $this->resolveVehicleType($f['vehicle']);

            $attributes = [
                'reference' => Booking::generateReference(),
                'external_reference' => $ref,
                'source_system' => 'intake',
                'source' => 'intake',
                'customer_id' => $customer->id,
                'vehicle_type_id' => $vehicleType->id,
                'journey_type' => 'one_way',
                'is_return_leg' => false,
                'pickup_at' => $this->parseTime($f['pickup_at'] ?? '') ?? now(),
                'pickup_address' => $f['pickup_address'] ?: 'Unknown',
                'destination_address' => $f['destination_address'] ?: 'Unknown',
                'flight_number' => $f['flight_number'] ?: null,
                'passengers' => (int) ($f['passengers'] ?? 1) ?: 1,
                'luggage' => (int) ($f['luggage'] ?? 0),
                'special_requests' => $f['notes'] ?: null,
                'status' => BookingStatus::Pending->value,
                'payment_method' => $f['payment'] ?? 'card',
                'payment_status' => ! empty($f['paid']) ? 'paid' : 'pending',
                'quoted_price' => is_numeric($f['price'] ?? null) ? (float) $f['price'] : null,
                'final_price' => (is_numeric($f['price'] ?? null) && ! empty($f['paid'])) ? (float) $f['price'] : null,
                'created_by' => $creator?->id,
                'meta' => array_filter([
                    'lead_name' => $f['lead_name'] ?: null,
                    'where' => $f['where'] ?: null,
                    'contact_no' => $f['contact_no'] ?: null,
                    'booked_by' => $f['booked_by'] ?: null,
                    'suitcases' => (int) ($f['suitcases'] ?? 0),
                    'hand_luggage' => (int) ($f['hand_luggage'] ?? 0),
                    'driver_tag' => $f['driver_tag'] ?: null,
                ]),
            ];

            // Create the booking. A paste must NEVER 500 on a duplicate reference —
            // if the key still clashes (e.g. a residual row), drop the reference and
            // save it as a fresh booking rather than erroring out.
            try {
                $booking = Booking::create($attributes);
            } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
                $attributes['external_reference'] = null;
                $booking = Booking::create($attributes);
            }

            // A named driver in the title tag → assign them; otherwise leave it
            // unallocated for the office to hand to whoever's covering.
            $booking->autoAssignDriverFromCalendarTag();
            // Driver pay (90% default) whenever a driver was put on it — the job used
            // to show nothing owed in payroll (QA 25 Nov 2026). Never overwrites a set price.
            if ($booking->fresh()->driver_id) {
                $booking->fresh()->applyDefaultDriverPay();
            }

            // Build the CET calendar event so it also lands on Google via the sync.
            $this->calendar->buildFor($booking->fresh(['customer', 'vehicleType', 'airport', 'driver']));

            return $booking->fresh();
        });
    }

    /**
     * Peek (read-only — the pointer does NOT move) at who the rotation would
     * give this job, so the operator sees the driver tag before confirming.
     * Null for vehicles outside the rotation (allocated manually).
     *
     * @param  array<string, mixed>  $f
     * @return array{name: string, tag: string}|null
     */
    public function nextDriver(array $f): ?array
    {
        $vehicleType = $this->resolveVehicleType($f['vehicle'] ?? '');
        $airport = null;
        if (! empty($f['where'])) {
            $airport = \App\Models\Airport::where('code', strtoupper(trim((string) $f['where'])))->first();
        }

        $driver = $this->rotation->nextDriverFor($airport, $vehicleType);
        if (! $driver) {
            return null;
        }

        $tag = $driver->driverProfile?->callsign
            ?: strtoupper(Str::before(trim($driver->name), ' '));

        return ['name' => $driver->name, 'tag' => $tag];
    }

    /** Map a free-text vehicle label to a seeded vehicle type; default Executive. */
    private function resolveVehicleType(string $label): VehicleType
    {
        $l = Str::lower($label);
        $slug = match (true) {
            str_contains($l, 'v class') || str_contains($l, 'v-class') || str_contains($l, 'vclass') => 'v-class',
            str_contains($l, 'rolls') => 'rolls-royce-ghost',
            (bool) preg_match('/\\bs[\\s-]?class\\b/', $l) => 's-class',
            str_contains($l, 'estate') => 'estate',
            str_contains($l, 'xl') => 'minibus-8-xl',
            str_contains($l, 'minibus') || str_contains($l, '8 seat') || str_contains($l, 'mini bus') => 'minibus-8',
            default => 'executive',
        };

        return VehicleType::where('slug', $slug)->first()
            ?? VehicleType::where('slug', 'executive')->firstOrFail();
    }

    /** Parse the "YYYY-MM-DD HH:MM" the AI/form gives us as UK local time. */
    private function parseTime(string $value): ?Carbon
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        // 'Y-m-d\TH:i' covers the datetime-local picker on the intake form.
        foreach (['Y-m-d H:i', 'Y-m-d\TH:i', 'Y-m-d H:i:s', 'Y-m-d\TH:i:s', 'd/m/Y H:i', 'Y-m-d'] as $format) {
            try {
                return Carbon::createFromFormat($format, $value, config('app.timezone'));
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }
}
