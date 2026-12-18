<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use App\Models\VehicleType;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validation for amending an existing booking. Lighter than StoreBookingRequest:
 * no GDPR re-consent (already captured at creation) and the pickup time may be
 * in the past (an operator can correct a historical/imported job). The return
 * leg is a separate booking and is amended on its own.
 */
class UpdateBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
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
        if ($this->has('customer_phone')) {
            $this->merge(['customer_phone' => \App\Support\Phone::normalise(
                $this->input('customer_phone'),
                $this->input('customer_phone_country', 'GB'),
            )]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Customer contact (updates the linked customer record).
            'customer_name' => ['required', 'string', 'max:120'],
            // Contact is OPTIONAL — a 3rd-party / cover job from another operator
            // often has no customer phone or email, but we still add it to fulfil it.
            'customer_phone' => ['nullable', 'string', 'max:32'],
            'customer_email' => ['nullable', 'email', 'max:160'],

            // Service
            'vehicle_type_id' => ['required', Rule::exists('vehicle_types', 'id')],
            'airport_id' => ['nullable', Rule::exists('airports', 'id')],

            // Journey
            'pickup_at' => ['required', 'date'],
            'pickup_address' => ['required', 'string', 'max:500'],
            'destination_address' => ['required_unless:journey_type,hourly', 'nullable', 'string', 'max:500'],
            // Same options as the New booking form (Nov 2026).
            'vehicle_count' => ['nullable', 'integer', 'min:1', 'max:5'],
            'meet_greet' => ['nullable', 'boolean'],
            'meeting_board' => ['nullable', 'string', 'max:160'],
            'meeting_point' => ['nullable', 'string', 'max:300'],
            'wheelchair' => ['nullable', 'boolean'],
            'corporate_account_id' => ['nullable', 'integer', 'exists:corporate_accounts,id'],
            'cost_code' => ['nullable', 'string', 'max:60'],
            'corporate_reference' => ['nullable', 'string', 'max:120'],
            'booking_source' => ['nullable', 'in:phone,whatsapp,email,website,repeat,other'],
            'heard_about' => ['nullable', 'in:'.implode(',', array_keys(\App\Models\Booking::HEARD_ABOUT))],
            'via_stops' => ['nullable', 'array', 'max:10'],
            'via_stops.*' => ['nullable', 'string', 'max:500'],
            // The RETURN leg's own stops (directors, 4 Dec 2026: couldn't add a stop to a return).
            'return_via_stops' => ['nullable', 'array', 'max:10'],
            'return_stops_set' => ['nullable', 'boolean'],
            'return_via_stops.*' => ['nullable', 'string', 'max:500'],
            'flight_number' => ['nullable', 'string', 'max:32'],
            'passengers' => ['required', 'integer', 'min:1', 'max:60'],
            'luggage' => ['nullable', 'integer', 'min:0', 'max:30'],
            'suitcases' => ['nullable', 'integer', 'min:0', 'max:30'],
            'hand_luggage' => ['nullable', 'integer', 'min:0', 'max:30'],
            'child_seats' => ['nullable', 'integer', 'min:0', 'max:8'],
            'booster_seats' => ['nullable', 'integer', 'min:0', 'max:8'],
            'infant_seats' => ['nullable', 'integer', 'min:0', 'max:8'],
            'special_requests' => ['nullable', 'string', 'max:1000'],
            'driver_notes' => ['nullable', 'string', 'max:2000'],

            // The booking reference shown on the calendar / to the driver — for
            // covering or non-ETO jobs the office keys off another firm's ref.
            'external_reference' => ['nullable', 'string', 'max:60'],

            // Extras the driver needs flagged.
            'ribbon' => ['nullable', 'boolean'],
            'waiting' => ['nullable', 'boolean'],
            'waiting_where' => ['nullable', Rule::in(['pickup', 'stop'])],
            'waiting_minutes' => ['nullable', 'integer', 'min:0', 'max:600'],

            // Same extra fields as the New booking form, now that Edit uses it (20 Nov 2026).
            'lead_name' => ['nullable', 'string', 'max:120'],
            'lead_phone' => ['nullable', 'string', 'max:32'],
            'journey_type' => ['nullable', Rule::in(['one_way', 'return', 'hourly'])],
            // Edit covers the whole trip (28 Nov 2026): the Return step's fields.
            'return_pickup_at' => ['nullable', 'required_if:journey_type,return', 'date', 'after:pickup_at'],
            'return_pickup_address' => ['nullable', 'string', 'max:500'],
            'return_pickup_postcode' => ['nullable', 'string', 'max:16'],
            'return_destination_address' => ['nullable', 'string', 'max:500'],
            'return_destination_postcode' => ['nullable', 'string', 'max:16'],
            'return_vehicle_type_id' => ['nullable', Rule::exists('vehicle_types', 'id')],
            'return_flight_number' => ['nullable', 'string', 'max:32'],
            'return_passengers' => ['nullable', 'integer', 'min:1', 'max:60'],
            'return_suitcases' => ['nullable', 'integer', 'min:0', 'max:30'],
            'return_hand_luggage' => ['nullable', 'integer', 'min:0', 'max:30'],
            'leg_price_out' => ['nullable', 'numeric', 'min:0'],
            'leg_price_return' => ['nullable', 'numeric', 'min:0'],
            'hours' => ['nullable', 'integer', 'min:1', 'max:24'],
            'pickup_postcode' => ['nullable', 'string', 'max:16'],
            'destination_postcode' => ['nullable', 'string', 'max:16'],
            'flight_landing_at' => ['nullable', 'date'],
            'vat_invoice' => ['nullable', 'boolean'],
            'vat_company' => ['nullable', 'string', 'max:160'],
            'vat_number' => ['nullable', 'string', 'max:32'],
            'vat_address' => ['nullable', 'string', 'max:500'],

            // Commercials
            'payment_method' => ['required', Rule::in(PaymentMethod::values())],
            'deposit_amount' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'deposit_paid' => ['nullable', 'boolean'],
            'payment_status' => ['nullable', Rule::in(['pending', 'paid', 'refunded'])],
            'quoted_price' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'final_price' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ];
    }

    public function messages(): array
    {
        return [
            'customer_phone.required_without' => 'Provide a phone number or an email address for the customer.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->input('payment_method') === 'account' && blank($this->input('corporate_account_id'))
                && $this->route('booking')?->payment_method?->value !== 'account' || filled($this->route('booking')?->corporate_account_id)) {
                $validator->errors()->add('payment_method',
                    'Choose which business account to invoice in the "Corporate account" box (or create one under Business accounts), or pick Card or Cash.');
            }
            $vehicleType = VehicleType::find($this->input('vehicle_type_id'));
            if (! $vehicleType) {
                return;
            }

            // Capacity is across ALL cars on the job (lead + extra cars), so a big
            // group split over several vehicles is allowed once the cars are added.
            $booking = $this->route('booking');
            $cars = max($booking instanceof \App\Models\Booking ? max(1, $booking->carCount()) : 1, (int) ($this->input('vehicle_count') ?: ($booking instanceof \App\Models\Booking ? ($booking->meta['vehicle_count'] ?? 1) : 1)));
            $seats = $vehicleType->passenger_capacity * $cars;

            if ((int) $this->input('passengers') > $seats) {
                $validator->errors()->add('passengers', $cars > 1
                    ? "Your {$cars} cars seat up to {$seats} passengers — add another car for a bigger group."
                    : "The {$vehicleType->name} seats up to {$vehicleType->passenger_capacity} — add extra cars (below) for a bigger group.");
            }
        });
    }
}
