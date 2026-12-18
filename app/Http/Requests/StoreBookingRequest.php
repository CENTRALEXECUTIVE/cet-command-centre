<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use App\Models\CorporateAccount;
use App\Models\VehicleType;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Full validation for the smart booking form. Covers passenger/customer detail,
 * journey (pickup, destination, via stops, return), flight, vehicle, corporate
 * reference + mandatory cost codes, payment method and GDPR consent.
 */
class StoreBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Admins create bookings on behalf of customers; corporate clients book
        // for their own account.
        return $this->user()?->isAdmin() || $this->user()?->isCorporateClient();
    }

    /**
     * Put the contact number into ETO's international format (+447…, +1…),
     * read in the country picked beside the box (default UK).
     */
    /**
     * "Account" as the payment needs a business account to invoice, or the job is never
     * billed (the monthly invoice only picks up bookings tied to an account). If the
     * office left the Corporate account box blank, use the account the customer's email
     * belongs to (directors, 18 Dec 2026).
     */
    private function fillAccountFromCustomer(): void
    {
        if ($this->input('payment_method') !== 'account' || filled($this->input('corporate_account_id'))) {
            return;
        }
        $email = strtolower(trim((string) $this->input('customer_email')));
        if ($email === '') {
            return;
        }
        $id = \App\Models\CorporateContact::whereRaw('LOWER(email) = ?', [$email])
            ->whereHas('corporateAccount', fn ($q) => $q->where('is_active', true))->value('corporate_account_id')
            ?? \App\Models\CorporateAccount::where('is_active', true)->whereRaw('LOWER(billing_email) = ?', [$email])->value('id')
            ?? \App\Models\Customer::whereRaw('LOWER(email) = ?', [$email])->whereNotNull('corporate_account_id')
                ->whereHas('corporateAccount', fn ($q) => $q->where('is_active', true))->value('corporate_account_id');
        if ($id) {
            $this->merge(['corporate_account_id' => $id]);
        }
    }

    protected function prepareForValidation(): void
    {
        $this->fillAccountFromCustomer();
        // A company client always books on THEIR OWN account (never private, never
        // someone else's) — or the booking vanished from their list (QA 25 Nov 2026).
        $user = $this->user();
        if ($user && $user->isCorporateClient()) {
            $mine = $user->corporateAccounts()->where('is_active', true)->pluck('corporate_accounts.id');
            if ($mine->isNotEmpty() && ! $mine->contains((int) $this->input('corporate_account_id'))) {
                $this->merge(['corporate_account_id' => $mine->first()]);
            }
        }
        if ($this->has('customer_phone')) {
            $this->merge(['customer_phone' => \App\Support\Phone::normalise(
                $this->input('customer_phone'),
                $this->input('customer_phone_country', 'GB'),
            )]);
        }
    }

    /** Frontend types; admins may also book the Backend-only ones (Settings → Vehicles). */
    private function bookableVehicle(): \Illuminate\Validation\Rules\Exists
    {
        $backend = $this->user()?->isAdmin() ? VehicleType::backendOnlySlugs() : [];

        // Nested so it reads id = ? AND (is_active OR backend-only), never "… OR x" on its own.
        return Rule::exists('vehicle_types', 'id')->where(fn ($q) => $q->where(function ($w) use ($backend) {
            $w->where('is_active', true);
            if ($backend) {
                $w->orWhereIn('slug', $backend);
            }
        }));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Customer / passenger
            'customer_name' => ['required', 'string', 'max:120'],
            'lead_name' => ['nullable', 'string', 'max:120'],
            'lead_phone' => ['nullable', 'string', 'max:32'],
            // Contact is OPTIONAL — a 3rd-party / cover job from another operator
            // often has no customer phone or email, but we still add it to fulfil it.
            'customer_phone' => ['nullable', 'string', 'max:32'],
            'customer_email' => ['nullable', 'email', 'max:160'],

            // Service
            'vehicle_type_id' => ['required', $this->bookableVehicle()],
            'airport_id' => ['nullable', Rule::exists('airports', 'id')],

            // Journey
            'journey_type' => ['required', Rule::in(['one_way', 'return', 'hourly'])],
            'pickup_at' => ['required', 'date', 'after:now'],
            'pickup_address' => ['required', 'string', 'max:500'],
            'pickup_postcode' => ['nullable', 'string', 'max:16'],
            // Destination isn't needed for hourly hire ("as directed").
            'destination_address' => ['required_unless:journey_type,hourly', 'nullable', 'string', 'max:500'],
            'destination_postcode' => ['nullable', 'string', 'max:16'],
            // Optional DIFFERENT return-leg addresses (a return isn't always a straight
            // reverse). Blank → the return reverses the outbound, as before.
            'return_pickup_address' => ['nullable', 'string', 'max:500'],
            'return_pickup_postcode' => ['nullable', 'string', 'max:16'],
            'return_destination_address' => ['nullable', 'string', 'max:500'],
            'return_destination_postcode' => ['nullable', 'string', 'max:16'],
            // Per-leg fares from the live quote (hidden), so a return stores its own
            // price on each leg (outbound …A and return …B) instead of the whole
            // total on one. Blank → the total is split evenly.
            'leg_price_out' => ['nullable', 'numeric', 'min:0'],
            'leg_price_return' => ['nullable', 'numeric', 'min:0'],
            // The return leg's own vehicle (blank = same as outbound) and its own
            // flight (a return collected from an airport is a different flight).
            'return_vehicle_type_id' => ['nullable', $this->bookableVehicle()],
            'return_flight_number' => ['nullable', 'string', 'max:32'],
            // The return leg's own passengers and luggage (blank = same as outbound),
            // for when the party changes on the way back.
            'return_passengers' => ['nullable', 'integer', 'min:1', 'max:60'],
            'return_suitcases' => ['nullable', 'integer', 'min:0', 'max:30'],
            'return_hand_luggage' => ['nullable', 'integer', 'min:0', 'max:30'],
            // Hourly hire: how many hours the car + driver are booked for.
            'hours' => ['nullable', 'required_if:journey_type,hourly', 'integer', 'min:1', 'max:24'],
            'via_stops' => ['nullable', 'array', 'max:10'],
            'via_stops.*' => ['nullable', 'string', 'max:500'],
            // The RETURN leg's own stops (directors, 4 Dec 2026: couldn't add a stop to a return).
            'return_via_stops' => ['nullable', 'array', 'max:10'],
            'return_stops_set' => ['nullable', 'boolean'],
            'return_via_stops.*' => ['nullable', 'string', 'max:500'],
            'flight_number' => ['nullable', 'string', 'max:32'],
            'flight_landing_at' => ['nullable', 'date'],
            'passengers' => ['required', 'integer', 'min:1', 'max:60'],
            // Same vehicle × this many (e.g. 2 V-Class for 10 people). Price is per job.
            'vehicle_count' => ['nullable', 'integer', 'min:1', 'max:5'],
            'luggage' => ['nullable', 'integer', 'min:0', 'max:30'],
            'suitcases' => ['nullable', 'integer', 'min:0', 'max:30'],
            'hand_luggage' => ['nullable', 'integer', 'min:0', 'max:30'],
            'special_requests' => ['nullable', 'string', 'max:1000'],
            'driver_notes' => ['nullable', 'string', 'max:2000'],

            // Meet & greet detail (ETO parity): the name the driver holds up and
            // where to wait.
            'meeting_board' => ['nullable', 'string', 'max:160'],
            'meeting_point' => ['nullable', 'string', 'max:300'],

            // How the booking reached the office (phone / WhatsApp / email / …),
            // recorded for the office. Free-ish but constrained to the known set.
            'booking_source' => ['nullable', Rule::in(['phone', 'whatsapp', 'email', 'website', 'repeat', 'other'])],
            'heard_about' => ['nullable', Rule::in(array_keys(\App\Models\Booking::HEARD_ABOUT))],

            // VAT invoice (billed by Central Executive Transfers Ltd via Square,
            // +20% VAT). The company details for the invoice are optional — the
            // office captures what the customer gives on the phone.
            'vat_invoice' => ['nullable', 'boolean'],
            'vat_company' => ['nullable', 'string', 'max:160'],
            'vat_number' => ['nullable', 'string', 'max:32'],
            'vat_address' => ['nullable', 'string', 'max:500'],

            // Extras (same set the customer widget offers).
            'meet_greet' => ['nullable', 'boolean'],
            'child_seats' => ['nullable', 'integer', 'min:0', 'max:8'],
            'booster_seats' => ['nullable', 'integer', 'min:0', 'max:8'],
            'infant_seats' => ['nullable', 'integer', 'min:0', 'max:8'],
            'ribbon' => ['nullable', 'boolean'],
            'wheelchair' => ['nullable', 'boolean'],

            // Return leg (paired booking)
            'return_pickup_at' => ['nullable', 'required_if:journey_type,return', 'date', 'after:pickup_at'],

            // Corporate
            'corporate_account_id' => ['nullable', Rule::exists('corporate_accounts', 'id')->where('is_active', true)],
            'cost_code' => ['nullable', 'string', 'max:64'],
            'corporate_reference' => ['nullable', 'string', 'max:120'],

            // Commercials
            'payment_method' => ['required', Rule::in(PaymentMethod::values())],
            'quoted_price' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'deposit_amount' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'deposit_paid' => ['nullable', 'boolean'],
            'voucher' => ['nullable', 'string', 'max:40'],

            // GDPR — explicit consent at the point of collection.
            'privacy_consent' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'privacy_consent.accepted' => 'You must accept the privacy notice to submit a booking.',
            'pickup_at.after' => 'The pickup time must be in the future.',
            'return_pickup_at.after' => 'The return pickup must be after the outbound pickup.',
            'customer_phone.required_without' => 'Provide a phone number or an email address for the customer.',
            'hours.required_if' => 'Enter how many hours the hourly hire is for.',
            'destination_address.required_unless' => 'A destination is required (or choose hourly hire for an "as directed" job).',
        ];
    }

    /**
     * Cross-field rules: passenger capacity for the chosen vehicle, and a
     * mandatory cost code when the corporate account requires one.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->input('payment_method') === 'account' && blank($this->input('corporate_account_id'))
                && true) {
                $validator->errors()->add('payment_method',
                    'Choose which business account to invoice in the "Corporate account" box (or create one under Business accounts), or pick Card or Cash.');
            }
            // Passenger count must fit the selected vehicle type.
            // Several vehicles of the same type seat that many times more.
            $vehicleType = VehicleType::find($this->input('vehicle_type_id'));
            $cars = max(1, min(5, (int) ($this->input('vehicle_count') ?: 1)));
            if ($vehicleType && (int) $this->input('passengers') > $vehicleType->passenger_capacity * $cars) {
                $validator->errors()->add(
                    'passengers',
                    $cars > 1
                        ? "{$cars} × {$vehicleType->name} seat up to ".($vehicleType->passenger_capacity * $cars).' passengers.'
                        : "The {$vehicleType->name} seats up to {$vehicleType->passenger_capacity} passengers — set Vehicles to 2 or more for a bigger group."
                );
            }

            // Cost codes are optional (directors, 9 Nov 2026): never block a booking
            // for a missing one, even on an account marked "cost code required".
        });
    }
}
