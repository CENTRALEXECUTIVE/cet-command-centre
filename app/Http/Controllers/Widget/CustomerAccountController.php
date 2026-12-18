<?php

namespace App\Http\Controllers\Widget;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Customer;
use App\Services\Watchdog\AdminAlerts;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Public, embeddable CUSTOMER ACCOUNT widget (mirrors ETO's customer account):
 * a customer looks up and manages their own bookings. To stay secure without a
 * whole new login system, they verify by proving they hold a booking — their
 * reference PLUS the phone or email on it. Once verified their customer id is
 * held in the session and every booking on that record is shown.
 *
 * Managing a booking (cancel / change) NEVER auto-acts and never messages the
 * customer — it raises a request that notifies the office to handle, keeping the
 * "nothing auto-sends / calendar untouched" rules intact.
 */
class CustomerAccountController extends Controller
{
    /** Shared session flag: the id of the customer verified for this browser session. */
    public const SESSION_KEY = 'widget_customer_id';

    public function __construct(private readonly AdminAlerts $adminAlerts) {}

    public static function frameAncestorsPolicy(): string
    {
        return "frame-ancestors 'self' https://centralexecutivetransfers.co.uk "
            .'https://*.centralexecutivetransfers.co.uk http://localhost:* http://127.0.0.1:*';
    }

    private function frameAncestors(): string
    {
        return self::frameAncestorsPolicy();
    }

    /**
     * The signed-in customer, following a merge to the live record (4 Dec 2026: Claire
     * was signed in on a retired record, so My Account showed none of her bookings).
     */
    private function signedIn(Request $request): ?Customer
    {
        $id = $request->session()->get(self::SESSION_KEY);
        $c = $id ? Customer::find($id)?->canonical() : null;
        if ($c && $c->id !== (int) $id) {
            $request->session()->put(self::SESSION_KEY, $c->id);
        }

        return $c;
    }

    /** The account page: a lookup form, or the customer's bookings once verified. */
    public function show(Request $request): \Illuminate\Http\Response
    {
        $customer = $this->signedIn($request);
        $bookings = $customer
            ? Booking::where('customer_id', $customer->id)->with(['vehicleType', 'driver', 'payments'])->orderByDesc('pickup_at')->get()
            : collect();

        return response()
            ->view('widget.account', [
                'verified' => (bool) $customer,
                'customer' => $customer,
                'bookings' => $bookings,
                'passwordLogin' => Customer::passwordLoginAvailable(),
                'hasPassword' => (bool) $customer?->hasPassword(),
                'bizAccount' => $biz = $this->businessAccountFor($customer),
                'invoices' => $biz ? $biz->invoices()->whereIn('status', ['issued', 'overdue', 'paid'])->orderByDesc('issued_at')->limit(24)->get() : collect(),
                'owed' => $biz ? (float) $biz->invoices()->outstanding()->sum('total') : 0.0,
            ])
            ->header('Content-Security-Policy', $this->frameAncestors());
    }

    /** The active business account this signed-in customer books for (linked, or a booker by email). */
    private function businessAccountFor(?Customer $customer): ?\App\Models\CorporateAccount
    {
        if (! $customer) {
            return null;
        }
        $acc = $customer->corporate_account_id ? \App\Models\CorporateAccount::find($customer->corporate_account_id) : null;
        if (! $acc && filled($customer->email)) {
            $acc = \App\Models\CorporateContact::whereRaw('LOWER(email) = ?', [strtolower(trim($customer->email))])->first()?->corporateAccount;
        }

        return $acc && $acc->is_active ? $acc : null;
    }

    /** Download one of the account's invoices (only the signed-in booker's own account). */
    public function invoicePdf(Request $request, \App\Models\Invoice $invoice, \App\Services\Payments\InvoicePdf $pdf): \Illuminate\Http\Response
    {
        $acc = $this->businessAccountFor($this->signedIn($request));
        abort_unless($acc && $invoice->corporate_account_id === $acc->id && $invoice->status !== 'void', 404);

        return response($pdf->render($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename=Invoice-'.$invoice->invoice_number.'.pdf',
        ]);
    }

    /** Verify ownership: a booking reference + the phone/email held on it. */
    public function verify(Request $request): \Illuminate\Http\RedirectResponse
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:32'],
            'contact' => ['required', 'string', 'max:160'],
        ]);

        $ref = trim($data['reference']);
        $booking = Booking::where('reference', $ref)->orWhere('external_reference', $ref)->first();

        if (! $booking || ! $this->contactMatches($booking, $data['contact'])) {
            return back()->with('account_error', 'We couldn’t match that reference and contact. Please check and try again.');
        }

        $request->session()->put(self::SESSION_KEY, $booking->customer_id);

        return redirect()->route('widget.account');
    }

    /** Sign in with an email + password (customers who've set one). */
    public function login(Request $request): \Illuminate\Http\RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:160'],
            'password' => ['required', 'string'],
        ]);

        $email = Str::lower(trim($data['email']));
        $customer = Customer::whereRaw('LOWER(email) = ?', [$email])->first();

        // Generic error either way — never reveal whether an email is registered.
        if (! $customer || ! $customer->checkPassword($data['password'])) {
            return back()->with('account_error', 'That email and password didn’t match. Please try again.')
                ->withInput(['login_email' => $data['email']]);
        }

        $request->session()->put(self::SESSION_KEY, $customer->id);

        return redirect()->route('widget.account');
    }

    /** A verified customer sets or changes their login password for next time. */
    public function setPassword(Request $request): \Illuminate\Http\RedirectResponse
    {
        abort_unless(Customer::passwordLoginAvailable(), 404);

        $customer = $this->signedIn($request);
        abort_if(! $customer, 403);

        $data = $request->validate([
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ]);

        $customer->setLoginPassword($data['password']);

        return back()->with('account_status', filled($customer->email)
            ? 'Password saved — next time just sign in with '.$customer->email.'.'
            : 'Password saved.');
    }

    /**
     * The customer's booking, reopened for editing (directors, 4 Dec 2026: "reopen the
     * booking form so they can make the changes, and add a note"). A return opens the
     * whole trip. Saving NEVER changes the booking: it goes to the office to apply.
     *
     * @return array{0: Booking, 1: ?Booking}
     */
    private function editableTrip(Request $request, Booking $booking): array
    {
        $customerId = $this->signedIn($request)?->id;
        abort_if(! $customerId || $booking->customer_id !== (int) $customerId, 403);
        if ($booking->is_return_leg && $booking->linked_booking_id && ($out = Booking::find($booking->linked_booking_id))) {
            abort_if($out->customer_id !== (int) $customerId, 403);
            $booking = $out;
        }
        abort_if($booking->status->isTerminal() || ($booking->pickup_at && $booking->pickup_at->isPast()), 404);
        $ret = Booking::where('linked_booking_id', $booking->id)->where('is_return_leg', true)->first();

        return [$booking, $ret];
    }

    /** Current values per leg, in the office form's field names. */
    private function legValues(Booking $b, string $prefix = ''): array
    {
        return [
            $prefix.'pickup_at' => $b->pickup_at?->copy()->timezone(config('app.timezone'))->format('Y-m-d\TH:i'),
            $prefix.'pickup_address' => (string) $b->pickup_address,
            $prefix.'destination_address' => (string) $b->destination_address,
            $prefix.'via_stops' => $b->viaStops(),
            $prefix.'passengers' => (int) ($b->passengerCount() ?? $b->passengers),
            $prefix.'suitcases' => $b->displaySuitcases(),
            $prefix.'hand_luggage' => $b->displayHandLuggage(),
            $prefix.'flight_number' => (string) $b->flight_number,
        ];
    }

    public function editBooking(Request $request, Booking $booking): \Illuminate\Http\Response
    {
        [$out, $ret] = $this->editableTrip($request, $booking);

        return response()->view('widget.account-edit', [
            'booking' => $out,
            'ret' => $ret,
            'values' => $this->legValues($out) + ($ret ? $this->legValues($ret, 'return_') : []) + ['vehicle_type_id' => $out->vehicle_type_id],
            'vehicles' => \App\Models\VehicleType::where('is_active', true)->orderBy('sort_order')->get(['id', 'name']),
            'pending' => app(\App\Services\CustomerRequests::class)->proposal($out),
        ])->header('Content-Security-Policy', $this->frameAncestors());
    }

    public function saveBookingEdit(Request $request, Booking $booking): \Illuminate\Http\RedirectResponse
    {
        [$out, $ret] = $this->editableTrip($request, $booking);
        $leg = fn (string $p, bool $required) => [
            $p.'pickup_at' => [$required ? 'required' : 'nullable', 'date', 'after:now'],
            $p.'pickup_address' => [$required ? 'required' : 'nullable', 'string', 'max:500'],
            $p.'destination_address' => ['nullable', 'string', 'max:500'],
            $p.'via_stops' => ['nullable', 'array', 'max:10'],
            $p.'via_stops.*' => ['nullable', 'string', 'max:500'],
            $p.'passengers' => ['nullable', 'integer', 'min:1', 'max:60'],
            $p.'suitcases' => ['nullable', 'integer', 'min:0', 'max:30'],
            $p.'hand_luggage' => ['nullable', 'integer', 'min:0', 'max:30'],
            $p.'flight_number' => ['nullable', 'string', 'max:32'],
        ];
        $data = $request->validate($leg('', true) + ($ret ? $leg('return_', true) : []) + [
            'vehicle_type_id' => ['required', \Illuminate\Validation\Rule::exists('vehicle_types', 'id')],
            'note' => ['nullable', 'string', 'max:1000'],
        ], ['pickup_at.after' => 'The pickup time must be in the future.', 'return_pickup_at.after' => 'The return time must be in the future.']);

        $tz = config('app.timezone');
        $now = $this->legValues($out) + ($ret ? $this->legValues($ret, 'return_') : []) + ['vehicle_type_id' => $out->vehicle_type_id];
        $labels = ['pickup_at' => 'Pickup date & time', 'pickup_address' => 'Pickup', 'destination_address' => 'Drop-off',
            'via_stops' => 'Stops', 'passengers' => 'Passengers', 'suitcases' => 'Suitcases', 'hand_luggage' => 'Cabin bags',
            'flight_number' => 'Flight'];
        $show = function (string $key, $v) use ($tz) {
            if (is_array($v)) {
                return $v ? implode(' | ', $v) : 'none';
            }
            if (str_ends_with($key, 'pickup_at') && $v) {
                return \Illuminate\Support\Carbon::parse($v, $tz)->format('D j M Y H:i');
            }

            return ($v === null || $v === '') ? 'none' : (string) $v;
        };

        $values = [];
        $diff = [];
        foreach ($now as $key => $old) {
            $new = $data[$key] ?? ($key === 'via_stops' || $key === 'return_via_stops' ? [] : null);
            if (is_array($old)) {
                $new = array_values(array_filter(array_map(fn ($x) => trim((string) $x), (array) $new), fn ($x) => $x !== ''));
            } elseif (str_ends_with($key, 'pickup_at')) {
                $new = $new ? \Illuminate\Support\Carbon::parse($new, $tz)->format('Y-m-d\TH:i') : $old;
            } elseif (in_array(preg_replace('/^return_/', '', $key), ['passengers', 'suitcases', 'hand_luggage'], true)) {
                $new = $new === null || $new === '' ? $old : (int) $new;
            } else {
                $new = trim((string) $new);
                if ($new === '' && in_array(preg_replace('/^return_/', '', $key), ['pickup_address'], true)) {
                    $new = $old;
                }
            }
            if ($key === 'vehicle_type_id') {
                if ((int) $new !== (int) $old) {
                    $values['vehicle_type_id'] = (int) $new;
                    $values['return_vehicle_type_id'] = '';
                    $names = \App\Models\VehicleType::whereIn('id', [(int) $old, (int) $new])->pluck('name', 'id');
                    $diff[] = ['label' => 'Vehicle', 'from' => (string) ($names[(int) $old] ?? '?'), 'to' => (string) ($names[(int) $new] ?? '?')];
                }

                continue;
            }
            if ($new == $old && (! is_array($new) || $new === $old)) {
                continue;
            }
            $values[$key] = $new;
            // A new address: its postcode comes from the new address (or is cleared so it's re-checked).
            if (preg_match('/^(return_)?(pickup|destination)_address$/', $key, $m)) {
                preg_match('/\b([A-Z]{1,2}\d[A-Z\d]?\s*\d[A-Z]{2})\b/i', (string) $new, $pc);
                $values[($m[1] ?? '').$m[2].'_postcode'] = isset($pc[1]) ? strtoupper($pc[1]) : '';
            }
            $base = preg_replace('/^return_/', '', $key);
            $diff[] = ['label' => (str_starts_with($key, 'return_') ? 'Return: ' : ($ret ? 'Outbound: ' : '')).$labels[$base],
                'from' => $show($key, $old), 'to' => $show($key, $new)];
        }

        $note = trim((string) ($data['note'] ?? ''));
        if (! $diff && $note === '') {
            return back()->withInput()->with('account_error', 'Nothing was changed. Change a detail or add a note for the office.');
        }

        // A price estimate for the changed trip (the office confirms the final price).
        $estimate = null;
        $was = null;
        try {
            $m = $out->meta ?? [];
            $priceOf = function (array $v, int $typeId) use ($ret, $tz, $m) {
                $trip = app(\App\Services\Pricing\TripPricer::class)->price(\App\Models\VehicleType::findOrFail($typeId), [
                    'pickup' => $v['pickup_address'], 'destination' => $v['destination_address'] ?: $v['pickup_address'],
                    'pickup_at' => \Illuminate\Support\Carbon::parse($v['pickup_at'], $tz),
                    'journey_type' => $ret ? 'return' : 'one_way',
                    'return_pickup_at' => $ret ? \Illuminate\Support\Carbon::parse($v['return_pickup_at'], $tz) : null,
                    'return_pickup' => $ret ? $v['return_pickup_address'] : null,
                    'return_destination' => $ret ? $v['return_destination_address'] : null,
                    'stopovers' => count($v['via_stops']),
                    'return_stopovers' => $ret ? count($v['return_via_stops']) : null,
                    'meet_greet' => ! empty($m['meet_greet']),
                    'child_seats' => (int) ($m['child_seats'] ?? 0), 'booster_seats' => (int) ($m['booster_seats'] ?? 0),
                    'infant_seats' => (int) ($m['infant_seats'] ?? 0),
                    'vat' => false,
                ]);

                return empty($trip['poa']) && isset($trip['total'])
                    ? ['total' => (float) $trip['total'], 'out' => (float) ($trip['out']['subtotal'] ?? 0), 'ret' => (float) ($trip['ret']['subtotal'] ?? 0)]
                    : null;
            };
            // The price they have now (the office's own figure) + only what the change adds.
            $was = round((float) $out->fareAmount() + (float) ($ret?->fareAmount() ?? 0), 2) ?: null;
            $before = $priceOf($now, (int) $out->vehicle_type_id);
            $after = $priceOf(array_merge($now, $values), (int) ($values['vehicle_type_id'] ?? $out->vehicle_type_id));
            if ($was !== null && $before !== null && $after !== null) {
                $estimate = round(max(0, $was + ($after['total'] - $before['total'])), 2);
                // Per leg, so "Review & apply" adds the difference to the right leg's price.
                $values['_delta_out'] = round($after['out'] - $before['out'], 2);
                $values['_delta_ret'] = round($after['ret'] - $before['ret'], 2);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::info('[CustomerEdit] estimate failed: '.$e->getMessage());
        }

        app(\App\Services\CustomerRequests::class)->proposeEdit($out, $values, $diff, $note, $estimate, $was);

        if ($email = $out->customer?->email) {
            try {
                $lines = array_map(fn ($d) => $d['label'].': '.$d['to'], $diff);
                if ($note !== '') {
                    $lines[] = 'Your note: '.$note;
                }
                $lines[] = 'Our office will check the changes and confirm. Until then your booking stays as it was.';
                \Illuminate\Support\Facades\Mail::to($email)->send(new \App\Mail\CustomerNoticeMail(
                    'We’ve received your changes', 'Changes received',
                    'Thanks — we’ve received the changes to booking '.($out->external_reference ?: $out->reference).'.', $lines));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[CustomerEdit] ack failed: '.$e->getMessage());
            }
        }

        return redirect()->route('widget.account')->with('account_status',
            'Thanks — your changes have been sent to the office. Your booking stays as it was until we confirm.');
    }

    /** Raise a change/cancellation REQUEST on the customer's booking (office acts). */
    public function requestChange(Request $request, Booking $booking): \Illuminate\Http\RedirectResponse
    {
        $customerId = $this->signedIn($request)?->id;
        abort_if(! $customerId || $booking->customer_id !== (int) $customerId, 403);

        $data = $request->validate([
            'type' => ['required', 'in:cancel,change'],
            'message' => ['nullable', 'string', 'max:1000'],
        ]);

        $name = $booking->customer?->name ?? 'A customer';
        $what = $data['type'] === 'cancel' ? 'cancellation' : 'change';
        $when = $booking->pickup_at?->copy()->timezone(config('app.timezone'))->format('D d M, H:i');

        // Never missed (directors, 4 Dec 2026): critical push to every admin, repeated
        // until handled, office email, red banner on the booking.
        app(\App\Services\CustomerRequests::class)->record($booking, $data['type'], $data['message'] ?? null, 'account');

        // Acknowledge to the customer so they know it reached us.
        if ($email = $booking->customer?->email) {
            try {
                \Illuminate\Support\Facades\Mail::to($email)->send(new \App\Mail\CustomerNoticeMail(
                    'We’ve received your '.$what.' request',
                    'Request received',
                    'Thanks '.$name.' — we’ve received your '.$what.' request for booking '.$booking->reference.' ('.$when.').',
                    ['Our office will be in touch to confirm. Nothing on your booking has changed yet.']
                ));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[CustomerRequest] customer ack failed: '.$e->getMessage());
            }
        }

        return back()->with('account_status', 'Thanks — we’ve sent your '.$what.' request to the office. We’ll be in touch to confirm.');
    }

    public function logout(Request $request): \Illuminate\Http\RedirectResponse
    {
        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('widget.account');
    }

    /** Does the given phone/email match the contact held on this booking? */
    private function contactMatches(Booking $booking, string $contact): bool
    {
        $contact = strtolower(trim($contact));

        // Email match (booking's customer email).
        $email = strtolower((string) ($booking->customer?->email ?? ''));
        if ($email !== '' && $email === $contact) {
            return true;
        }

        // Phone match — compare on digits only, so formatting/+44/0 differences
        // don't matter.
        $digits = fn (string $s) => preg_replace('/\D+/', '', $s);
        $given = ltrim($digits($contact), '0');
        $onFile = ltrim($digits((string) ($booking->customerContactNumber() ?? '')), '0');
        // Normalise a leading 44 so 07… and +447… line up.
        $norm = fn (string $d) => Str::start(preg_replace('/^44/', '', $d), '');

        return $given !== '' && $norm($given) === $norm($onFile);
    }
}
