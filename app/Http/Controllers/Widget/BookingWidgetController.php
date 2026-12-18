<?php

namespace App\Http\Controllers\Widget;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\CorporateAccount;
use App\Models\CorporateContact;
use App\Models\Customer;
use App\Models\VehicleType;
use App\Services\Payments\PaymentGateway;
use App\Services\Pricing\QuoteService;
use App\Services\Watchdog\AdminAlerts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;

/**
 * Public, embeddable web-booking widgets (mirrors EasyTaxiOffice's Web Widgets):
 * a "mini" quick-price checker that a customer uses on the marketing site. Served
 * from the Command Centre and dropped into the website by iframe — the live site
 * itself is never touched. Uses the existing CET pricing (fixed matrix + free-roam
 * distance), so no AI cost and nothing is written per keystroke.
 */
class BookingWidgetController extends Controller
{
    public function __construct(
        private readonly QuoteService $quotes,
        private readonly AdminAlerts $adminAlerts,
        private readonly PaymentGateway $payments,
    ) {}

    /** Domains allowed to embed the widget in an iframe. */
    private function frameAncestors(): string
    {
        return "frame-ancestors 'self' https://centralexecutivetransfers.co.uk "
            .'https://*.centralexecutivetransfers.co.uk http://localhost:* http://127.0.0.1:*';
    }

    /** The mini quick-price widget page (embeddable). */
    public function mini(): \Illuminate\Http\Response
    {
        $vehicleTypes = VehicleType::where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name', 'slug', 'passenger_capacity', 'luggage_capacity']);

        return response()
            ->view('widget.mini', ['vehicleTypes' => $vehicleTypes])
            ->header('Content-Security-Policy', $this->frameAncestors());
    }

    /** Instant price for the widget (JSON). Lightweight — no AI, no saved quote. */
    public function price(Request $request): JsonResponse
    {
        $data = $request->validate([
            'pickup' => ['required', 'string', 'max:500'],
            'destination' => ['required', 'string', 'max:500'],
            'vehicle_type_id' => ['required', Rule::exists('vehicle_types', 'id')],
        ]);

        $vehicleType = VehicleType::findOrFail($data['vehicle_type_id']);
        $result = $this->quotes->quote($data['pickup'], $data['destination'], $vehicleType);

        return response()->json([
            'price' => $result['price'],
            'basis' => $result['basis'],
            'fixed' => $result['fixed'],
            'formatted' => $result['price'] !== null ? '£'.number_format($result['price'], 0) : 'Price on request',
            'vehicle' => $vehicleType->name,
        ]);
    }

    /**
     * The Google Ads / analytics attribution params we carry from the landing URL
     * through to the booking (so a booking can be traced back to the ad that won
     * it, and an offline conversion can be imported later). Captured from the
     * iframe's own query string — the embed snippet forwards the parent page's.
     *
     * @return array<string, string>
     */
    private function marketingParams(Request $request): array
    {
        // + social/Microsoft click ids (26 Nov 2026) and the website page they booked from.
        $keys = ['gclid', 'gbraid', 'wbraid', 'fbclid', 'ttclid', 'msclkid', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'ref_page'];

        $out = [];
        foreach ($keys as $k) {
            $v = trim((string) $request->input($k, ''));
            if ($v !== '' && mb_strlen($v) <= 300) {
                $out[$k] = $v;
            }
        }

        // The page of OUR website the form was opened from (the iframe's referrer), so a
        // booking shows e.g. "booked from /manchester-airport-transfers". Never another site.
        if (! isset($out['ref_page']) && $request->isMethod('get')) {
            $ref = (string) $request->headers->get('referer', '');
            $host = strtolower((string) parse_url($ref, PHP_URL_HOST));
            if ($host !== '' && str_ends_with($host, 'centralexecutivetransfers.co.uk') && $host !== strtolower($request->getHost())) {
                $page = (string) parse_url($ref, PHP_URL_PATH);
                $out['ref_page'] = mb_substr($page === '' ? '/' : $page, 0, 300);
            }
        }

        return $out;
    }

    /** The full booking widget page (embeddable): complete a booking REQUEST. */
    public function book(Request $request): \Illuminate\Http\Response
    {
        // The Minibus XL is shown to the customer ONLY when their party/luggage is
        // too big for the standard 8-Seater (revealed client-side); otherwise the
        // standard Minibus shows in its place. It's still in the list so the card
        // and its price are ready to appear the instant it's needed.
        $vehicleTypes = VehicleType::where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name', 'slug', 'passenger_capacity', 'luggage_capacity']);

        // Already signed in this browser (via My Account or the widget)? Prefill and,
        // for a business account, unlock the "Account" payment option on load.
        $me = ($sid = $request->session()->get(CustomerAccountController::SESSION_KEY))
            ? Customer::find($sid) : null;
        // A merged record hands over to the live one (and the session follows).
        if ($me && ($me = $me->canonical())->id !== (int) $sid) {
            $request->session()->put(CustomerAccountController::SESSION_KEY, $me->id);
        }
        $meAccount = $me ? $this->resolveAccountFor($me) : null;

        return response()
            ->view('widget.book', [
                'vehicleTypes' => $vehicleTypes,
                'done' => false,
                'surcharges' => \App\Support\Surcharges::rates(),
                'vatPercent' => app(\App\Services\Payments\VatService::class)->ratePercent(),
                'me' => $me ? ['name' => $me->name, 'email' => $me->email, 'phone' => $me->phone] : null,
                'meAccount' => $meAccount ? ['name' => $meAccount->name, 'code' => $meAccount->account_code] : null,
                'passwordLogin' => Customer::passwordLoginAvailable(),
                // Google Ads attribution from the landing URL (forwarded into the
                // iframe by the embed) — rendered as hidden fields so the booking
                // carries it through.
                'marketing' => $this->marketingParams($request),
            ])
            ->header('Content-Security-Policy', $this->frameAncestors());
    }

    /**
     * Is this email a recognised business-account contact? The widget calls this
     * as the customer types their email and, if so, reveals the "Account (monthly
     * invoice)" payment option — so only approved account users ever see it.
     */
    public function accountCheck(Request $request): JsonResponse
    {
        $account = $this->findAccountByEmail((string) $request->query('email', ''));

        return response()->json($account
            ? ['account' => true, 'name' => $account->name]
            : ['account' => false]);
    }

    /**
     * Sign a customer in from the booking widget (email + password) so they can
     * book on account. Sets the shared My-Account session and reports whether they
     * hold an active business account (which unlocks the "Account" payment option).
     */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:160'],
            'password' => ['required', 'string'],
        ]);

        $email = \Illuminate\Support\Str::lower(trim($data['email']));
        $customer = Customer::whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $customer || ! $customer->checkPassword($data['password'])) {
            return response()->json(['ok' => false], 422);
        }

        $request->session()->put(CustomerAccountController::SESSION_KEY, $customer->id);
        $account = $this->resolveAccountFor($customer);

        return response()->json([
            'ok' => true,
            'name' => $customer->name,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'account' => $account ? ['name' => $account->name, 'code' => $account->account_code] : null,
        ]);
    }

    /** An active business account whose contact (or billing) email matches. */
    private function findAccountByEmail(?string $email): ?CorporateAccount
    {
        $email = strtolower(trim((string) $email));
        if ($email === '' || ! str_contains($email, '@')) {
            return null;
        }

        $contact = CorporateContact::whereRaw('LOWER(email) = ?', [$email])
            ->whereHas('corporateAccount', fn ($q) => $q->where('is_active', true))
            ->first();
        if ($contact) {
            return $contact->corporateAccount;
        }

        return CorporateAccount::where('is_active', true)
            ->whereRaw('LOWER(billing_email) = ?', [$email])
            ->first();
    }

    /** The account this customer may book on: their linked account, else by email. */
    private function resolveAccountFor(Customer $customer): ?CorporateAccount
    {
        if ($customer->corporate_account_id) {
            $linked = CorporateAccount::find($customer->corporate_account_id);
            if ($linked && $linked->is_active) {
                return $linked;
            }
        }

        return $this->findAccountByEmail($customer->email);
    }

    /**
     * Instant prices for EVERY vehicle for a journey (JSON), so the widget can show
     * a price on each card. Lightweight — the existing pricing engine, nothing saved.
     */
    public function prices(Request $request): JsonResponse
    {
        $data = $request->validate([
            'pickup' => ['required', 'string', 'max:500'],
            'destination' => ['required', 'string', 'max:500'],
            'pickup_at' => ['nullable', 'string', 'max:40'],
            // The rest of the customer's choices, so the card/total shown is EXACTLY
            // what store() will charge (computed by the same TripPricer, no JS maths).
            'journey_type' => ['nullable', Rule::in(['one_way', 'return', 'hourly'])],
            'return_pickup_at' => ['nullable', 'string', 'max:40'],
            'return_pickup' => ['nullable', 'string', 'max:500'],
            'return_destination' => ['nullable', 'string', 'max:500'],
            'child_seats' => ['nullable', 'integer', 'min:0', 'max:20'],
            'booster_seats' => ['nullable', 'integer', 'min:0', 'max:20'],
            'infant_seats' => ['nullable', 'integer', 'min:0', 'max:20'],
            'stops' => ['nullable', 'integer', 'min:0', 'max:10'],
            'return_stops' => ['nullable', 'integer', 'min:0', 'max:10'],
            'ribbons' => ['nullable', 'boolean'],
            'wheelchair' => ['nullable', 'boolean'],
            'vat_invoice' => ['nullable', 'boolean'],
            'voucher' => ['nullable', 'string', 'max:40'],
        ]);

        $pickupAt = $this->parsePickupAt($data['pickup_at'] ?? null);
        $isReturn = ($data['journey_type'] ?? 'one_way') === 'return';
        $returnAt = $isReturn ? $this->parsePickupAt($data['return_pickup_at'] ?? null) : null;
        $seats = $this->cappedSeats($data);
        $pricer = app(\App\Services\Pricing\TripPricer::class);

        $options = VehicleType::where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name', 'slug'])
            ->map(function (VehicleType $type) use ($data, $pickupAt, $isReturn, $returnAt, $seats, $pricer) {
                // 'price' stays the plain one-way journey fare (incl. any time surcharge)
                // for older callers; 'total' is the whole trip the customer pays.
                $q = $this->quotes->quote($data['pickup'], $data['destination'], $type, $pickupAt);
                $trip = $pricer->price($type, [
                    'pickup' => $data['pickup'], 'destination' => $data['destination'],
                    'pickup_at' => $pickupAt ?? now(),
                    'journey_type' => $isReturn ? 'return' : 'one_way',
                    // The return is priced at ITS OWN time; until the customer picks it,
                    // the outbound time stands in (the total refreshes when they do).
                    'return_pickup_at' => $returnAt ?? $pickupAt ?? now(),
                    // The return can be from / to a different address (its own page).
                    'return_pickup' => $isReturn ? ($data['return_pickup'] ?? null) : null,
                    'return_destination' => $isReturn ? ($data['return_destination'] ?? null) : null,
                    'meet_greet' => true,
                    'stopovers' => (int) ($data['stops'] ?? 0),
                    'return_stopovers' => ($isReturn && array_key_exists('return_stops', $data) && $data['return_stops'] !== null) ? (int) $data['return_stops'] : null,
                    'ribbons' => (bool) ($data['ribbons'] ?? false),
                    'wheelchair' => (bool) ($data['wheelchair'] ?? false),
                    'vat' => (bool) ($data['vat_invoice'] ?? false),
                    'voucher' => $data['voucher'] ?? null,
                ] + $seats);
                // Far from home at both ends (40+ mi drag): no online price — a quote request.
                $poa = $q['price'] === null || $trip['poa'] || ! empty($q['office_quote']) || ! empty($trip['office_quote']);
                $labels = array_values(array_unique(array_filter([
                    $trip['out']['surcharge']['label'] ?? null,
                    $trip['ret']['surcharge']['label'] ?? null,
                ])));

                return [
                    'id' => $type->id,
                    'price' => $q['price'],
                    'fixed' => $q['fixed'],
                    'poa' => $poa,
                    'formatted' => $poa ? 'On request' : self::money((float) $trip['total']),
                    // The whole trip, to the penny, as store() + the pay link will charge it.
                    'total' => $poa ? null : $trip['total'],
                    'out' => $poa ? null : (float) $trip['out']['subtotal'],
                    'ret' => $poa || ! $trip['ret'] ? null : (float) $trip['ret']['subtotal'],
                    // Journey fare per leg WITHOUT extras (fare + any time surcharge), so the
                    // summary reads fare + fare + extras − discount + VAT = total.
                    'out_fare' => $poa ? null : round((float) $trip['out']['subtotal'] - (float) $trip['out']['extras_total'], 2),
                    'ret_fare' => $poa || ! $trip['ret'] ? null : round((float) $trip['ret']['subtotal'] - (float) $trip['ret']['extras_total'], 2),
                    'extras' => $poa ? null : round((float) $trip['out']['extras_total'] + (float) ($trip['ret']['extras_total'] ?? 0), 2),
                    // Itemised extras summed over both legs (e.g. a child seat on a return
                    // shows £20: £10 each way), for the summary lines.
                    'extras_items' => $poa ? [] : self::mergeExtras($trip['out']['extras'], $trip['ret']['extras'] ?? []),
                    'discount' => $trip['discount'],
                    'voucher_valid' => $trip['voucher_valid'],
                    'vat' => $trip['vat'],
                    // When a festive / night / date surcharge applied, so the widget can note it.
                    'surcharge' => $q['surcharge'] ?? 0,
                    'surcharge_label' => $labels ? implode(' / ', $labels) : null,
                ];
            })->values();

        // Silently log any vehicle showing "On request" for this journey (once per route
        // per 10 minutes, so typing doesn't flood the log).
        // The Rolls-Royce (and any always-on-request class) is ignored: only a normally
        // priced car showing "On request" is a problem worth logging (27 Nov 2026).
        $poa = collect($options)->filter(fn ($o) => ! empty($o['poa']))->pluck('id')->all();
        $poa = \App\Models\VehicleType::whereIn('id', $poa)
            ->whereIn('slug', ['executive', 'estate', 'v-class', 'minibus-8', 'minibus-8-xl'])->pluck('id')->all();
        if ($poa && \Illuminate\Support\Facades\Cache::add('attempt-poa:'.md5(strtolower($data['pickup'].'|'.$data['destination'])), 1, now()->addMinutes(10))) {
            $poaTypes = \App\Models\VehicleType::whereIn('id', $poa)->get(['id', 'name', 'slug']);
            \App\Models\BookingAttempt::record('prices', 'price_on_request', $request, ['details' => [
                'vehicles' => $poaTypes->pluck('name')->all(),
                'journey_type' => $data['journey_type'] ?? null,
            ]]);
            // LIVE alert (directors, 26 Nov 2026): a normally-priced car showing "On request"
            // means a customer is stuck right now. Not for the Rolls-Royce (always on request).
            $standard = $poaTypes->filter(fn ($v) => in_array($v->slug, ['executive', 'estate', 'v-class', 'minibus-8', 'minibus-8-xl'], true));
            if ($standard->isNotEmpty()) {
                try {
                    app(\App\Services\Watchdog\AdminAlerts::class)->notifyDirectors('price_on_request',
                        '⚠ Customer seeing "On request" — '.\Illuminate\Support\Str::limit($data['pickup'], 35).' → '.\Illuminate\Support\Str::limit($data['destination'], 35),
                        'A website customer is being shown "On request" instead of a price for '.$standard->pluck('name')->implode(', ')
                            .' ('.\Illuminate\Support\Str::limit($data['pickup'], 80).' → '.\Illuminate\Support\Str::limit($data['destination'], 80)
                            .($data['pickup_at'] ?? null ? ', '.$data['pickup_at'] : '').'). If they book, their details arrive as a quote request. See Booking log.',
                        'critical');
                } catch (\Throwable) {
                }
            }
        }

        return response()->json(['options' => $options]);
    }

    /**
     * Take a full booking REQUEST from the public widget. It lands in the Command
     * Centre as a PENDING booking for the office to confirm — no payment is taken,
     * nothing is auto-sent to the customer, and the calendar is untouched. The
     * office is notified so they can review and confirm it.
     */
    /**
     * Silent browser log (27 Nov 2026): a red message that stopped a press ('blocked'),
     * or details filled in and the page left without booking ('abandoned'). Recorded in
     * the booking log with what was typed; 'abandoned' alerts the office after 15 minutes
     * if no booking arrives from that customer (cet:abandoned-bookings). Never errors.
     */
    /** A repeat business customer's last VAT details, by COMPANY email only. */
    public function vatDetails(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->query('email')));
        $domain = str_contains($email, '@') ? substr(strrchr($email, '@'), 1) : '';
        if ($domain === '' || in_array($domain, \App\Http\Controllers\Admin\BusinessLeadsController::FREE_MAIL, true)) {
            return response()->json([]);
        }

        return response()->json(\App\Support\LastVatDetails::forEmail($email));
    }

    public function beacon(Request $request): \Illuminate\Http\Response
    {
        try {
            $kind = $request->input('beacon_kind') === 'abandoned' ? 'abandoned' : 'blocked';
            $who = strtolower(trim((string) ($request->input('customer_email') ?: $request->input('customer_phone'))));
            $dedupe = 'beacon:'.$kind.':'.md5($who.'|'.$request->input('beacon_message').'|'.$request->ip());
            if (\Illuminate\Support\Facades\Cache::add($dedupe, 1, now()->addMinutes(30))) {
                \App\Models\BookingAttempt::record('widget', $kind, $request, ['details' => array_filter([
                    'message' => mb_substr((string) $request->input('beacon_message'), 0, 300) ?: null,
                ])]);
            }
        } catch (\Throwable) {
        }

        return response()->noContent();
    }

    public function store(Request $request): \Illuminate\Http\Response
    {
        try {
            $started = now()->subSecond();
            $response = $this->storeBooking($request);
            // Silent log: the booking THIS press made. Every press saves one (27 Nov 2026), so
            // none found here means something went wrong — and the backup below fires.
            $b = Booking::where('source', 'web')->where('created_at', '>=', $started)->where('is_return_leg', false)->latest('id')->first();
            if (\App\Support\UnsavedBookingBackup::isSpam($request)) {
                if (! $b) {
                    \App\Models\BookingAttempt::record('widget', 'spam', $request);

                    return $response;
                }
                // Saved like any booking; just marked so the office can glance at it.
                foreach (array_filter([$b, $b->linked_booking_id ? Booking::find($b->linked_booking_id) : null]) as $leg) {
                    $leg->forceFill(['meta' => array_merge($leg->meta ?? [], ['possible_spam' => true,
                        'passed_through' => array_values(array_merge((array) ($leg->meta['passed_through'] ?? []), ['Hidden anti-spam box was filled: check it is a real customer']))])])->save();
                }
            }
            \App\Models\BookingAttempt::record('widget', $b ? (! empty($b->meta['quote_request']) ? 'quote_request' : 'booked') : 'submitted', $request,
                $b ? ['booking_id' => $b->id, 'reference' => $b->reference, 'details' => ['price' => $b->quoted_price, 'vehicle' => $b->vehicleType?->name]] : []);
            // A press that made NO booking and matched none must never be silent.
            if (! $b) {
                \App\Support\UnsavedBookingBackup::send($request, 'no booking made');
            }

            return $response;
        } catch (\Illuminate\Validation\ValidationException $e) {
            // The customer sees the reason in a red box; the directors get told at once.
            \App\Support\RejectedBookingAlert::send($request, $e, 'website booking widget');
            \App\Models\BookingAttempt::record('widget', 'refused', $request, ['details' => ['errors' => $e->errors()]]);
            throw $e;
        } catch (\Throwable $e) {
            \App\Models\BookingAttempt::record('widget', 'error', $request, ['details' => ['message' => mb_substr($e->getMessage(), 0, 500)]]);
            \App\Support\UnsavedBookingBackup::send($request, 'the booking form hit an error');
            throw $e;
        }
    }

    private function storeBooking(Request $request): \Illuminate\Http\Response
    {
        // Anti-spam trap: NEVER throws a booking away any more (a LOST booking is far worse
        // than a junk one). A filled trap only flags the booking for the office (store()).

        // Minimum notice: no online booking within N hours of now (office-only below that).
        $minLeadHours = (int) config('cet.public_min_lead_hours', 8);
        $minPickup = now()->addHours($minLeadHours);

        // First name + surname boxes -> the single names used everywhere else.
        // A postcode typed twice ("M90 1QXM90 1QX") becomes one postcode, not a refusal.
        foreach (['pickup_postcode', 'destination_postcode'] as $pcField) {
            $raw = strtoupper(preg_replace('/\s+/', '', (string) $request->input($pcField)));
            if (strlen($raw) > 8 && preg_match('/^([A-Z]{1,2}\d[A-Z\d]?\d[A-Z]{2})\1+$/', $raw, $m)) {
                $request->merge([$pcField => substr($m[1], 0, -3).' '.substr($m[1], -3)]);
            }
        }
        \App\Support\FullName::merge($request, 'customer_first_name', 'customer_surname', 'customer_name');
        \App\Support\FullName::merge($request, 'lead_passenger_first_name', 'lead_passenger_surname', 'lead_passenger_name');

        // A PHONE NUMBER NEVER BLOCKS A BOOKING (directors, 27 Nov 2026 — JELD-WEN failed to
        // book twice). A number that looks wrong (e.g. a short or foreign one) is kept and
        // flagged for the office in $passNotes; every other check stays as it was.
        $passNotes = [];
        foreach (['customer_phone' => 'Phone number', 'lead_passenger_phone' => 'Passenger phone'] as $field => $label) {
            if (filled($request->input($field)) && \App\Support\Phone::problem($request->input($field))) {
                $passNotes[] = $label.' looked wrong — check it: '.mb_substr((string) $request->input($field), 0, 32);
            }
        }
        $phoneCheck = fn ($attr, $v, $fail) => null; // format problems are flagged above, never refused

        // A MISSING POSTCODE NEVER BLOCKS A BOOKING (directors, 3 Dec 2026: a Doncaster →
        // Stansted customer gave up at "Please add the pickup postcode"). Look it up from the
        // address; if Google can't find one either, save it and flag it for the office.
        if (blank($request->input('pickup_postcode')) && filled($request->input('pickup_address'))) {
            $found = null;
            try {
                $found = app(\App\Services\GeocodingService::class)->postcode((string) $request->input('pickup_address'));
            } catch (\Throwable) {
            }
            if ($found) {
                $request->merge(['pickup_postcode' => $found]);
            } elseif (! \App\Support\AirportMatcher::isAirport((string) $request->input('pickup_address'))) {
                $passNotes[] = 'Pickup postcode missing — check the address with the customer: '.mb_substr((string) $request->input('pickup_address'), 0, 80);
            }
        }

        $data = $request->validate([
            'customer_first_name' => ['nullable', 'string', 'max:60'],
            'customer_surname' => ['nullable', 'string', 'max:60', 'required_with:customer_first_name'],
            'lead_passenger_first_name' => ['nullable', 'string', 'max:60'],
            'lead_passenger_surname' => ['nullable', 'string', 'max:60', 'required_with:lead_passenger_first_name'],
            'journey_type' => ['nullable', Rule::in(['one_way', 'return', 'hourly'])],
            'pickup_address' => ['required', 'string', 'max:500'],
            'pickup_detail' => ['nullable', 'string', 'max:200'],
            'destination_detail' => ['nullable', 'string', 'max:200'],
            'pickup_postcode' => ['nullable', 'string', 'max:12'],
            'destination_address' => ['required_unless:journey_type,hourly', 'nullable', 'string', 'max:500'],
            'destination_postcode' => ['nullable', 'string', 'max:12'],
            // Short notice is no longer refused (directors, 18 Dec 2026: "take all details, then
            // say we'll contact them"): only a time that's already passed is sent back.
            'pickup_at' => ['required', 'date', 'after:'.now()->format('Y-m-d H:i:s')],
            'return_pickup_at' => ['nullable', 'required_if:journey_type,return', 'date', 'after:pickup_at'],
            'return_pickup_address' => ['nullable', 'string', 'max:500'],
            'return_destination_address' => ['nullable', 'string', 'max:500'],
            'return_flight_number' => ['nullable', 'string', 'max:32'],
            'return_flight_landing_at' => ['nullable', 'date'],
            'return_passengers' => ['nullable', 'integer', 'min:1', 'max:60'],
            'return_suitcases' => ['nullable', 'integer', 'min:0', 'max:30'],
            'return_hand_luggage' => ['nullable', 'integer', 'min:0', 'max:30'],
            'hours' => ['nullable', 'required_if:journey_type,hourly', 'integer', 'min:1', 'max:24'],
            'vehicle_type_id' => ['required', Rule::exists('vehicle_types', 'id')],
            'passengers' => ['required', 'integer', 'min:1', 'max:60'],
            'suitcases' => ['nullable', 'integer', 'min:0', 'max:30'],
            'hand_luggage' => ['nullable', 'integer', 'min:0', 'max:30'],
            'flight_number' => ['nullable', 'string', 'max:32'],
            'other_flight_number' => ['nullable', 'string', 'max:32'],
            'flight_landing_at' => ['nullable', 'date'],
            'customer_name' => ['required', 'string', 'max:120', \App\Support\FullName::rule()],
            'customer_phone' => ['nullable', 'string', 'max:32', $phoneCheck],
            // ALWAYS an email (directors, 2 Dec 2026): it's how confirmations, prices and
            // payment links reach the customer. A phone-only booking (CET-34EEF9) couldn't be sent anything.
            'customer_email' => ['required', 'email', 'max:160'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'submission_token' => ['nullable', 'string', 'max:64'],
            'heard_about' => ['nullable', Rule::in(array_keys(\App\Models\Booking::HEARD_ABOUT))],
            // ETO-style extras (captured for the office; guide price is confirmed).
            'meet_greet' => ['nullable', 'boolean'],
            'child_seats' => ['nullable', 'integer', 'min:0', 'max:2'],
            'booster_seats' => ['nullable', 'integer', 'min:0', 'max:2'],
            'infant_seats' => ['nullable', 'integer', 'min:0', 'max:2'],
            'stopovers' => ['nullable', 'integer', 'min:0', 'max:10'],
            'stops' => ['nullable', 'array', 'max:10'],
            'return_stops' => ['nullable', 'array', 'max:10'],
            'return_stops.*' => ['nullable', 'string', 'max:500'],
            'return_stops_set' => ['nullable', 'boolean'],
            'stops.*' => ['nullable', 'string', 'max:500'],
            'wheelchair' => ['nullable', 'boolean'],
            'ribbons' => ['nullable', 'boolean'],
            'vat_invoice' => ['nullable', 'boolean'],
            // Business details are required when a VAT invoice is wanted (so the
            // invoice can be made out to the business).
            'business_name' => ['nullable', 'required_if:vat_invoice,1', 'string', 'max:160'],
            'business_address' => ['nullable', 'required_if:vat_invoice,1', 'string', 'max:500'],
            // Optional (directors, 9 Dec 2026): it stopped real bookings; the office can add it later.
            'business_vat_number' => ['nullable', 'string', 'max:40'],
            'po_number' => ['nullable', 'string', 'max:60'],
            'payment_method' => ['nullable', Rule::in(['card', 'cash', 'account'])],
            'voucher' => ['nullable', 'string', 'max:40'],
            'accept_terms' => ['nullable', 'boolean'],
            'accept_privacy' => ['nullable', 'boolean'],
            'booking_for_other' => ['nullable', 'boolean'],
            'lead_passenger_name' => ['nullable', 'string', 'max:120', \App\Support\FullName::rule('Please enter the passenger’s first name and surname.')],
            'lead_passenger_phone' => ['nullable', 'string', 'max:32', $phoneCheck],
            // Optional "create an account" at checkout (guests can still book).
            'create_account' => ['nullable', 'boolean'],
            'password' => ['nullable', 'string', 'min:8', 'max:72'],
            // Google Ads / analytics attribution (hidden fields from the landing URL).
            'gclid' => ['nullable', 'string', 'max:300'],
            'gbraid' => ['nullable', 'string', 'max:300'],
            'wbraid' => ['nullable', 'string', 'max:300'],
            'utm_source' => ['nullable', 'string', 'max:300'],
            'utm_medium' => ['nullable', 'string', 'max:300'],
            'utm_campaign' => ['nullable', 'string', 'max:300'],
            'utm_term' => ['nullable', 'string', 'max:300'],
            'utm_content' => ['nullable', 'string', 'max:300'],
            'fbclid' => ['nullable', 'string', 'max:300'],
            'ttclid' => ['nullable', 'string', 'max:300'],
            'msclkid' => ['nullable', 'string', 'max:300'],
            'ref_page' => ['nullable', 'string', 'max:300'],
        ], [
            'pickup_at.after' => 'That pickup time has already passed. Please check the date and the time (hour and minutes) and try again.',
            'return_pickup_at.after' => 'Your return pickup must be after your outbound pickup. Please check the return date and time.',
            'return_pickup_at.required_if' => 'Please choose the date and time for your return journey.',
            'pickup_postcode.max' => 'Please check the pickup postcode — it looks too long.',
            'destination_postcode.max' => 'Please check the drop-off postcode — it looks too long.',
            'customer_email.email' => 'Please check your email address.',
        ], ['customer_phone' => 'phone', 'customer_email' => 'email',
            'pickup_at' => 'pickup date and time', 'return_pickup_at' => 'return date and time',
            'pickup_address' => 'pickup address', 'destination_address' => 'drop-off address',
            'vehicle_type_id' => 'vehicle', 'flight_landing_at' => 'flight landing time',
            'customer_surname.required_with' => 'Please enter your surname.',
            'lead_passenger_surname.required_with' => 'Please enter the passenger’s surname.']);

        // Exact pickup / drop-off point (house name, farm, directions) goes on the FRONT of
        // the address, and follows onto the return leg's matching end (10 Dec 2026).
        foreach (['pickup' => ['pickup_address', 'return_destination_address'], 'destination' => ['destination_address', 'return_pickup_address']] as $end => [$field, $retField]) {
            $detail = trim((string) ($data[$end.'_detail'] ?? ''));
            $addr = trim((string) ($data[$field] ?? ''));
            if ($detail === '' || $addr === '' || stripos($addr, $detail) !== false) {
                continue;
            }
            $full = rtrim($detail, ', ').', '.$addr;
            if (trim((string) ($data[$retField] ?? '')) === $addr) {
                $data[$retField] = $full;
            }
            $data[$field] = $full;
        }

        $journeyType = $data['journey_type'] ?? 'one_way';
        $isHourly = $journeyType === 'hourly';
        $isReturn = $journeyType === 'return';

        // Via stops added on the main page (addresses the driver calls at between
        // pickup and drop-off). The count drives the per-stop surcharge, and the
        // addresses are stored in meta['stops'] where Booking::viaStops() reads them.
        $stops = array_values(array_filter(array_map(
            fn ($s) => trim((string) $s),
            (array) ($data['stops'] ?? []),
        ), fn ($s) => $s !== ''));
        $data['stopovers'] = count($stops);
        // The return's own stops (Return page): what the customer left there, which the
        // form pre-fills with the outbound's stops reversed. An older page that doesn't
        // send them keeps the old rule: the return calls at the same stops, reversed.
        $retStops = ($journeyType === 'return')
            ? (! empty($data['return_stops_set'])
                ? array_values(array_filter(array_map(fn ($s) => trim((string) $s), (array) ($data['return_stops'] ?? [])), fn ($s) => $s !== ''))
                : array_values(array_reverse($stops)))
            : [];

        // Flight number AND landing time MUST be provided for airport journeys
        // (arrivals we track): a one-way pickup FROM an airport, or a return touching
        // an airport. On a return these can never be missed.
        // The return can start somewhere else (its own page, 27 Nov 2026): the return
        // collection point is the return pickup if given, else the outbound drop-off.
        $returnFrom = trim((string) ($data['return_pickup_address'] ?? '')) ?: ($data['destination_address'] ?? null);
        $isAirportArrival = $this->isAirportArrival($journeyType, $data['pickup_address'], $returnFrom);
        // THE FLIGHT BELONGS TO THE LEG THAT COLLECTS AT THE AIRPORT (directors, 27 Nov
        // 2026): the outbound's flight is asked on the journey page when the pickup is an
        // airport; the return's flight on the Return page when the return pickup is one.
        $outAir = \App\Support\AirportMatcher::isAirport($data['pickup_address'] ?? null);
        $retAir = $isReturn && \App\Support\AirportMatcher::isAirport($returnFrom);
        // A page opened before this change sent the return's flight as flight_number.
        if ($retAir && ! $outAir && blank($data['return_flight_number'] ?? null) && filled($data['flight_number'] ?? null)) {
            $data['return_flight_number'] = $data['flight_number'];
            $data['return_flight_landing_at'] = $data['flight_landing_at'] ?? null;
            $data['flight_number'] = null;
            $data['flight_landing_at'] = null;
        }
        // On an airport pickup the date box IS the landing time (one box on the form).
        if ($outAir && blank($data['flight_landing_at'] ?? null) && filled($data['pickup_at'] ?? null)) {
            $data['flight_landing_at'] = $data['pickup_at'];
        }
        if ($retAir && blank($data['return_flight_landing_at'] ?? null) && filled($data['return_pickup_at'] ?? null)) {
            $data['return_flight_landing_at'] = $data['return_pickup_at'];
        }
        $flightErrors = [];
        if ($outAir) {
            if (blank($data['flight_number'] ?? null)) {
                $flightErrors['flight_number'] = 'Please provide the flight number for your airport pickup.';
            }
            if (blank($data['flight_landing_at'] ?? null)) {
                $flightErrors['flight_landing_at'] = 'Please provide your flight’s landing time for your airport pickup.';
            }
        }
        if ($retAir) {
            if (blank($data['return_flight_number'] ?? null)) {
                $flightErrors['return_flight_number'] = 'Please provide the flight number for your return airport pickup.';
            }
            if (blank($data['return_flight_landing_at'] ?? null)) {
                $flightErrors['return_flight_landing_at'] = 'Please provide the landing time of your return flight.';
            }
        }
        if ($flightErrors) {
            throw \Illuminate\Validation\ValidationException::withMessages($flightErrors);
        }

        // Any airport ARRIVAL (a one-way airport pickup, or any return touching an
        // airport) ALWAYS gets meet & greet — the driver waits in arrivals with a name
        // board. It's mandatory and baked into the price, never a removable option, so
        // force it on here regardless of what the form submitted. It belongs ONLY to
        // the leg that collects from the airport: on a return that's the inbound when
        // the outbound is a drop-off; on a one-way drop-off TO the airport it never
        // applies, even if the box was ticked. Each leg collected at an airport carries
        // it (airport → airport return: both legs) — the same rule as the admin strip.
        $mgOutbound = $isAirportArrival && \App\Support\AirportMatcher::isAirport($data['pickup_address']);
        $mgReturn = $isReturn && \App\Support\AirportMatcher::isAirport($returnFrom);
        $data['meet_greet'] = $mgOutbound || $mgReturn;

        // No cash bookings on a return journey — the customer pays by card (or on
        // account when signed in). A cash choice on a return is rejected.
        if ($isReturn && ($data['payment_method'] ?? null) === 'cash') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'payment_method' => 'Return journeys can’t be booked as cash — please pay by card.',
            ]);
        }

        // Addresses always carry their postcode (accurate zone pricing + the driver).
        $pickupFull = $this->withPostcode($data['pickup_address'], $data['pickup_postcode'] ?? null);
        $destination = $isHourly
            ? 'As directed (hourly hire)'
            : $this->withPostcode($data['destination_address'], $data['destination_postcode'] ?? null);
        // Return leg addresses: what the customer set on the Return page, else the
        // outbound reversed.
        $retPickup = $isReturn ? (trim((string) ($data['return_pickup_address'] ?? '')) ?: $destination) : null;
        $retDest = $isReturn ? (trim((string) ($data['return_destination_address'] ?? '')) ?: $pickupFull) : null;

        // We can only carry two child/booster/infant seats in total (backstop; the
        // form already caps it). Trim child → booster → infant if it's ever exceeded.
        $seatCap = 2;
        foreach (['child_seats', 'booster_seats', 'infant_seats'] as $seatField) {
            $used = (int) ($data['child_seats'] ?? 0) + (int) ($data['booster_seats'] ?? 0) + (int) ($data['infant_seats'] ?? 0);
            if ($used > $seatCap) {
                $data[$seatField] = max(0, (int) ($data[$seatField] ?? 0) - ($used - $seatCap));
            }
        }

        $vehicleType = VehicleType::findOrFail($data['vehicle_type_id']);
        // A big party or lots of luggage on a standard Minibus is bumped up to
        // the Minibus XL automatically — the customer only ever picks "Minibus".
        $vehicleType = $this->autoUpgradeMinibus(
            $vehicleType,
            (int) $data['passengers'],
            (int) ($data['suitcases'] ?? 0) + (int) ($data['hand_luggage'] ?? 0),
        );
        $pickupAt = Carbon::createFromFormat('Y-m-d\TH:i', $data['pickup_at'], config('app.timezone'))
            ?: Carbon::parse($data['pickup_at']);
        // Inside the online notice window: saved as a REQUEST the office confirms by phone.
        // No card payment now (we may not have a driver); an urgent alert goes to the office.
        $shortNotice = $pickupAt->lt($minPickup);
        // Collecting FROM the airport: the pickup time IS the flight's landing time
        // (UK-local, never converted). The flight is tracked, so the driver adjusts
        // to delays; the customer never has to guess a separate pickup time.
        // Same on the outbound of a RETURN that starts at the airport (24 Nov 2026), as long
        // as it stays before the return pickup; the form keeps the two boxes in step.
        if (filled($data['flight_landing_at'] ?? null)
            && \App\Support\AirportMatcher::isAirport($data['pickup_address'] ?? null)) {
            $landing = Carbon::createFromFormat('Y-m-d\TH:i', $data['flight_landing_at'], config('app.timezone'))
                ?: Carbon::parse($data['flight_landing_at'], config('app.timezone'));
            $returnLimit = $isReturn && filled($data['return_pickup_at'] ?? null)
                ? (Carbon::createFromFormat('Y-m-d\TH:i', $data['return_pickup_at'], config('app.timezone')) ?: null)
                : null;
            if (! $returnLimit || $landing->lt($returnLimit)) {
                $pickupAt = $landing;
            }
        }

        // A guide price from the existing engine, stored for the office. Hourly
        // hire has no fixed route — the office confirms the price.
        $quote = $isHourly
            ? ['price' => null, 'basis' => 'Hourly hire — office to confirm', 'fixed' => false]
            : $this->quotes->quote($pickupFull, $destination, $vehicleType, $pickupAt);

        $returnAt = $isReturn
            ? (Carbon::createFromFormat('Y-m-d\TH:i', $data['return_pickup_at'], config('app.timezone'))
                ?: Carbon::parse($data['return_pickup_at']))
            : null;
        // Return that collects at the airport (home → airport, then airport → home): the
        // return pickup IS the landing time of the flight we meet (kept after the outbound).
        if ($returnAt && $retAir && filled($data['return_flight_landing_at'] ?? null)) {
            $landing = Carbon::createFromFormat('Y-m-d\TH:i', $data['return_flight_landing_at'], config('app.timezone'))
                ?: Carbon::parse($data['return_flight_landing_at'], config('app.timezone'));
            if ($landing->gt($pickupAt)) {
                $returnAt = $landing;
            }
        }

        // THE price: the same TripPricer the price cards use (and the same per-leg
        // engine as the admin form) — each leg on its own route, own drag and own
        // pickup time; extras on each leg; meet & greet on an airport-collection leg;
        // voucher off the whole trip; VAT per leg as the pay link charges it.
        $trip = $isHourly ? null : app(\App\Services\Pricing\TripPricer::class)->price($vehicleType, [
            'pickup' => $pickupFull, 'destination' => $destination, 'pickup_at' => $pickupAt,
            'journey_type' => $journeyType, 'return_pickup_at' => $returnAt,
            'return_pickup' => $retPickup, 'return_destination' => $retDest,
            'return_stopovers' => $isReturn ? count($retStops) : null,
            'meet_greet' => true,
            'child_seats' => (int) ($data['child_seats'] ?? 0),
            'booster_seats' => (int) ($data['booster_seats'] ?? 0),
            'infant_seats' => (int) ($data['infant_seats'] ?? 0),
            'stopovers' => (int) $data['stopovers'],
            'ribbons' => (bool) ($data['ribbons'] ?? false),
            'wheelchair' => (bool) ($data['wheelchair'] ?? false),
            'voucher' => $data['voucher'] ?? null,
        ]);

        // The driver needs the postcode. Google's autocomplete text usually leaves it
        // off ("19 High View, Sheffield, UK") and the browser's look-up can lose the
        // race to Submit, so fill any missing one here. Priced first (above) so the
        // customer pays exactly what they were shown; airports don't need one.
        $pickupFull = $this->ensurePostcode($pickupFull);
        if (! $isHourly) {
            $destination = $this->ensurePostcode($destination);
        }
        if ($isReturn) {
            $retPickup = $this->ensurePostcode((string) $retPickup);
            $retDest = $this->ensurePostcode((string) $retDest);
        }

        // "On request" vehicle (Rolls Royce / any POA class): no online price and
        // no payment method — it's a REQUEST A QUOTE. We take the full details and
        // the office emails a price back. Hourly hire is office-confirmed, not a
        // quote request in this sense (it has a payment choice).
        // Far from home at BOTH ends (drag of 40+ mi): take the details, no payment — the
        // office prices it and emails the customer (directors, 20 Nov 2026).
        $officeQuote = ! $isHourly && (! empty($quote['office_quote']) || ! empty($trip['office_quote']));
        $isQuoteRequest = ! $isHourly && ($quote['price'] === null || $trip['poa'] || $officeQuote);
        // The automatic figure stays as the office's guide, never as the customer's price.
        $officeGuide = $officeQuote ? ($trip['total'] ?? null) : null;
        if ($officeQuote) {
            $trip['poa'] = true;
        }

        // A logged-in customer (verified in this browser session) is the booker —
        // this is what makes "book on account" possible: only a signed-in company
        // account can bill on account. Guests fall back to find-or-create.
        $sessionCustomer = ($sid = $request->session()->get(CustomerAccountController::SESSION_KEY))
            ? Customer::find($sid) : null;
        // A merged record hands over to the live one (and the session follows).
        if ($sessionCustomer && ($sessionCustomer = $sessionCustomer->canonical())->id !== (int) $sid) {
            $request->session()->put(CustomerAccountController::SESSION_KEY, $sessionCustomer->id);
        }
        $customer = $sessionCustomer ?: $this->resolveCustomer($data);
        $typedContact = $customer->typedPhoneIfDifferent($data['customer_phone'] ?? null);

        // "Create an account" at checkout — set a login password and sign them in,
        // so next time is faster (and a company contact can book on account).
        // SECURITY (24 Nov 2026): only ever for a customer record created by THIS booking.
        // Registering with someone else's phone/email used to set a password on THEIR
        // account and sign the stranger in as them. An existing customer uses "Forgot
        // password" on My account instead (that proves they own the email).
        if (! empty($data['create_account']) && filled($data['password'] ?? null) && Customer::passwordLoginAvailable()
            && ! $sessionCustomer && $customer->wasRecentlyCreated) {
            $customer->setLoginPassword($data['password']);
            $request->session()->put(CustomerAccountController::SESSION_KEY, $customer->id);
        }

        // "Booking for someone else" — the booker is the account/contact; the named
        // passenger becomes the LEAD passenger (shown on the job, greeted, etc.).
        $leadName = null;
        $passengerLine = null;
        // The booker is the person who TYPED the form, not the name on the matched
        // record: a PA's email can sit on her boss's customer record (Abi Atkin booking
        // on TJ Curran's LB Foster record, 7 Dec 2026), and the job must say Abi booked it.
        $bookerName = trim((string) ($data['customer_name'] ?? '')) ?: $customer->name;
        if (! empty($data['booking_for_other']) && filled($data['lead_passenger_name'] ?? null)) {
            $leadName = trim($data['lead_passenger_name']);
            $passengerLine = 'Passenger: '.$leadName
                .(filled($data['lead_passenger_phone'] ?? null) ? ' ('.trim($data['lead_passenger_phone']).')' : '')
                .' · Booked by '.$bookerName;
        }

        // ETO-style extras — captured for the office and folded into the notes the
        // office/driver see. The guide price is confirmed by the office, so nothing
        // is auto-charged; the seat counts also drive the calendar's child-seat mark.
        $extra = $this->extrasFrom($data);
        // The "Extras: Meet & greet" note only on the leg that has it.
        $labelsNoMg = array_values(array_filter($extra['labels'], fn ($l) => $l !== 'Meet & greet'));
        $composedNotes = $this->composedNotes($data['notes'] ?? null, $mgOutbound ? $extra['labels'] : $labelsNoMg);
        $returnNotes = $this->composedNotes($data['notes'] ?? null, $mgReturn ? $extra['labels'] : $labelsNoMg);
        if ($passengerLine) {
            $composedNotes = trim($passengerLine.($composedNotes ? "\n".$composedNotes : ''));
            $returnNotes = trim($passengerLine.($returnNotes ? "\n".$returnNotes : ''));
        }
        // Each leg's own flight: the one we meet when that leg collects at an airport,
        // else (optional) the departure flight on the leg that drops at one.
        $flight = strtoupper(trim((string) ($data['flight_number'] ?? ''))) ?: null;
        $retFlight = strtoupper(trim((string) ($data['return_flight_number'] ?? ''))) ?: null;
        $otherFlight = $isReturn ? (strtoupper(trim((string) ($data['other_flight_number'] ?? ''))) ?: null) : null;
        $outLegFlight = $flight ?: (\App\Support\AirportMatcher::isAirport($destination) ? $otherFlight : null);
        $retLegFlight = $retFlight ?: ($isReturn && \App\Support\AirportMatcher::isAirport((string) $retDest) ? $otherFlight : null);
        // Customer-entered landing times (UK-local, never converted — timezone rule).
        $toLocal = fn ($v) => filled($v) ? (Carbon::createFromFormat('Y-m-d\TH:i', $v, config('app.timezone')) ?: Carbon::parse($v))->format('Y-m-d H:i') : null;
        $flightLandingAt = $outAir ? $toLocal($data['flight_landing_at'] ?? null) : null;
        $retFlightLandingAt = $retAir ? $toLocal($data['return_flight_landing_at'] ?? null) : null;

        // Business/VAT invoice → billed by Central Executive Transfers (20% on top,
        // proper VAT invoice); no invoice → the sister company Central Executive
        // Chauffeurs takes it (its Square account). Stored so billing routes right.
        $needsInvoice = (bool) ($data['vat_invoice'] ?? false);

        // Per-leg NET fares (after any voucher, which comes off the whole trip). Null
        // for hourly / on-request. VAT is never stored — amountPayable() adds it.
        $priced = $trip !== null && ! $trip['poa'];
        $afterDiscount = $priced ? $trip['legs_net'][0] : null;      // outbound leg, net
        $returnNet = ($priced && $isReturn) ? $trip['legs_net'][1] : null;
        $outExtras = $priced ? (float) $trip['out']['extras_total'] : 0.0;
        $retExtras = ($priced && $trip['ret']) ? (float) $trip['ret']['extras_total'] : 0.0;
        $vatService = app(\App\Services\Payments\VatService::class);

        // Account (monthly invoice): ONLY for a signed-in customer whose account is
        // an active business account. No payment is taken; the fare is billed on the
        // account (stored NET — VAT added on the invoice). Never trust the client's
        // "account" choice — it requires a real, logged-in company account here.
        $account = (($data['payment_method'] ?? null) === 'account' && $sessionCustomer)
            ? $this->resolveAccountFor($sessionCustomer)
            : null;
        $isAccount = $account !== null;
        if ($isAccount) {
            $needsInvoice = true; // account fares are invoiced with VAT
        }

        // What this leg charges — exactly Booking::amountPayable() (net + VAT per leg).
        $charge = $afterDiscount === null ? null : ($needsInvoice ? $vatService->fromNet($afterDiscount)['gross'] : $afterDiscount);
        // Prices are STORED EX-VAT everywhere (Booking::fareVatBreakdown): a VAT-invoice
        // booking (incl. account jobs) stores the NET fare and amountPayable() adds the
        // 20% on top. Storing the VAT-inclusive $charge here made the pay link add VAT a
        // SECOND time (£126 shown → £151.20 charged). Non-VAT jobs store the all-in charge.
        $quotedPrice = $needsInvoice ? $afterDiscount : $charge;

        // VAT-invoice bookings and returns are ALWAYS card (the driver never collects
        // cash on them). A plain one-way defaults to cash-collect UNLESS the customer
        // explicitly chose to pay by card — then it's a CARD job (awaiting payment), so
        // the office sees "Incomplete booking (awaiting payment)", the driver collects
        // nothing, and markFarePaid() settles it when they pay. Account is invoiced monthly.
        $chosenCard = ! $isAccount && (($data['payment_method'] ?? 'cash') === 'card');
        $effectiveMethod = $isAccount ? 'account' : (($isReturn || $needsInvoice || $chosenCard) ? 'card' : 'cash');
        $wantsCard = $effectiveMethod === 'card' && ! $shortNotice;
        // A discount code is recorded for the office even when we can't validate it
        // (they apply it on confirm); a valid one is already reflected in $charge.
        if (filled($data['voucher'] ?? null)) {
            $composedNotes = trim(($composedNotes ? $composedNotes."\n" : '').'Discount code: '.strtoupper(trim($data['voucher'])));
            $returnNotes = trim(($returnNotes ? $returnNotes."\n" : '').'Discount code: '.strtoupper(trim($data['voucher'])));
        }

        // Link the customer to the account so future bookings are recognised at once.
        if ($isAccount && (int) $customer->corporate_account_id !== (int) $account->id) {
            $customer->forceFill(['corporate_account_id' => $account->id])->save();
        }

        // A LOST BOOKING IS FAR WORSE THAN A DUPLICATE (directors, 27 Nov 2026). Every press
        // saves a booking — nothing is ever blocked as a "repeat". If it looks like a double
        // click (same page code or same form, same journey and time, within 30 minutes) it
        // is saved anyway and marked "possible duplicate of …" for the office to tidy up.
        // (Replaces the 13 Nov one-booking-per-submission block, which twice swallowed a
        // JELD-WEN booking and showed the customer "request received" for nothing.)
        $possibleDupe = $this->possibleDuplicate($request);

        // A return trip gets a PAIRED reference — outbound …A, return …B, same base —
        // so the two legs are obviously one trip. A one-way gets a normal reference.
        [$outboundRef, $returnRef] = $isReturn ? Booking::generateReferencePair() : [Booking::generateReference(), null];

        $booking = Booking::create([
            'reference' => $outboundRef,
            'customer_id' => $customer->id,
            'corporate_account_id' => $account?->id,
            // PO number / cost code (business bookings) — printed on the invoice.
            'cost_code' => trim((string) ($data['po_number'] ?? '')) ?: null,
            'vehicle_type_id' => $vehicleType->id,
            'journey_type' => $journeyType,
            'pickup_at' => $pickupAt,
            'pickup_address' => $pickupFull,
            'destination_address' => $destination,
            'passengers' => $data['passengers'],
            'flight_number' => $outLegFlight,
            'special_requests' => $composedNotes,
            'status' => BookingStatus::Pending->value,
            // Account jobs are billed monthly (driver collects nothing). Otherwise no
            // card is taken at booking time — the customer pays on the day, so the
            // DRIVER collects the fare in cash. If they later pay online via Square,
            // markFarePaid() records it and the driver-collect logic then shows
            // "collect nothing". The office can switch card/cash/account on confirm.
            // Returns and VAT-invoice bookings are never cash — they're card jobs so
            // the driver never collects cash on them; a plain one-way keeps cash-collect.
            'payment_method' => $effectiveMethod,
            'payment_status' => 'pending',
            'source' => 'web',
            'quoted_price' => $quotedPrice,
            'meta' => array_filter([
                'web_booking' => true,
                'contact_override' => $typedContact,
                'lead_name' => $leadName,
                'lead_phone' => ($leadName && filled($data['lead_passenger_phone'] ?? null)) ? \App\Support\Phone::normalise($data['lead_passenger_phone']) : null,
                'booked_by' => $leadName ? $bookerName : null,
                'suitcases' => (int) ($data['suitcases'] ?? 0),
                'hand_luggage' => (int) ($data['hand_luggage'] ?? 0),
                'driver_notes' => $composedNotes,
                'web_quote_basis' => $quote['basis'],
                'flight_landing_at' => $flightLandingAt,
                'hourly_hours' => $isHourly ? (int) $data['hours'] : null,
                'meet_greet' => $mgOutbound ?: null,
                'child_seats' => $extra['child_seats'] ?: null,
                'booster_seats' => $extra['booster_seats'] ?: null,
                'infant_seats' => $extra['infant_seats'] ?: null,
                'extra_stops' => $extra['stopovers'] ?: null,
                'stops' => $stops ?: null,
                'fare_extras_total' => $outExtras ?: null,
                'vat_invoice_requested' => $needsInvoice,
                // quoted_price is stored EX-VAT (post double-VAT fix) — cet:web-vat-audit skips these.
                'price_ex_vat' => $needsInvoice ?: null,
                'billing_entity' => $needsInvoice ? 'transfers' : 'chauffeurs',
                // Business details for the VAT invoice (name / address / VAT number).
                'vat_details' => $needsInvoice ? array_filter([
                    'name' => trim((string) ($data['business_name'] ?? '')),
                    'address' => trim((string) ($data['business_address'] ?? '')),
                    'vat_number' => strtoupper(trim((string) ($data['business_vat_number'] ?? ''))),
                ], fn ($v) => $v !== '') : null,
                'payment_preference' => $isAccount ? 'account' : ($wantsCard ? 'card' : 'cash'),
                'account_booking' => $isAccount ?: null,
                'account_code' => $account?->account_code,
                'account_name' => $account?->name,
                'accepted_terms' => (bool) ($data['accept_terms'] ?? false) ?: null,
                'accepted_privacy' => (bool) ($data['accept_privacy'] ?? false) ?: null,
                'voucher_code' => filled($data['voucher'] ?? null) ? strtoupper(trim($data['voucher'])) : null,
                // Flag an on-request (Rolls Royce / POA) enquiry so the office knows
                // to email a price rather than treat it as a priced booking.
                'quote_request' => $isQuoteRequest ?: null,
                'short_notice' => $shortNotice ?: null,
                'possible_duplicate_of' => $possibleDupe?->reference,
                'passed_through' => $passNotes ?: null,
                'office_quote_guide' => $officeGuide,
                // Google Ads attribution (gclid/utm) — traces the booking back to the
                // ad that won it; kept for reporting and offline conversion import.
                'marketing' => $this->marketingParams($request) ?: null,
                // "How did you hear about us?" — the sources report.
                'heard_about' => $data['heard_about'] ?? null,
            ], fn ($v) => $v !== null && $v !== '' && $v !== false),
        ]);

        // Return trip: create the linked inbound leg (office confirms; no rotation
        // or calendar until then). The return is its OWN priced transfer — a round
        // trip is two journeys, so the customer is charged for both legs, not one.
        if ($isReturn) {
            // The return is priced on ITS OWN route (destination → pickup), its own drag
            // (base → the return pickup) and its own pickup time — TripPricer above, the
            // same engine as the admin form. Stored net like the outbound (amountPayable()
            // adds VAT on an invoiced booking); null for on-request (POA).
            $returnQuoted = $returnNet;

            $return = Booking::create([
                'reference' => $returnRef,
                'customer_id' => $customer->id,
                // An account trip bills BOTH legs to the account (the monthly invoice
                // picks legs up by corporate_account_id) — never a card job.
                'corporate_account_id' => $account?->id,
                'cost_code' => trim((string) ($data['po_number'] ?? '')) ?: null,
                'vehicle_type_id' => $vehicleType->id,
                'journey_type' => 'return',
                'is_return_leg' => true,
                'linked_booking_id' => $booking->id,
                'pickup_at' => $returnAt,
                'pickup_address' => $retPickup,
                'destination_address' => $retDest,
                // The return's own passengers/luggage (Return page), else the outbound's.
                'passengers' => $data['return_passengers'] ?? $data['passengers'],
                'flight_number' => $retLegFlight, // the flight the driver meets (or flies out on)
                'special_requests' => $returnNotes,
                'status' => BookingStatus::Pending->value,
                // A return leg never collects cash on the day (returns are card-only),
                // so it's a card job — but it carries its OWN fare so the round trip
                // is charged in full and the invoice shows the return priced. On an
                // account trip it's billed on the account like the outbound.
                'payment_method' => $isAccount ? 'account' : 'card',
                'payment_status' => 'pending',
                'source' => 'web',
                'quoted_price' => $returnQuoted,
                'meta' => array_filter([
                    'web_booking' => true,
                    'contact_override' => $typedContact,
                    'flight_landing_at' => $retFlightLandingAt,
                    'lead_name' => $leadName,
                    'lead_phone' => ($leadName && filled($data['lead_passenger_phone'] ?? null)) ? \App\Support\Phone::normalise($data['lead_passenger_phone']) : null,
                    'booked_by' => $leadName ? $bookerName : null,
                    'suitcases' => (int) ($data['return_suitcases'] ?? $data['suitcases'] ?? 0),
                    'hand_luggage' => (int) ($data['return_hand_luggage'] ?? $data['hand_luggage'] ?? 0),
                    'driver_notes' => $returnNotes,
                    'meet_greet' => $mgReturn ?: null,
                    'fare_extras_total' => $retExtras ?: null,
                    'child_seats' => $extra['child_seats'] ?: null,
                    'booster_seats' => $extra['booster_seats'] ?: null,
                    'infant_seats' => $extra['infant_seats'] ?: null,
                    // The return's own stops (each leg pays for its own; default = the
                    // outbound's stops reversed, as it drives the route back).
                    'extra_stops' => count($retStops) ?: null,
                    'stops' => $retStops ?: null,
                    'vat_invoice_requested' => $needsInvoice,
                    'price_ex_vat' => $needsInvoice ?: null,
                    'billing_entity' => $needsInvoice ? 'transfers' : 'chauffeurs',
                    'payment_preference' => $isAccount ? 'account' : null,
                    'account_booking' => $isAccount ?: null,
                    'account_code' => $account?->account_code,
                    'account_name' => $account?->name,
                ], fn ($v) => $v !== null && $v !== '' && $v !== false),
            ]);
            $booking->forceFill(['linked_booking_id' => $return->id])->save();
        }

        // Credit on their account (e.g. a cancelled trip kept as credit) comes off this
        // booking automatically, so they only pay or are billed what's left (2 Dec 2026).
        // A likely double click is skipped (the office can apply it by hand).
        $creditUsed = ($isQuoteRequest || $possibleDupe) ? 0.0 : app(\App\Services\Accounts\CustomerAccount::class)
            ->autoUseOnWebBooking(array_filter([$booking, ($isReturn && isset($return)) ? $return : null]));

        // Confirmation email to the customer who just used our widget — strictly
        // web-only and off by default (see CustomerBookingMailer). Never reaches
        // ETO/existing customers. On a return we confirm BOTH legs, so the customer
        // gets a confirmation + tap-to-pay link for the outbound AND the return.
        // Sent AFTER the customer's page loads (13 Nov 2026 Microsoft outage): the customer
        // always reaches the payment page, whatever the mail server is doing. A failed send
        // is raised on the office alerts feed (MailFailure) so the office can WhatsApp it.
        $confirmIds = array_values(array_filter([$booking->id, ($isReturn && isset($return)) ? $return->id : null]));
        \App\Support\AfterResponse::run(function () use ($confirmIds) {
            $mailer = app(\App\Services\Messaging\CustomerBookingMailer::class);
            foreach ($confirmIds as $id) {
                try {
                    if ($leg = Booking::find($id)) {
                        $mailer->confirmIfWebBooking($leg);
                    }
                } catch (\Throwable $e) {
                    \App\Support\MailFailure::report('customer booking confirmation', $e, Booking::find($id));
                }
            }
        });

        // Tell the office at once — a web request needs a human to confirm. Never allowed
        // to stop the customer reaching the payment page if an alert channel is down.
        try {
            $name = $customer->name;
            $when = $pickupAt->format('D d M, H:i');
            // A quote request needs a PRICE from us: it stays on the dashboard as a sticky
            // warning until someone acknowledges it (26 Nov 2026: a JELD-WEN request was missed).
            // CRITICAL (directors, 27 Nov 2026: "I didn't get notified"): a new website booking
            // must never be muted by the "critical only" switch, and stays sticky until Done.
            \App\Models\WatchdogEvent::log('web_booking', ($shortNotice ? '⏱ SHORT NOTICE — call them now: ' : '').($isQuoteRequest ? '💬 Quote request — price needed — ' : '🔔 New web booking — ').$name, 'critical', $booking);
            $typeLabel = $isQuoteRequest ? ' ('.$vehicleType->name.' — quote request)'
                : ($isHourly ? ' (hourly hire)' : ($isReturn ? ' (return)' : ''));
            $action = $isQuoteRequest
                ? ($officeQuote && $officeGuide ? 'Far from home at both ends: guide £'.number_format((float) $officeGuide, 2).'. Email them a price.' : 'Email them a price.')
                : 'Confirm it.';
            $this->adminAlerts->notify('web_booking',
                ($shortNotice ? '⏱ SHORT NOTICE — call them now: ' : '').($isQuoteRequest ? '💬 New quote request — '
                    : ($booking->payment_method === 'cash' ? '✅ New CASH booking — '
                    : ($booking->payment_method === 'account' ? '✅ New ACCOUNT booking — ' : '🕓 New booking, awaiting payment — '))).$name.$typeLabel
                    .($possibleDupe ? ' ⚠ possible duplicate of '.$possibleDupe->reference : ''),
                $name.' requested '.$when.$typeLabel.': '.\Illuminate\Support\Str::limit($pickupFull, 30)
                    .' → '.\Illuminate\Support\Str::limit($destination, 30).'. '.$action
                    .($passNotes ? ' ⚠ CHECK: '.implode('; ', $passNotes).'.' : ''),
                'critical', $booking);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[widget] office alert failed: '.$e->getMessage());
        }

        // Email the office too (mirrors ETO's "New booking" notification), so the
        // office is aware of every web request — paid or not — and can chase up an
        // unpaid one. The customer receipt is separate (sent on payment).
        // Sent AFTER the customer's page has loaded, so a slow or down mail server never
        // keeps them waiting (and tempted to click again).
        if ($token = (string) $request->input('submission_token', '')) {
            \Illuminate\Support\Facades\Cache::put('widget-sub:'.$token, $booking->id, now()->addHours(6));
        }
        \Illuminate\Support\Facades\Cache::put($this->submissionFingerprint($request), $booking->id, now()->addMinutes(20));
        // admin@ = VAT bookings, the PVT inbox = everyone else (directors, 26 Nov 2026).
        if ($ops = $booking->officeInbox()) {
            $bookingId = $booking->id;
            \App\Support\AfterResponse::run(function () use ($ops, $bookingId) {
                try {
                    \Illuminate\Support\Facades\Mail::to($ops)->send(new \App\Mail\OfficeBookingMail(Booking::findOrFail($bookingId)));
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('[widget] office booking email failed: '.$e->getMessage());
                }
            });
        }

        // Offer online card payment only when Square is live AND we have a firm
        // price to charge (a fixed-matrix fare). "Price on request" stays office-
        // confirmed first — never charge a guess. The booking stays 'cash' until
        // payment actually succeeds, so nothing is lost if the customer doesn't pay.
        // Offer immediate online payment whenever the customer has a REAL price to
        // pay (any shown fare, fixed-matrix or distance-based — not a POA/quote, which
        // has a null charge) and this booking's card provider is live. This mirrors
        // the confirmation email's rule exactly, so "Book & pay" always lands on the
        // payment page and the screen never says "office will confirm" while the email
        // says "pay now". The office still confirms before anyone is charged a GUESS:
        // a price-on-request vehicle has $charge === null and is excluded here.
        $payUrl = null;
        if (! $isAccount && ! $shortNotice && ($charge ?? 0) > 0 && $this->payments->enabledForBooking($booking)) {
            $payUrl = URL::temporarySignedRoute('widget.pay', now()->addHours(6), ['booking' => $booking->id]);
        }

        // Google Ads / GA4 conversion value = the WHOLE job's value, not just the
        // amount payable now. For a return it's both legs combined (the £220 trip,
        // not the £115 outbound). A quote request has no price yet, so it reports as
        // its own event at £0 — the office can count it as a softer (secondary) goal,
        // and it never inflates the real "booking" conversion that bidding learns from.
        $conversionValue = $isQuoteRequest ? 0.0 : round((float) ($booking->quoted_price ?? $charge ?? 0)
            + ($isReturn && isset($return) ? (float) ($return->quoted_price ?? 0) : 0.0), 2);
        $conversionEvent = $isQuoteRequest ? 'quote_request' : 'booking_request';

        // "Pay now · £X" must be what the link will actually charge: the WHOLE trip on a
        // return (widget.pay charges every unpaid leg), VAT-inclusive when invoiced —
        // Booking::amountPayable() per leg, the very figure pay() sums.
        // After any account credit: what's actually left to pay (what widget.pay charges).
        $due = fn (Booking $b) => (float) ($b->transactionsAmountDue() ?? $b->amountPayable() ?? 0);
        $payAmount = $charge === null ? null : round(
            $due($booking->fresh())
            + ($isReturn && isset($return) ? $due($return->fresh()) : 0.0), 2);
        if ($creditUsed > 0 && $payAmount !== null && $payAmount <= 0.009) {
            $payUrl = null; // fully covered by credit: nothing to pay
        }

        return response()
            ->view('widget.book', [
                'vehicleTypes' => collect(),
                'done' => true,
                'ref' => $booking->reference,
                'payUrl' => $payUrl,
                'payWanted' => $wantsCard,
                'payAmount' => $payAmount,
                'quoteRequest' => $isQuoteRequest,
                'shortNotice' => $shortNotice,
                'conversionValue' => $conversionValue,
                'conversionEvent' => $conversionEvent,
                'creditUsed' => $creditUsed,
            ])
            ->header('Content-Security-Policy', $this->frameAncestors());
    }

    /**
     * An earlier booking this press looks like a repeat of (same page code or exactly the
     * same form, same journey and pickup time, made in the last 30 minutes) — only ever
     * used to LABEL the new booking. Never stops it being saved.
     */
    private function possibleDuplicate(Request $request): ?Booking
    {
        try {
            $ids = array_filter([
                ($t = (string) $request->input('submission_token', '')) !== '' ? \Illuminate\Support\Facades\Cache::get('widget-sub:'.$t) : null,
                \Illuminate\Support\Facades\Cache::get($this->submissionFingerprint($request)),
            ], fn ($id) => is_int($id) || ctype_digit((string) $id));
            foreach ($ids as $id) {
                $prior = Booking::find((int) $id);
                if ($prior && $this->sameJourney($prior, $request)) {
                    return $prior;
                }
            }
        } catch (\Throwable) {
        }

        return null;
    }

    /** Is this submission the same trip as an earlier booking made in the last 30 minutes? */
    private function sameJourney(Booking $prior, Request $request): bool
    {
        if (! $prior->created_at || $prior->created_at->lt(now()->subMinutes(30))) {
            return false;
        }
        $norm = fn ($v) => preg_replace('/[^a-z0-9]/', '', strtolower((string) $v));
        if ($norm($prior->pickup_address) !== $norm($request->input('pickup_address'))
            && ! str_starts_with($norm($prior->pickup_address), $norm($request->input('pickup_address')))) {
            return false;
        }
        try {
            $at = Carbon::parse((string) $request->input('pickup_at'), config('app.timezone'));
        } catch (\Throwable) {
            return false;
        }

        return $prior->pickup_at && $prior->pickup_at->format('Y-m-d H:i') === $at->format('Y-m-d H:i');
    }

    /** A cache key for everything the customer submitted (ignoring the one-off tokens). */
    private function submissionFingerprint(Request $request): string
    {
        $input = $request->except(['_token', 'submission_token']);
        ksort($input);

        return 'widget-fp:'.sha1((string) json_encode($input));
    }

    /** Send the customer to Square to pay their fare (signed link from the thanks page). */
    public function pay(Request $request, Booking $booking): \Illuminate\Http\RedirectResponse
    {
        abort_unless($request->hasValidSignature(), 403);

        // A return trip is one payment for the WHOLE journey: either leg's link
        // charges the full outstanding across both legs (e.g. £220), and paying once
        // settles both. So work out the amount, and which leg to charge, across the
        // whole invoice group — not just the leg whose link was clicked.
        // Live legs only — a cancelled return is never charged.
        $legs = $booking->tripBookings();
        $legs = $legs->isNotEmpty() ? $legs : collect([$booking]);
        // A leg still owes when its balance is above zero — not just when it isn't
        // flagged paid: a paid leg re-priced up owes the difference.
        $unpaid = $legs->filter(fn (Booking $b) => $b->payment_status !== 'refunded'
            && (! $b->fareIsPaid() || ($b->transactionsAmountDue() ?? 0) > 0.009))->values();

        // Nothing left to pay → a friendly "already paid" page, never a second charge.
        if ($unpaid->isEmpty()) {
            return redirect()->route('widget.paid', ['already' => 1]);
        }

        // Charge the TOTAL outstanding across the trip. Built fresh at click time, so
        // a corrected price or a deposit already taken is always reflected — the
        // customer pays the right balance, never a stale figure.
        $amount = round($unpaid->sum(fn (Booking $b) => (float) ($b->transactionsAmountDue() ?? $b->amountPayable() ?? 0)), 2);
        // Charge it on an UNPAID leg (the clicked one if it's unpaid, else the first),
        // so the provider reference points at a leg that still owes.
        $target = $unpaid->first(fn (Booking $b) => $b->is($booking)) ?? $unpaid->first();

        // Reuse the checkout made on an earlier click for the SAME amount and
        // company (within a day) instead of minting a new one each time — two open
        // links for one fare is how a customer ends up paying twice.
        $prior = $target->meta['pay_link'] ?? null;
        if ($amount > 0 && is_array($prior) && filled($prior['url'] ?? null)
            && abs((float) ($prior['amount'] ?? 0) - $amount) < 0.005
            && ($prior['entity'] ?? null) === $target->billingEntity()
            && isset($prior['at']) && \Illuminate\Support\Carbon::parse($prior['at'])->gt(now()->subHours(23))) {
            return redirect()->away($prior['url']);
        }

        $url = $amount > 0
            ? $this->payments->createCheckoutUrl($target, $amount, route('widget.paid'))
            : null;
        if ($url) {
            $target->forceFill(['meta' => array_merge($target->meta ?? [], [
                'pay_link' => ['url' => $url, 'amount' => $amount, 'entity' => $target->billingEntity(), 'at' => now()->toIso8601String()],
            ])])->save();
        }

        if (! $url) {
            return redirect()->route('widget.paid', ['unavailable' => 1]);
        }

        return redirect()->away($url);
    }

    /** Post-payment landing (Square redirects here). Status confirmed by webhook. */
    public function paid(Request $request): \Illuminate\Http\Response
    {
        return response()
            ->view('widget.paid', [
                'unavailable' => $request->boolean('unavailable'),
                'already' => $request->boolean('already'),
            ])
            ->header('Content-Security-Policy', $this->frameAncestors());
    }

    /**
     * The extras the customer chose, as seat counts + a meet & greet flag, plus a
     * human-readable label list for the notes the office/driver see.
     *
     * @return array{meet_greet: bool, child_seats: int, booster_seats: int, infant_seats: int, stopovers: int, labels: array<int, string>}
     */
    private function extrasFrom(array $data): array
    {
        $meetGreet = (bool) ($data['meet_greet'] ?? false);
        $child = (int) ($data['child_seats'] ?? 0);
        $booster = (int) ($data['booster_seats'] ?? 0);
        $infant = (int) ($data['infant_seats'] ?? 0);
        $stops = (int) ($data['stopovers'] ?? 0);
        $wheelchair = (bool) ($data['wheelchair'] ?? false);
        $ribbons = (bool) ($data['ribbons'] ?? false);

        $labels = [];
        if ($meetGreet) {
            $labels[] = 'Meet & greet';
        }
        foreach ([[$child, 'child seat'], [$booster, 'booster seat'], [$infant, 'infant seat'], [$stops, 'extra stop']] as [$n, $word]) {
            if ($n > 0) {
                $labels[] = $n.'× '.$word.($n > 1 ? 's' : '');
            }
        }
        if ($wheelchair) {
            $labels[] = 'Wheelchair accessible';
        }
        if ($ribbons) {
            $labels[] = 'Wedding ribbons';
        }

        return [
            'meet_greet' => $meetGreet,
            'child_seats' => $child,
            'booster_seats' => $booster,
            'infant_seats' => $infant,
            'stopovers' => $stops,
            'wheelchair' => $wheelchair,
            'ribbons' => $ribbons,
            'labels' => $labels,
        ];
    }

    /** Does this journey arrive from an airport (so a flight number is required)? */
    private function isAirportArrival(string $journeyType, string $pickup, ?string $destination): bool
    {
        // The shared matcher — the old local regex matched bare "luton", "terminal",
        // "gatwick"/"heathrow" (so a Luton home, "Terminal House" or "Gatwick Road"
        // pickup was forced into meet & greet and a mandatory flight number).
        // One-way: only an arrival when the PICKUP is the airport (a departure to the
        // airport needs no flight). Return: either end may be the airport arrival.
        return \App\Support\AirportMatcher::isAirport($pickup)
            || ($journeyType === 'return' && \App\Support\AirportMatcher::isAirport($destination));
    }

    /** The customer's free-text notes with the chosen extras appended, or null. */
    private function composedNotes(?string $notes, array $extraLabels): ?string
    {
        $parts = [];
        if (filled($notes)) {
            $parts[] = trim($notes);
        }
        if ($extraLabels) {
            $parts[] = 'Extras: '.implode(', ', $extraLabels);
        }

        return $parts ? implode("\n", $parts) : null;
    }

    /** Append the address's UK postcode (from Google) when it has none. Never for airports. */
    private function ensurePostcode(string $address): string
    {
        if ($address === '' || \App\Services\GeocodingService::postcodeIn($address)
            || \App\Support\AirportMatcher::isAirport($address)) {
            return $address;
        }
        $pc = app(\App\Services\GeocodingService::class)->postcode($address);

        return $pc ? $this->withPostcode($address, $pc) : $address;
    }

    /**
     * Combine an address with its postcode for pricing and the driver, without
     * doubling up if the address already contains that postcode.
     */
    private function withPostcode(?string $address, ?string $postcode): string
    {
        $address = trim((string) $address);
        $postcode = strtoupper(trim((string) $postcode));
        if ($postcode === '' || stripos($address, $postcode) !== false) {
            return $address;
        }

        return $address === '' ? $postcode : $address.', '.$postcode;
    }

    /**
     * Seat counts with the same 2-seat cap store() applies (child → booster → infant
     * trimmed first), so the price shown never includes a seat that won't be charged.
     *
     * @return array{child_seats: int, booster_seats: int, infant_seats: int}
     */
    private function cappedSeats(array $data): array
    {
        $seats = [
            'child_seats' => (int) ($data['child_seats'] ?? 0),
            'booster_seats' => (int) ($data['booster_seats'] ?? 0),
            'infant_seats' => (int) ($data['infant_seats'] ?? 0),
        ];
        foreach (array_keys($seats) as $k) {
            $over = array_sum($seats) - 2;
            if ($over > 0) {
                $seats[$k] = max(0, $seats[$k] - $over);
            }
        }

        return $seats;
    }

    /**
     * FareCalculator extra lines from both legs, summed per label.
     *
     * @return list<array{label: string, amount: float, legs: int}>
     */
    private static function mergeExtras(array $out, array $ret): array
    {
        $items = [];
        foreach ([$out, $ret] as $leg) {
            foreach ($leg as $line) {
                $label = $line['qty'] > 1 ? $line['qty'].' × '.$line['label'] : $line['label'];
                $items[$label] ??= ['label' => $label, 'amount' => 0.0, 'legs' => 0];
                $items[$label]['amount'] = round($items[$label]['amount'] + (float) $line['amount'], 2);
                $items[$label]['legs']++;
            }
        }

        return array_values($items);
    }

    /** "£330" for whole pounds, "£157.50" otherwise — never rounded away from the charge. */
    public static function money(float $amount): string
    {
        return '£'.number_format($amount, abs($amount - round($amount)) < 0.005 ? 0 : 2);
    }

    /** Parse the widget's datetime-local pickup string to a UK-local Carbon, or null. */
    private function parsePickupAt(?string $value): ?Carbon
    {
        if (blank($value)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d\TH:i', $value, config('app.timezone'))
                ?: Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Match a customer by phone (then email), else create one. */
    private function resolveCustomer(array $data): Customer
    {
        return Customer::matchForWebBooking($data['customer_name'], $data['customer_phone'] ?? null, $data['customer_email'] ?? null);
    }

    /**
     * Customers only ever see (and pick) the standard "Minibus 8 Seater". When
     * the party or the luggage is too big for it, silently upgrade the booking to
     * the Minibus XL so the right vehicle is allocated — otherwise it stays a
     * standard Minibus. No effect on any other vehicle class.
     */
    private function autoUpgradeMinibus(VehicleType $type, int $passengers, int $luggage): VehicleType
    {
        if ($type->slug !== 'minibus-8') {
            return $type;
        }
        if ($passengers <= $type->passenger_capacity && $luggage <= $type->luggage_capacity) {
            return $type;
        }

        return VehicleType::where('slug', 'minibus-8-xl')->where('is_active', true)->first() ?? $type;
    }
}
