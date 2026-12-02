<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBookingRequest;
use App\Models\Booking;
use App\Models\BookingAttempt;
use App\Models\Customer;
use App\Models\Setting;
use App\Models\User;
use App\Services\Accounts\CustomerAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Claude working WITH the office (directors, 2 Dec 2026: "get access so you can check
 * with me and even book when I say"). Same bearer key as the Claude reports.
 *
 * READ: booking log, customers (bookings + credit), bookings by day or search.
 * WRITE (only when a super admin has switched on "Claude can make bookings"): create a
 * booking exactly as the office's New booking form does, and use account credit.
 * Writes never email, text or WhatsApp a customer; every write alerts the directors.
 */
class ClaudeOfficeController extends Controller
{
    public const CAN_BOOK = 'claude_can_book';

    public const BOOK_AS = 'claude_book_as_user_id';

    private function guard(Request $request): void
    {
        abort_unless(ClaudeReportController::tokenMatches($request->bearerToken()), 404);
    }

    private function writer(Request $request): User
    {
        $this->guard($request);
        $user = Setting::get(self::CAN_BOOK) ? User::find((int) Setting::get(self::BOOK_AS)) : null;
        abort_unless($user && $user->isAdmin(), 403, 'Claude booking is switched off (Settings → Claude access).');

        return $user;
    }

    private function tz(): string
    {
        return config('app.timezone', 'Europe/London');
    }

    private function row(Booking $b): array
    {
        $b->loadMissing('customer', 'vehicleType', 'driver', 'payments');

        return [
            'ref' => $b->external_reference ?: $b->reference,
            'pickup_at' => $b->pickup_at?->copy()->timezone($this->tz())->format('D j M Y H:i'),
            'status' => $b->status?->value ?? $b->status,
            'customer' => $b->customer?->name,
            'passenger' => $b->displayName(),
            'from' => $b->pickup_address,
            'to' => $b->destination_address,
            'vehicle' => $b->vehicleType?->name,
            'driver' => $b->driver?->name,
            'price' => $b->amountPayable(),
            'payment' => ['method' => $b->payment_method?->value ?? $b->payment_method, 'status' => $b->payment_status,
                'due' => $b->transactionsAmountDue(), 'credit_used' => CustomerAccount::creditOn($b)],
            'is_return_leg' => (bool) $b->is_return_leg,
            'source' => $b->source,
            'url' => route('bookings.show', $b),
        ];
    }

    /** GET /reports/claude/booking-log?limit=30&q= — website attempts, newest first. */
    public function bookingLog(Request $request): JsonResponse
    {
        $this->guard($request);
        $q = trim((string) $request->query('q', ''));
        $rows = BookingAttempt::query()
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('customer_name', 'like', "%{$q}%")
                ->orWhere('contact', 'like', "%{$q}%")->orWhere('pickup', 'like', "%{$q}%")->orWhere('destination', 'like', "%{$q}%")))
            ->latest('id')->limit(min(100, max(1, (int) $request->query('limit', 30))))->get();

        return response()->json($rows->map(fn (BookingAttempt $a) => [
            'id' => $a->id,
            'at' => $a->created_at?->timezone($this->tz())->format('D j M H:i'),
            'form' => $a->form, 'outcome' => $a->outcome,
            'customer' => $a->customer_name, 'contact' => $a->contact,
            'from' => $a->pickup, 'to' => $a->destination, 'pickup_at' => $a->pickup_at,
            'booking' => $a->reference,
            'error' => $a->details['error'] ?? $a->details['message'] ?? null,
            'details' => $a->details,
        ])->values(), 200, ['Cache-Control' => 'no-store']);
    }

    /** GET /reports/claude/customers?q= — matching customers, credit, recent + upcoming bookings. */
    public function customers(Request $request): JsonResponse
    {
        $this->guard($request);
        $q = trim((string) $request->query('q', ''));
        abort_if(mb_strlen($q) < 3, 422, 'q needs at least 3 characters');

        $digits = preg_replace('/\D/', '', $q);
        $found = Customer::where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%")
            ->when(strlen($digits) >= 6, fn ($x) => $x->orWhere('phone', 'like', '%'.substr($digits, -9).'%')))
            ->orderByDesc('id')->limit(10)->get();

        return response()->json($found->map(fn (Customer $c) => [
            'id' => $c->id, 'name' => $c->name, 'email' => $c->email, 'phone' => $c->phone,
            'account_balance' => $c->accountBalance(),
            'balance_history' => $c->balanceEntries()->latest('id')->limit(10)->get(['amount', 'reason', 'created_at'])
                ->map(fn ($e) => ['amount' => (float) $e->amount, 'reason' => $e->reason, 'at' => $e->created_at?->timezone($this->tz())->format('j M H:i')]),
            'bookings' => Booking::where('customer_id', $c->id)->where('pickup_at', '>=', now()->subDays(30))
                ->orderBy('pickup_at')->limit(20)->get()->map(fn ($b) => $this->row($b))->values(),
        ])->values(), 200, ['Cache-Control' => 'no-store']);
    }

    /** GET /reports/claude/bookings?date=2026-12-08 or ?q=name/ref — up to 50. */
    public function bookings(Request $request): JsonResponse
    {
        $this->guard($request);
        $q = trim((string) $request->query('q', ''));
        $query = Booking::query()->with('customer');
        if ($date = $request->query('date')) {
            $day = \Illuminate\Support\Carbon::parse($date, $this->tz());
            $query->whereBetween('pickup_at', [$day->copy()->startOfDay()->utc(), $day->copy()->endOfDay()->utc()]);
        } elseif ($q !== '') {
            $query->where(fn ($w) => $w->where('reference', 'like', "%{$q}%")->orWhere('external_reference', 'like', "%{$q}%")
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"))
                ->orWhere('meta', 'like', '%'.str_replace(['"', '\\'], '', $q).'%'));
        } else {
            $query->where('pickup_at', '>=', now()->startOfDay());
        }

        return response()->json($query->orderBy('pickup_at')->limit(50)->get()->map(fn ($b) => $this->row($b))->values(),
            200, ['Cache-Control' => 'no-store']);
    }

    /**
     * POST /reports/claude/bookings — the office's New booking form, same fields and
     * checks (StoreBookingRequest), run as the director who switched Claude booking on.
     * Sends nothing to the customer.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $this->writer($request);

        $form = StoreBookingRequest::create(route('bookings.store'), 'POST', $request->json()->all() ?: $request->all());
        $form->setContainer(app())->setRedirector(app('redirect'));
        $form->setUserResolver(fn () => $user);
        try {
            $form->validateResolved();
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['ok' => false, 'errors' => $e->errors()], 422);
        }

        $before = Booking::max('id') ?? 0;
        app(BookingController::class)->store($form);
        $made = Booking::where('id', '>', $before)->orderBy('id')->get();
        abort_if($made->isEmpty(), 500, 'No booking was created.');
        $main = $made->first();

        // Office-only note (directors, 2 Dec 2026): never on the customer's email or driver's job.
        $note = trim((string) ($request->json('office_note') ?? $request->input('office_note', '')));
        foreach ($made as $b) {
            $b->forceFill(['meta' => array_merge($b->meta ?? [], array_filter(['made_by_claude' => now()->toIso8601String(),
                'claude_for' => $user->name, 'office_note' => $note !== '' ? mb_substr($note, 0, 1000) : null]))])->save();
        }
        $this->tellDirectors('🤖 Claude made booking '.$main->reference, 'Made on '.$user->name.'\'s instruction: '.$main->displayName().', '
            .$main->pickup_at?->timezone($this->tz())->format('D j M H:i').'. Nothing was sent to the customer.', $main);
        Log::info('[claude] booking created', ['refs' => $made->pluck('reference')->all(), 'for' => $user->id]);

        return response()->json(['ok' => true, 'bookings' => $made->map(fn ($b) => $this->row($b->fresh()))->values()]);
    }

    /** POST /reports/claude/bookings/{ref}/use-credit — the "Use £X" button. */
    public function useCredit(Request $request, string $ref, CustomerAccount $account): JsonResponse
    {
        $user = $this->writer($request);
        $b = Booking::where('reference', $ref)->orWhere('external_reference', $ref)->firstOrFail();
        $used = $account->useCredit($b->loadMissing('customer', 'payments'), $user);
        if ($used > 0) {
            $this->tellDirectors('🤖 Claude used £'.number_format($used, 2).' credit on '.$b->reference, 'On '.$user->name.'\'s instruction.', $b);
        }

        return response()->json(['ok' => $used > 0, 'used' => $used, 'booking' => $this->row($b->fresh())]);
    }

    private function tellDirectors(string $title, string $body, Booking $b): void
    {
        try {
            app(\App\Services\Watchdog\AdminAlerts::class)->notifyDirectors('claude_action', $title, $body, 'warning', $b, null);
        } catch (\Throwable $e) {
            Log::warning('[claude] alert failed: '.$e->getMessage());
        }
    }
}
