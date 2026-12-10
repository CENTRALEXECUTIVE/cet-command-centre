<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Models\Booking;
use App\Models\Consent;
use App\Models\Customer;
use App\Models\User;
use App\Models\VehicleType;
use App\Services\Messaging\BookingNotifier;
use App\Services\Payments\PaymentService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Creates bookings from validated form input: resolves/creates the customer,
 * builds the outbound (and optional return) legs, persists via stops, records
 * GDPR consent, scaffolds the calendar event and runs the rotation engine.
 */
class BookingService
{
    public function __construct(
        private readonly RotationService $rotation,
        private readonly CalendarEventBuilder $calendar,
        private readonly BookingNotifier $notifier,
        private readonly PaymentService $payments,
    ) {}

    /**
     * @param  array<string, mixed>  $data  Validated StoreBookingRequest data.
     */
    public function createFromForm(array $data, ?User $creator): Booking
    {
        return DB::transaction(function () use ($data, $creator) {
            $customer = $this->resolveCustomer($data);
            $this->recordPrivacyConsent($customer, $data);

            // A voucher code typed on the admin form reduces the customer price the
            // same way the customer/widget flow does, and is recorded for the office.
            [$data, $voucherMeta] = $this->applyVoucherDiscount($data);

            // A return trip gets PAIRED references — outbound …A, return …B, same
            // base — so the two legs read as one trip (like ETO's A/B).
            $isReturnTrip = ($data['journey_type'] ?? 'one_way') === 'return';
            [$outRef, $retRef] = $isReturnTrip ? Booking::generateReferencePair() : [null, null];

            // Split the trip fare across the two legs so EACH leg stores its own price
            // (outbound …A and return …B), exactly like the website — the customer gets
            // a confirmation per leg showing that leg's fare, and the pay link charges
            // the whole trip. One-way is untouched.
            if ($isReturnTrip) {
                [$outPrice, $returnPrice] = $this->splitReturnFare($data);
                $data['quoted_price'] = $outPrice;
                $data['return_quoted_price'] = $returnPrice;
            }

            $outbound = $this->buildLeg($data, $customer, $creator, isReturn: false, reference: $outRef);

            if ($voucherMeta) {
                $outbound->forceFill(['meta' => array_merge($outbound->meta ?? [], $voucherMeta)])->save();
            }

            if ($isReturnTrip) {
                $return = $this->buildLeg($data, $customer, $creator, isReturn: true, reference: $retRef);
                // Link the pair both ways so the rotation engine can honour the
                // "same driver, move once" rule.
                $outbound->linked_booking_id = $return->id;
                $outbound->save();
                $return->linked_booking_id = $outbound->id;
                $return->save();

                // Allocate outbound first (advances rotation once), then the
                // return inherits the same driver without advancing.
                $this->rotation->allocate($outbound);
                $this->rotation->allocate($return);
                $this->calendar->buildFor($return);
            } else {
                $this->rotation->allocate($outbound);
            }

            $this->calendar->buildFor($outbound->refresh());

            // Set driver pay to the standard 90% of fare straight away, so a brand
            // new job already shows the right "driver owed" with no Confirm click.
            // Allocation also does this; calling it here covers a pending job that
            // isn't auto-allocated (e.g. a minibus/V-Class cover job). Never
            // overwrites an offered price; skips discounted jobs.
            $outbound->applyDefaultDriverPay();
            if (isset($return)) {
                $return->applyDefaultDriverPay();
            }

            // Payment: Tide link for card, cash flagged, account left to invoice.
            $this->payments->createForBooking($outbound);

            // Automated WhatsApp: instant confirmation + 24h/2h reminders.
            $outbound->loadMissing(['customer', 'vehicleType']);
            $this->notifier->sendConfirmation($outbound);
            $this->notifier->scheduleReminders($outbound);

            return $outbound;
        });
    }

    /**
     * Apply a voucher code typed on the admin booking form. Mirrors the
     * customer/widget flow: a redeemable code reduces the outbound customer price
     * (the fare), and the code is always recorded in the notes for the office even
     * when it can't be validated. Returns [$data (price + notes adjusted), $meta]
     * where $meta carries voucher_code and any discount for the booking's meta.
     * Driver pay is deliberately NOT auto-reduced — a discounted booking leaves
     * the payroll box blank for the office to set by hand (see suggestedDriverPay).
     *
     * @param  array<string, mixed>  $data
     * @return array{0: array<string, mixed>, 1: array<string, mixed>|null}
     */
    private function applyVoucherDiscount(array $data): array
    {
        $code = strtoupper(trim((string) ($data['voucher'] ?? '')));
        if ($code === '') {
            return [$data, null];
        }

        $price = $data['quoted_price'] ?? null;
        $voucher = \App\Models\Voucher::findByCode($code);
        $discount = ($voucher && $voucher->isRedeemable() && $price !== null && (float) $price > 0)
            ? $voucher->discountOn((float) $price)
            : 0.0;

        if ($discount > 0) {
            $data['quoted_price'] = round((float) $price - $discount, 2);
        }

        $note = 'Discount code: '.$code.($discount > 0
            ? ' (−£'.number_format($discount, 2).')'
            : ' (not applied)');
        $data['special_requests'] = trim((! empty($data['special_requests']) ? $data['special_requests']."\n" : '').$note);

        $meta = array_filter([
            'voucher_code' => $code,
            'discount' => $discount > 0 ? round($discount, 2) : null,
        ], fn ($v) => $v !== null);

        return [$data, $meta];
    }

    /**
     * Amend an existing booking from the edit form: update the customer's contact
     * details, the booking's own fields and its via stops, then rebuild the
     * calendar event (updateOrCreate keeps the same event and flags it for
     * re-sync). The assigned driver and rotation are left untouched.
     *
     * @param  array<string, mixed>  $data  Validated UpdateBookingRequest data.
     */
    public function updateFromForm(Booking $booking, array $data): Booking
    {
        return DB::transaction(function () use ($booking, $data) {
            $origPayMethod = $booking->payment_method?->value;
            $origFare = $booking->final_price ?? $booking->quoted_price;
            $origPaid = $booking->paidTowardsFare(); // keep a deposit that only lives in the payment text
            // Edit now uses the New booking form (20 Nov 2026). Collecting FROM an
            // airport: the flight landing time IS the pickup time (UK-local, as on
            // New booking) — the form keeps the two in step; the landing time wins.
            if (! empty($data['flight_landing_at'])
                && \App\Support\AirportMatcher::isAirport((string) ($data['pickup_address'] ?? ''))) {
                $data['pickup_at'] = \Illuminate\Support\Carbon::parse($data['flight_landing_at'], config('app.timezone'))->format('Y-m-d H:i:s');
            }
            // Booked for someone else: "Passenger name" is the traveller; the customer
            // name is who books & pays. Without it, the customer name IS the passenger.
            $leadName = trim((string) ($data['lead_name'] ?? ''));
            $passengerName = $leadName !== '' ? $leadName : (string) ($data['customer_name'] ?? '');

            // The contact number the booking CURRENTLY shows (override → calendar
            // "Contact No" → customer phone). We compare the office's edit against
            // this so a genuinely changed number sticks — see the override below.
            $priorContact = $booking->customerContactNumber();
            // The names the booking CURRENTLY shows — an edited name replaces them in
            // the stored booker field too, so the invoice "Bill to" follows the edit.
            $priorNames = array_unique([$booking->displayName(), $booking->bookerName()]);
            $priorDisplayName = $booking->displayName();

            // Keep the customer's contact details current — but NEVER corrupt a
            // record that OTHER bookings share. If the office changes the name or
            // number to a different person and this customer is used elsewhere,
            // re-file THIS booking under the right customer (matched by number, or
            // created) instead of overwriting the shared record. (This is the
            // "why does it say Neil?" case: a booking filed under an existing
            // customer whose record must stay intact for their own jobs.)
            if ($customer = $booking->customer) {
                $newName = trim((string) ($data['customer_name'] ?? ''));
                $newPhone = trim((string) ($data['customer_phone'] ?? ''));
                $newEmail = trim((string) ($data['customer_email'] ?? ''));
                $digits = fn ($v) => substr(preg_replace('/\D/', '', (string) $v), -9);
                $identityChanged = ($newName !== '' && $newName !== (string) $customer->name)
                    || ($newPhone !== '' && $digits($newPhone) !== $digits($customer->phone));
                $sharedByOthers = Customer::query()->whereKey($customer->id)->exists()
                    && Booking::where('customer_id', $customer->id)->where('id', '!=', $booking->id)->exists();

                if ($identityChanged && $sharedByOthers) {
                    $byPhone = $newPhone !== '' ? Customer::whereIn('phone', \App\Support\Phone::variants($newPhone))->first() : null;
                    // The number's owner is someone else (booking for a passenger on
                    // their mobile): keep the typed booker, found by email or new.
                    if ($byPhone && ! $this->samePerson($byPhone, $newName, $newEmail)) {
                        $byPhone = Customer::where('email', $newEmail)->first();
                    }
                    $target = $byPhone
                        ?? Customer::create(array_filter([
                            'name' => $newName ?: $customer->name,
                            'phone' => $newPhone ?: null,
                            'email' => $newEmail ?: null,
                        ], fn ($v) => $v !== null && $v !== ''));
                    // Never drop the email the office typed (2 Dec 2026: a booking confirmed to
                    // its booker's email moved to an older record for the same person with no
                    // email, and the page then said "No customer email on file").
                    if ($newEmail !== '' && blank($target->email)
                        && ! Customer::where('email', $newEmail)->whereKeyNot($target->id)->exists()) {
                        $target->forceFill(['email' => $newEmail])->save();
                    }
                    $booking->customer_id = $target->id;
                    $booking->setRelation('customer', $target);
                    // The other leg of the same trip follows, so both legs show the booker.
                    if ($booking->linked_booking_id) {
                        Booking::whereKey($booking->linked_booking_id)->where('customer_id', $customer->id)
                            ->update(['customer_id' => $target->id]);
                    }
                } else {
                    $customer->fill(array_filter([
                        'name' => $data['customer_name'] ?? null,
                        'phone' => $data['customer_phone'] ?? null,
                        'email' => $data['customer_email'] ?? null,
                    ], fn ($v) => $v !== null && $v !== ''))->save();
                }
            }

            // "I'm the boss — listen to what I input." When the office edits the
            // contact number on the booking to something OTHER than what's shown,
            // pin it as this booking's override so it wins over a stale ETO calendar
            // "Contact No" (which otherwise beats the customer's phone and makes the
            // edit look like it "reverted"). Compared on digits so formatting/+44
            // differences aren't mistaken for a change.
            $submittedPhone = trim((string) ($data['customer_phone'] ?? ''));
            $digits = fn ($v) => substr(preg_replace('/\D/', '', (string) $v), -9);
            $contactOverride = ($submittedPhone !== '' && $digits($submittedPhone) !== $digits($priorContact))
                ? $submittedPhone : null;

            [$suitcases, $handLuggage, $luggage] = $this->luggageFrom($data);

            $pax = max(1, (int) ($data['passengers'] ?? 1));
            // GUARD: never store more of any seat type than there are passengers.
            $childCap = min((int) ($data['child_seats'] ?? 0), $pax);
            $boosterCap = min((int) ($data['booster_seats'] ?? 0), $pax);
            $infantCap = min((int) ($data['infant_seats'] ?? 0), $pax);
            $driverNotes = trim((string) ($data['driver_notes'] ?? '')) ?: null;
            $vehicleName = optional(VehicleType::find($data['vehicle_type_id'] ?? null))->name;

            // Extras the driver needs flagged (structured, from the tick-boxes).
            $ribbon = (bool) ($data['ribbon'] ?? false);
            $waitingTime = ! empty($data['waiting'])
                ? array_filter([
                    'where' => $data['waiting_where'] ?? null,
                    'minutes' => isset($data['waiting_minutes']) && $data['waiting_minutes'] !== null
                        ? (int) $data['waiting_minutes'] : null,
                ], fn ($v) => $v !== null && $v !== '')
                : null;

            // Work out WHICH fields the office actually changed, by comparing each
            // submitted value against what the booking currently DISPLAYS (the
            // calendar, where it's the source). Only these fields override the
            // calendar afterwards — every untouched field keeps mirroring it, so
            // an edit to one field never blanks or stales another.
            $editedFields = $this->changedFields($booking, [
                'pickup_at' => [
                    optional($booking->pickup_at)->format('Y-m-d H:i'),
                    $this->normaliseDateTime($data['pickup_at'] ?? null),
                ],
                'pickup_address' => [$booking->displayPickupAddress(), $data['pickup_address'] ?? null],
                'destination_address' => [$booking->displayDropoffAddress(), $data['destination_address'] ?? null],
                'flight_number' => [$booking->displayFlightNumber(), $data['flight_number'] ?? null],
                'passengers' => [$booking->passengerCount(), $data['passengers'] ?? null],
                'vehicle_type' => [$booking->displayVehicleType(), $vehicleName],
                'customer_name' => [$booking->displayName(), $passengerName !== '' ? $passengerName : null],
                'luggage' => [$booking->displaySuitcases().'+'.$booking->displayHandLuggage(), $suitcases.'+'.$handLuggage],
                'child_seats' => [
                    ($booking->meta['child_seats'] ?? 0).'/'.($booking->meta['booster_seats'] ?? 0).'/'.($booking->meta['infant_seats'] ?? 0),
                    $childCap.'/'.$boosterCap.'/'.$infantCap,
                ],
                // "I'm the boss" — these were being reverted by the 5-minute re-ingest
                // because they weren't tracked as office edits. Now they are, so a
                // changed airport, payment method, notes or special request sticks.
                'airport' => [optional($booking->airport)->code, optional(\App\Models\Airport::find($data['airport_id'] ?? null))->code],
                'payment_method' => [$booking->payment_method?->value, $data['payment_method'] ?? null],
                'special_requests' => [$booking->special_requests, $data['special_requests'] ?? null],
                'driver_notes' => [$booking->meta['driver_notes'] ?? null, $driverNotes],
            ]);

            // Price is numeric — compare as money so "115" vs "115.00" isn't a false
            // edit, and a genuinely changed fare is pinned as the office's own.
            $submittedPrice = $data['quoted_price'] ?? $data['final_price'] ?? null;
            if ($submittedPrice !== null && $submittedPrice !== ''
                && abs((float) $submittedPrice - (float) $booking->fareAmount()) > 0.001) {
                $editedFields[] = 'price';
            }

            // Via stops need their OWN check: changedFields ignores a change to an
            // empty value (so blanking a required field isn't taken as an edit), but
            // for vias an empty list is a real edit — the office REMOVED the stop.
            // Mark it edited whenever the submitted list differs, empty included, so
            // the removal wins over the calendar for good.
            if (array_key_exists('via_stops', $data)) {
                $submittedVia = implode(' | ', array_values(array_filter(array_map('trim', $data['via_stops'] ?? []))));
                $currentVia = implode(' | ', $booking->viaStops());
                if (mb_strtolower(trim($submittedVia)) !== mb_strtolower(trim($currentVia))) {
                    $editedFields[] = 'via_stops';
                }
            }

            // A later edit adds to the set — never drops a field edited before.
            $editedFields = array_values(array_unique(array_merge(
                (array) ($booking->meta['edited_fields'] ?? []), $editedFields,
            )));

            if ($leadName !== '') {
                // Booked for someone else: the traveller's name replaces the old
                // traveller's; the booker's name replaces the old booker's. Never cross them.
                $booking->replaceStoredName($priorDisplayName, $passengerName);
                if (filled($data['customer_name'] ?? null) && strcasecmp($booking->bookerName(), $priorDisplayName) !== 0) {
                    $booking->replaceStoredName($booking->bookerName(), $data['customer_name']);
                }
            } elseif ($passengerName !== '') {
                foreach ($priorNames as $old) {
                    $booking->replaceStoredName($old, $passengerName);
                }
            }

            $booking->fill([
                'vehicle_type_id' => $data['vehicle_type_id'],
                'airport_id' => $data['airport_id'] ?? null,
                'pickup_at' => $data['pickup_at'],
                'pickup_address' => $data['pickup_address'],
                'destination_address' => filled($data['destination_address'] ?? null) ? $data['destination_address'] : ($booking->destination_address ?: 'As directed'),
                'flight_number' => $data['flight_number'] ?? null,
            ] + (array_key_exists('pickup_postcode', $data) ? ['pickup_postcode' => $data['pickup_postcode'] ?: null] : [])
              + (array_key_exists('destination_postcode', $data) ? ['destination_postcode' => $data['destination_postcode'] ?: null] : []) + [
                'passengers' => $data['passengers'],
                'luggage' => $luggage,
                'meta' => array_merge($booking->meta ?? [], [
                    // Keep the imported lead_name in step with an edited customer
                    // name, so the name shows consistently everywhere (driver link
                    // included), not just where the customer record is read.
                    'lead_name' => $passengerName !== '' ? $passengerName : ($booking->meta['lead_name'] ?? null),
                    'lead_phone' => array_key_exists('lead_phone', $data)
                        ? (filled($data['lead_phone']) ? \App\Support\Phone::normalise($data['lead_phone']) : null)
                        : ($booking->meta['lead_phone'] ?? null),
                    // Who booked it, when that's someone other than the passenger.
                    'booked_by' => $leadName !== '' && strcasecmp($leadName, (string) ($data['customer_name'] ?? '')) !== 0
                        ? ($data['customer_name'] ?? null)
                        : (array_key_exists('lead_name', $data) ? null : ($booking->meta['booked_by'] ?? null)),
                    // The landing time shown on the booking page ("Lands (customer)") — it
                    // was never saved on edit, so a re-booked flight kept the OLD time on
                    // the page while the pickup moved (CET-4DA06B, 21 Nov 2026).
                    'flight_landing_at' => ! empty($data['flight_landing_at'])
                        ? \Illuminate\Support\Carbon::parse($data['flight_landing_at'], config('app.timezone'))->toDateTimeString()
                        : ($booking->meta['flight_landing_at'] ?? null),
                    // Hourly hire: the hours were never saved on edit (QA 25 Nov 2026).
                    'hourly_hours' => ($booking->isHourlyHire() && ! empty($data['hours']))
                        ? max(1, (int) $data['hours'])
                        : ($booking->meta['hourly_hours'] ?? null),
                    'suitcases' => $suitcases,
                    'hand_luggage' => $handLuggage,
                    'child_seats' => $childCap,
                    'booster_seats' => $boosterCap,
                    'infant_seats' => $infantCap,
                    'child_seat' => ($childCap + $boosterCap + $infantCap) > 0,
                    'driver_notes' => $driverNotes,
                    'ribbon' => $ribbon,
                    // Structured deposit: amount taken up front + whether it's paid.
                    // Drives the balance owed / cash the driver collects (fare − deposit).
                    'deposit' => (($dep = round((float) ($data['deposit_amount'] ?? 0), 2)) > 0)
                        ? ['amount' => $dep, 'paid' => (bool) ($data['deposit_paid'] ?? false)]
                        : null,
                    'waiting_time' => $waitingTime, // null when unticked
                    'wait_and_return' => $waitingTime !== null, // legacy/convenience flag
                    // Mark the booking edited, and record exactly which fields the
                    // office changed. Untouched fields keep mirroring the calendar
                    // (the source of truth); only edited fields win over it.
                    'manually_edited_at' => now()->toIso8601String(),
                    'edited_fields' => $editedFields,
                    // An explicitly changed contact number wins over the calendar;
                    // an unchanged one leaves any existing override untouched.
                    'contact_override' => $contactOverride ?: ($booking->meta['contact_override'] ?? null),
                ], $this->editExtras($booking, $data)),
                'special_requests' => $data['special_requests'] ?? null,
                'payment_method' => $data['payment_method'],
                'payment_status' => $data['payment_status'] ?? $booking->payment_status,
                'quoted_price' => $data['quoted_price'] ?? null,
                'final_price' => $data['final_price'] ?? null,
            ] + (array_key_exists('corporate_account_id', $data) ? [
                'corporate_account_id' => $data['corporate_account_id'] ?: null,
                'cost_code' => trim((string) ($data['cost_code'] ?? '')) ?: null,
                'corporate_reference' => trim((string) ($data['corporate_reference'] ?? '')) ?: null,
            ] : []))->save();

            // Keep the geocoded coordinates in step with an edited address, so the
            // driver's Waze / Google Maps links (which navigate to the exact point)
            // don't send them to a same-named place miles away — e.g. a different
            // "Whitby's Fish & Chips" branch. Re-geocode the changed end(s); a null
            // result just falls back to an address search, never a stale pin.
            if (array_intersect(['pickup_address', 'destination_address'], $editedFields)) {
                $geocoder = app(\App\Services\GeocodingService::class);
                $geo = $booking->meta['geo'] ?? [];
                if (in_array('pickup_address', $editedFields, true)) {
                    $geo['pickup'] = $geocoder->coords($booking->pickup_address);
                }
                if (in_array('destination_address', $editedFields, true)) {
                    $geo['dropoff'] = $geocoder->coords($booking->destination_address);
                }
                $booking->forceFill(['meta' => array_merge($booking->meta ?? [], ['geo' => $geo])])->save();
            }

            // The booking reference (covering / non-ETO jobs). Only settable here;
            // trimmed, and cleared to null when blanked.
            if (array_key_exists('external_reference', $data)) {
                $ref = trim((string) ($data['external_reference'] ?? ''));
                $refChanged = $ref !== (string) $booking->external_reference;
                $booking->forceFill(['external_reference' => $ref ?: null])->save();

                // For a job WE created (intake / web / manual) we own the calendar
                // event, so rebuild it to show the corrected reference. A
                // calendar- or ETO-sourced booking is left alone (that event is the
                // operator's to manage by hand — never push an amendment to it).
                if ($refChanged && ! in_array($booking->source_system, ['calendar', 'eto'], true)) {
                    $this->calendar->buildFor($booking->fresh(['customer', 'vehicleType', 'airport', 'driver']));
                }
            }

            // Re-sync via stops from the submitted list whenever the edit form
            // included the via field — for ANY leg, so removing or changing a via
            // always persists (a return leg is still the office's to edit; the old
            // "outbound only" rule silently dropped return-leg via edits).
            if (array_key_exists('via_stops', $data)) {
                $booking->stops()->delete();
                foreach (array_values(array_filter(array_map('trim', Arr::get($data, 'via_stops', []) ?? []))) as $i => $address) {
                    $booking->stops()->create(['sequence' => $i + 1, 'address' => $address]);
                }
            }

            // Deliberately DO NOT touch the calendar on an edit. New bookings are
            // auto-added, but edits are the operator's to make on the calendar by
            // hand — the system never pushes an amendment to Google. The booking's
            // own display accessors (displayPickupAddress, viaStops, …) already show
            // the edit everywhere in the app and to drivers.

            // THE OFFICE IS THE BOSS: a name the office types (e.g. the passenger for the
            // meet & greet board) is saved ON THIS BOOKING and always wins — so it sticks
            // even for a repeat customer whose shared record isn't renamed (a name-only
            // change used to be re-filed under the same customer and snap back).
            $typedName = trim((string) ($data['customer_name'] ?? ''));
            if ($typedName !== '' && $typedName !== $priorDisplayName) {
                $fresh = $booking->fresh();
                $fresh->forceFill(['meta' => array_merge($fresh->meta ?? [], ['name_override' => $typedName])])->save();
            }

            // The payment line drives what the DRIVER collects. When the office changes
            // the payment method or the price, record a fresh line so an old "£77.50
            // cash pending" can't linger (QA 25 Nov 2026). The calendar is still never
            // touched on an edit: lines from older calendar copies are ignored instead
            // (Booking::paymentLines reads payment_edited_at).
            $after = $booking->fresh();
            $newFare = $after->final_price ?? $after->quoted_price;
            if ($after->payment_method?->value !== $origPayMethod || (float) $newFare !== (float) $origFare) {
                $method = $after->payment_method?->value;
                $paidSoFar = max($origPaid, $after->depositPaidAmount());
                $text = $method === 'cash' && $newFare !== null
                    ? ($paidSoFar > 0 ? 'Deposit £'.number_format($paidSoFar, 2).' Paid, Balance ' : '')
                        .'£'.number_format(max(0, (float) $newFare - $paidSoFar), 2).' Cash'
                    : ($after->fareIsPaid() ? 'Paid' : 'Pending').' ('.($after->payment_method?->label() ?? 'Card').')';
                $after->forceFill(['meta' => array_merge($after->meta ?? [], [
                    'payment_text' => $text,
                    'payment_edited_at' => now()->toDateTimeString(),
                ])])->save();
            }

            return $booking->refresh();
        });
    }

    /**
     * Given [field => [currentlyDisplayed, submitted]] pairs, return the keys
     * whose submitted value is non-blank and actually differs from what the
     * booking currently shows. Whitespace/case-insensitive so a cosmetic
     * re-type isn't counted as a change.
     *
     * @param  array<string, array{0:mixed,1:mixed}>  $pairs
     * @return array<int, string>
     */
    /** Normalise a submitted datetime-local value to "Y-m-d H:i" for comparison. */
    private function normaliseDateTime(mixed $value): ?string
    {
        if (blank($value)) {
            return null;
        }
        try {
            return \Illuminate\Support\Carbon::parse($value)->format('Y-m-d H:i');
        } catch (\Throwable) {
            return null;
        }
    }

    private function changedFields(Booking $booking, array $pairs): array
    {
        $norm = fn ($v) => strtolower(trim(preg_replace('/\s+/', ' ', (string) ($v ?? ''))));
        $changed = [];
        foreach ($pairs as $key => [$before, $after]) {
            if ($norm($after) !== '' && $norm($before) !== $norm($after)) {
                $changed[] = $key;
            }
        }

        return $changed;
    }

    /** The passenger's name when it isn't the booker's, else null. */
    private function passengerName(array $data, Customer $customer): ?string
    {
        $norm = fn ($v) => mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $v)));
        $lead = trim((string) ($data['lead_name'] ?? ''));
        if ($lead === '') {
            $typed = trim((string) ($data['customer_name'] ?? ''));
            $lead = ($typed !== '' && $norm($typed) !== $norm($customer->name)) ? $typed : '';
        }

        return ($lead !== '' && $norm($lead) !== $norm($customer->name)) ? $lead : null;
    }

    /** The passenger's number for a booking made for someone else (set by resolveCustomer). */
    private ?string $contactForBooking = null;

    private function resolveCustomer(array $data): Customer
    {
        $phone = $data['customer_phone'] ?? null;
        $email = $data['customer_email'] ?? null;

        // "Remember every customer": match on PHONE first; fall back to email
        // only when the booking has no phone. Never merge a phoned booking into a
        // record with a different phone just because an email coincides — that
        // silently files it under the wrong person and texts the wrong number.
        $customer = null;
        $this->contactForBooking = null;
        // BOOKING FOR SOMEONE ELSE (directors, 2 Dec 2026): the booker is found by their
        // EMAIL; the phone typed is the PASSENGER's (Claire's bookings carried Bill's, then
        // Guillaume's number) and belongs to this booking only, never the booker's record.
        // Matching on it split Claire into two records and hid her account credit.
        $norm = fn ($v) => mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $v)));
        $forOther = filled($data['lead_name'] ?? null) && $norm($data['lead_name']) !== $norm($data['customer_name'] ?? '');
        if ($forOther && $email && ($byEmail = Customer::bestByEmail($email))) {
            $digits = fn ($v) => substr(preg_replace('/\D/', '', (string) $v), -9);
            if ($phone && $digits($phone) !== $digits($byEmail->phone)) {
                $this->contactForBooking = $phone;
            }

            return $byEmail;
        }
        if ($phone) {
            // Same number in any stored format (07…, +447…, "07700 900123").
            $customer = (Customer::where('phone', $phone)->first()
                ?? Customer::whereIn('phone', \App\Support\Phone::variants($phone))->first())?->canonical();
        }
        // Booking for someone else on THEIR number (Laura books for Matt, Matt's
        // mobile): the number belongs to a different person, so file it under the
        // booker the office typed (matched by email, or a new record). Never swap
        // the typed booker name/email for the number owner's (28 Nov 2026).
        if ($customer && ! $this->samePerson($customer, (string) ($data['customer_name'] ?? ''), $email)) {
            $customer = Customer::bestByEmail($email);
        }
        if (! $customer && ! $phone && $email) {
            $customer = Customer::bestByEmail($email);
        }

        if (! $customer) {
            if ($forOther && $phone) {
                $this->contactForBooking = $phone; // the passenger's number, on the booking
            }
            $customer = Customer::create([
                'name' => $data['customer_name'],
                'phone' => $forOther ? null : $phone,
                'email' => $email,
                'corporate_account_id' => $data['corporate_account_id'] ?? null,
                'preferred_pickup_address' => $data['pickup_address'],
                'preferred_vehicle_type_id' => $data['vehicle_type_id'],
            ]);
        }

        return $customer;
    }

    /**
     * Is the typed booker the same person as this customer record? Only a typed
     * email AND name that both differ count as someone else: no email (or a
     * matching one) keeps the number's owner, as before.
     */
    private function samePerson(Customer $customer, string $name, ?string $email): bool
    {
        $email = trim((string) $email);
        if ($email === '' || strcasecmp($email, (string) $customer->email) === 0) {
            return true;
        }
        $norm = fn ($v) => mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $v)));

        return $norm($name) === '' || $norm($name) === $norm($customer->name);
    }

    private function recordPrivacyConsent(Customer $customer, array $data): void
    {
        Consent::create([
            'subject_type' => 'customer',
            'subject_id' => $customer->id,
            'email' => $customer->email,
            'type' => 'privacy_notice',
            'granted' => true,
            'version' => config('cet.privacy_policy_version', '1.0'),
            'ip_address' => request()->ip(),
            'granted_at' => now(),
        ]);
    }

    /**
     * Normalise luggage from the form into [suitcases, hand luggage, combined].
     * The form now captures the two counts separately; the combined `luggage`
     * column is kept in sync (falling back to a legacy single `luggage` field).
     *
     * @param  array<string, mixed>  $data
     * @return array{0:int,1:int,2:int}
     */
    private function luggageFrom(array $data): array
    {
        $suitcases = (int) ($data['suitcases'] ?? 0);
        $handLuggage = (int) ($data['hand_luggage'] ?? 0);
        $combined = ($suitcases > 0 || $handLuggage > 0)
            ? $suitcases + $handLuggage
            : (int) ($data['luggage'] ?? 0);

        return [$suitcases, $handLuggage, $combined];
    }

    /**
     * Split a return trip's total fare into [outbound, return] leg prices. The live
     * quote's per-leg figures win when they add up to the total (the office took the
     * quote — this is where a DIFFERENT-priced return keeps its own share). If the
     * office changed the total, it's split in the same ratio as the quote; with no
     * per-leg quote at all it's an even 50/50. A null total stays null on both legs.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: float|null, 1: float|null}
     */
    private function splitReturnFare(array $data): array
    {
        $total = ($data['quoted_price'] ?? null) !== null && $data['quoted_price'] !== ''
            ? round((float) $data['quoted_price'], 2) : null;
        if ($total === null) {
            return [null, null];
        }

        $num = fn ($k) => ($data[$k] ?? null) !== null && $data[$k] !== '' ? round((float) $data[$k], 2) : null;
        $out = $num('leg_price_out');
        $ret = $num('leg_price_return');

        // Quote accepted as-is → use its exact per-leg figures.
        if ($out !== null && $ret !== null && abs(($out + $ret) - $total) < 0.01) {
            return [$out, $ret];
        }
        // Total edited → keep the quote's split ratio.
        if ($out !== null && $ret !== null && ($out + $ret) > 0) {
            $o = round($total * ($out / ($out + $ret)), 2);
            return [$o, round($total - $o, 2)];
        }
        // No per-leg quote → even split.
        $half = round($total / 2, 2);
        return [$half, round($total - $half, 2)];
    }

    private function buildLeg(array $data, Customer $customer, ?User $creator, bool $isReturn, ?string $reference = null): Booking
    {
        // The return leg can run a different vehicle (chosen on the form).
        $vehicleType = VehicleType::findOrFail(
            $isReturn && ! empty($data['return_vehicle_type_id']) ? $data['return_vehicle_type_id'] : $data['vehicle_type_id']
        );

        $isHourly = ($data['journey_type'] ?? 'one_way') === 'hourly';
        $hourlyHours = $isHourly ? (int) ($data['hours'] ?? 0) : null;

        $pickupAt = $isReturn ? $data['return_pickup_at'] : $data['pickup_at'];
        // The return leg defaults to the reverse of the outbound, but the office can
        // enter DIFFERENT return addresses on the form (the return isn't always a
        // straight reverse) — those win when given, otherwise fall back to reversing.
        $pickupAddress = $isReturn
            ? (($data['return_pickup_address'] ?? null) ?: $data['destination_address'])
            : $data['pickup_address'];
        // Hourly hire has no fixed destination — the car is "as directed".
        $destinationAddress = $isHourly
            ? 'As directed (hourly hire)'
            : ($isReturn
                ? (($data['return_destination_address'] ?? null) ?: $data['pickup_address'])
                : $data['destination_address']);

        // Collecting FROM the airport on the outbound leg: the pickup time IS the
        // flight landing time (UK-local, never converted) — the flight is tracked,
        // so the driver adjusts to any delay.
        if (! $isReturn && ! empty($data['flight_landing_at'])
            && \App\Support\AirportMatcher::isAirport($pickupAddress)) {
            $pickupAt = \Illuminate\Support\Carbon::parse($data['flight_landing_at'], config('app.timezone'))->format('Y-m-d H:i:s');
        }

        // The return leg can carry its own party size and luggage (the office
        // changes them on the Return step); blank means the same as the outbound.
        $legData = $data;
        if ($isReturn) {
            foreach (['passengers', 'suitcases', 'hand_luggage'] as $k) {
                $v = $data['return_'.$k] ?? null;
                if ($v !== null && $v !== '') {
                    $legData[$k] = (int) $v;
                }
            }
        }
        [$suitcases, $handLuggage, $luggage] = $this->luggageFrom($legData);
        $legPassengers = (int) ($legData['passengers'] ?? $data['passengers']);

        // Airport details only belong on a leg that COLLECTS from an airport: the
        // outbound's arrival flight, landing time and meet & greet must not be
        // copied onto a return picked up from an office or hotel. A return from an
        // airport takes its own return flight when given.
        $airportPickup = ! $isReturn || \App\Support\AirportMatcher::isAirport($pickupAddress);
        $flightNumber = $isReturn
            ? (trim((string) ($data['return_flight_number'] ?? '')) ?: ($airportPickup ? ($data['flight_number'] ?? null) : null))
            : ($data['flight_number'] ?? null);

        // A return through a DIFFERENT airport (out via Leeds Bradford, back from
        // Manchester) takes its own airport, not the outbound's (QA 25 Nov 2026: the
        // return was titled "LBA" while the driver went to MAN).
        $legAirportId = $data['airport_id'] ?? null;
        if ($isReturn) {
            $retCode = \App\Support\AirportMatcher::codeFor($pickupAddress, $destinationAddress);
            if ($retCode) {
                $legAirportId = \App\Models\Airport::where('code', $retCode)->where('is_active', true)->value('id') ?? $legAirportId;
            }
        }

        $booking = Booking::create([
            'reference' => $reference ?? Booking::generateReference(),
            'customer_id' => $customer->id,
            'corporate_account_id' => $data['corporate_account_id'] ?? null,
            'cost_code' => $data['cost_code'] ?? null,
            'corporate_reference' => $data['corporate_reference'] ?? null,
            'vehicle_type_id' => $vehicleType->id,
            'airport_id' => $legAirportId,
            'journey_type' => $data['journey_type'] ?? 'one_way',
            'is_return_leg' => $isReturn,
            'pickup_at' => $pickupAt,
            'pickup_address' => $pickupAddress,
            'pickup_postcode' => $isReturn ? (($data['return_pickup_postcode'] ?? null) ?: ($data['destination_postcode'] ?? null)) : ($data['pickup_postcode'] ?? null),
            'destination_address' => $destinationAddress,
            'destination_postcode' => $isReturn ? (($data['return_destination_postcode'] ?? null) ?: ($data['pickup_postcode'] ?? null)) : ($data['destination_postcode'] ?? null),
            'flight_number' => $flightNumber ? strtoupper($flightNumber) : null,
            'passengers' => $legPassengers,
            'luggage' => $luggage,
            'meta' => array_filter([
                // Booking FOR someone else (directors, 16 Nov 2026: Nicola Wright books and pays
                // for her clients). The customer record stays the BOOKER (email/phone/payment);
                // the passenger's name goes on the job. Also when the name typed differs from
                // the customer the email/phone matched — never swap the typed name away.
                'lead_name' => ($lead = $this->passengerName($data, $customer)) ?: null,
                // The passenger's own number (booked for someone else): this booking's
                // contact for the driver and masking, never written onto the booker.
                'contact_override' => $this->contactForBooking,
                // The passenger's OWN mobile (driver/masking on the day), separate from the booker.
                'lead_phone' => filled($data['lead_phone'] ?? null) ? \App\Support\Phone::normalise($data['lead_phone']) : null,
                'booked_by' => $lead ? $customer->name : null,
                // Same vehicle × N (e.g. 2 V-Class for 10 people); price is for all of them.
                'vehicle_count' => ($vc = (int) ($data['vehicle_count'] ?? 1)) > 1 ? min($vc, 5) : null,
                'suitcases' => $suitcases,
                'hand_luggage' => $handLuggage,
                'driver_notes' => trim((string) ($data['driver_notes'] ?? '')) ?: null,
                'hourly_hours' => $hourlyHours,
                // Meet & greet detail (ETO parity): the name board the driver holds
                // up and where to wait. Carried onto both legs of a return.
                'meeting_board' => trim((string) ($data['meeting_board'] ?? '')) ?: null,
                'meeting_point' => trim((string) ($data['meeting_point'] ?? '')) ?: null,
                // How the booking came in (phone / WhatsApp / email / …) — office record.
                'enquiry_source' => $data['booking_source'] ?? null,
                'heard_about' => $data['heard_about'] ?? null,
                // Extras — same set the customer widget captures (child-seat counts are
                // capped at the passenger count), so the calendar marks and the driver
                // sheet show them.
                // Only on a leg that COLLECTS from an airport — never a drop-off to one.
                'meet_greet' => (! empty($data['meet_greet']) && \App\Support\AirportMatcher::isAirport($pickupAddress)) ?: null,
                // Flight landing time (airport arrivals) — kept so the office can
                // track the flight and time the pickup; UK-local like all CET times.
                'flight_landing_at' => (! empty($data['flight_landing_at']) && ! $isReturn)
                    ? \Illuminate\Support\Carbon::parse($data['flight_landing_at'], config('app.timezone'))->toDateTimeString()
                    : null,
                'child_seats' => min((int) ($data['child_seats'] ?? 0), $legPassengers) ?: null,
                'booster_seats' => min((int) ($data['booster_seats'] ?? 0), $legPassengers) ?: null,
                'infant_seats' => min((int) ($data['infant_seats'] ?? 0), $legPassengers) ?: null,
                'child_seat' => (((int) ($data['child_seats'] ?? 0)) + ((int) ($data['booster_seats'] ?? 0)) + ((int) ($data['infant_seats'] ?? 0))) > 0 ?: null,
                'ribbon' => ! empty($data['ribbon']) ?: null,
                'wheelchair' => ! empty($data['wheelchair']) ?: null,
                // Structured deposit on the OUTBOUND leg (the fare lives there).
                'deposit' => (! $isReturn && ($dep = round((float) ($data['deposit_amount'] ?? 0), 2)) > 0)
                    ? ['amount' => $dep, 'paid' => (bool) ($data['deposit_paid'] ?? false)]
                    : null,
            ], fn ($v) => $v !== null && $v !== '' && $v !== false),
            'special_requests' => $data['special_requests'] ?? null,
            'status' => BookingStatus::Pending,
            // The quoted price is the TOTAL for the journey — keep it on the
            // outbound leg only so a return isn't double-counted in revenue.
            'quoted_price' => $isReturn ? ($data['return_quoted_price'] ?? null) : ($data['quoted_price'] ?? null),
            'payment_method' => $data['payment_method'] ?? PaymentMethod::Card->value,
            'source' => $creator?->isCorporateClient() ? 'portal' : 'phone',
            'created_by' => $creator?->id,
        ]);

        // Via stops are charged on EACH leg of a return (directors, Nov 2026 — the
        // price strip bills the stop fee on both legs), so the return leg carries them
        // too, in reverse order as it drives back. They used to be saved on the outbound
        // only, so the return was billed for a stop the driver never saw.
        $via = array_values(array_filter(Arr::get($data, 'via_stops', []) ?? []));
        if ($isReturn) {
            // The office's own return stops win (4 Dec 2026); otherwise the outbound's, reversed.
            $retVia = array_values(array_filter(array_map('trim', (array) Arr::get($data, 'return_via_stops', []))));
            // The office form sends its return box as it stands (return_stops_set), so an
            // emptied box means no stops on the return; other callers keep the old rule.
            $via = ! empty($data['return_stops_set']) ? $retVia : ($retVia ?: array_reverse($via));
        }
        foreach ($via as $i => $address) {
            $booking->stops()->create([
                'sequence' => $i + 1,
                'address' => $address,
            ]);
        }

        return $booking;
    }

    /**
     * The extra options on the Edit form (Nov 2026): vehicles, meet & greet with its
     * name board / meeting point, wheelchair, how it came in. Only keys the form
     * actually sent are touched, so an older form or another caller can't wipe them.
     */
    private function editExtras(Booking $booking, array $data): array
    {
        $out = [];
        if (array_key_exists('vehicle_count', $data)) {
            $vc = (int) ($data['vehicle_count'] ?: 1);
            $out['vehicle_count'] = $vc > 1 ? min($vc, 5) : null;
        }
        if (array_key_exists('meet_greet', $data)) {
            $on = (bool) $data['meet_greet'];
            $out['meet_greet'] = $on ?: null;
            if (! $on) {
                $out['meet_and_greet'] = null; // legacy key from imports
            }
        }
        foreach (['meeting_board', 'meeting_point'] as $k) {
            if (array_key_exists($k, $data)) {
                $out[$k] = trim((string) $data[$k]) ?: null;
            }
        }
        if (array_key_exists('wheelchair', $data)) {
            $out['wheelchair'] = (bool) $data['wheelchair'] ?: null;
        }
        if (array_key_exists('heard_about', $data)) {
            $out['heard_about'] = $data['heard_about'] ?: ($booking->meta['heard_about'] ?? null);
        }
        if (array_key_exists('booking_source', $data)) {
            $out['enquiry_source'] = $data['booking_source'] ?: ($booking->meta['enquiry_source'] ?? null);
        }

        return $out;
    }
}
