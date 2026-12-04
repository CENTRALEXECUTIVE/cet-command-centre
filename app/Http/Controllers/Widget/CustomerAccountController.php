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
            ? Booking::where('customer_id', $customer->id)->with(['vehicleType', 'driver'])->orderByDesc('pickup_at')->get()
            : collect();

        return response()
            ->view('widget.account', [
                'verified' => (bool) $customer,
                'customer' => $customer,
                'bookings' => $bookings,
                'passwordLogin' => Customer::passwordLoginAvailable(),
                'hasPassword' => (bool) $customer?->hasPassword(),
            ])
            ->header('Content-Security-Policy', $this->frameAncestors());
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
        $when = $booking->pickup_at?->format('D d M, H:i');
        $body = $name.' requested a '.$what.' on '.$booking->reference.' ('.$when.')'
            .(filled($data['message'] ?? null) ? ': '.$data['message'] : '').'. Handle it in the app.';

        \App\Models\WatchdogEvent::log('web_booking', 'Customer '.$what.' request — '.$booking->reference, 'warning', $booking);
        $this->adminAlerts->notify('web_booking', '✏️ Customer '.$what.' request — '.$name, $body, 'warning', $booking);

        // Time-sensitive — email the office too, not just push, so a cancel/change
        // is never missed. Best-effort; a mail failure must not block the request.
        if ($ops = config('cet.ops_email')) {
            try {
                \Illuminate\Support\Facades\Mail::to($ops)->send(
                    new \App\Mail\CustomerRequestMail($booking, $data['type'], $data['message'] ?? null)
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[CustomerRequest] office email failed: '.$e->getMessage());
            }
        }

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

        // Record it on the booking so the office sees it on the booking page too.
        $booking->forceFill(['meta' => array_merge($booking->meta ?? [], [
            'customer_requests' => array_merge($booking->meta['customer_requests'] ?? [], [[
                'type' => $data['type'],
                'message' => $data['message'] ?? null,
                'at' => now()->toIso8601String(),
            ]]),
        ])])->save();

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
