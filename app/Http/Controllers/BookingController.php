<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use Illuminate\Http\JsonResponse;
use App\Http\Requests\StoreBookingRequest;
use App\Http\Requests\UpdateBookingRequest;
use App\Models\Airport;
use App\Models\Booking;
use App\Models\CorporateAccount;
use App\Models\Quote;
use App\Models\VehicleType;
use App\Services\BookingService;
use App\Services\BookingStatusService;
use App\Services\Messaging\BookingNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BookingController extends Controller
{
    public function __construct(
        private readonly BookingService $bookings,
        private readonly BookingStatusService $status,
        private readonly BookingNotifier $notifier,
        private readonly \App\Services\Calendar\GoogleCalendarService $google,
        private readonly \App\Services\Calendar\CalendarTimeSync $timeSync,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        // Drivers never see the bookings area — their world is My jobs, which
        // shows only their own assigned work (and no prices).
        if ($user->isDriver() && ! $user->isAdmin()) {
            return redirect()->route('driver.jobs');
        }

        // Sticky memory: remember the last time-filter + status the operator
        // chose, and restore them when they land on /bookings bare (from the nav)
        // by redirecting to the canonical URL so pagination/links stay consistent.
        if ($request->filled('filter')) {
            session(['bookings.filter' => $request->query('filter')]);
        }
        if ($request->has('status')) {
            session(['bookings.status' => (string) $request->query('status')]);
        }
        if (! $request->hasAny(['filter', 'month', 'q', 'status', 'page', 'from', 'to', 'by', 'driver', 'payment', 'ran', 'vehicle'])
            && (session('bookings.filter') || session('bookings.status'))) {
            return redirect()->route('bookings.index', array_filter([
                'filter' => session('bookings.filter'),
                'status' => session('bookings.status') ?: null,
            ]));
        }

        ['query' => $query, 'q' => $q, 'month' => $month, 'filter' => $filter, 'statusFilter' => $statusFilter, 'driverName' => $driverName]
            = $this->applyBookingFilters($request);

        $bookings = $query->paginate(30)->withQueryString();

        // Remember this exact list view so a booking page can send the operator
        // straight back to where they were (same month/filter/search/page).
        session(['bookings.return_url' => $request->fullUrl()]);

        return view('bookings.index', [
            'bookings' => $bookings,
            'q' => $q,
            'filter' => $filter,
            'month' => $month,
            'statusFilter' => $statusFilter,
            'driverName' => $driverName ?: null,
            'attention' => $this->attentionItems($request, $q, $month, $statusFilter),
        ]);
    }

    /**
     * Build the bookings query from the request (search + time/month scope +
     * status filter). Shared by the list and the CSV export so the two never
     * disagree. Returns the query plus the resolved context for the view.
     *
     * @return array{query: \Illuminate\Database\Eloquent\Builder, q: string, month: ?Carbon, filter: string, statusFilter: ?string}
     */
    private function applyBookingFilters(Request $request): array
    {
        $user = $request->user();

        $query = Booking::with(['customer', 'vehicleType', 'driver', 'corporateAccount', 'calendarEvent', 'calendarEvents', 'stops', 'linkedBooking']);

        // Corporate clients only ever see their own account's bookings.
        if ($user->isCorporateClient()) {
            $query->whereIn('corporate_account_id', $user->corporateAccounts->pluck('id'));
        }

        // Search — reference, ETO reference, customer name/phone, lead passenger.
        $q = trim((string) $request->query('q'));
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('reference', 'like', "%{$q}%")
                    ->orWhere('external_reference', 'like', "%{$q}%")
                    ->orWhere('meta->lead_name', 'like', "%{$q}%")
                    // ...or the driver who did the job (name or callsign).
                    ->orWhereHas('driver', fn ($d) => $d->where('name', 'like', "%{$q}%")
                        ->orWhereHas('driverProfile', fn ($p) => $p->where('callsign', 'like', "%{$q}%")))
                    ->orWhere('pickup_address', 'like', "%{$q}%")
                    ->orWhere('destination_address', 'like', "%{$q}%")
                    ->orWhere('flight_number', 'like', "%{$q}%")
                    ->orWhereHas('customer', function ($c) use ($q) {
                        $c->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%");
                        $digits = preg_replace('/\D+/', '', $q);
                        if (strlen($digits) >= 5) {
                            // 07700 900123 / +44 7700… / 7700900123 all find the same customer.
                            foreach (collect(\App\Support\Phone::variants($q))->push($digits)->map(fn ($v) => preg_replace('/\D+/', '', (string) $v))->unique() as $v) {
                                $c->orWhereRaw("replace(replace(replace(phone, ' ', ''), '+', ''), '-', '') like ?", ['%'.$v.'%']);
                            }
                        }
                    });
            });
        }

        // Driver filter (from the Profit page) — every job that payroll groups
        // under this driver, matching the assigned driver's name OR a callsign /
        // manual name that resolves to it, so the list matches the commission count.
        $driverName = trim((string) $request->query('driver'));
        if ($driverName !== '') {
            $aliases = Booking::driverNameAliases($driverName);
            $extraIds = $this->extraCarBookingIds($driverName, $aliases);
            $query->where(function ($sub) use ($driverName, $aliases, $extraIds) {
                $sub->whereHas('driver', fn ($d) => $d->where('name', $driverName));
                foreach ($aliases as $alias) {
                    $sub->orWhereRaw("lower(json_extract(meta, '$.driver_details.name')) = ?", [$alias]);
                }
                // ...and the jobs they did as an EXTRA car on a multi-car job.
                if ($extraIds !== []) {
                    $sub->orWhereIn('id', $extraIds);
                }
            });
        }

        // A date RANGE from the Review page — from/to over either the trip date
        // (by=pickup, default) or the booked/created date (by=created). ran=1
        // keeps only jobs that have already run (the "Completed" lens). This is
        // how every figure on the Review page drills through to its exact list.
        $from = $request->date('from');
        $to = $request->date('to');
        $rangeField = $request->query('by') === 'created' ? 'created_at' : 'pickup_at';
        $rangeMode = (bool) ($from || $to);

        // A specific MONTH view (YYYY-MM) — every booking that month, for payroll
        // and month-end checks. Takes precedence over the quick tabs.
        $monthParam = (string) $request->query('month');
        $month = preg_match('/^\d{4}-\d{2}$/', $monthParam)
            ? Carbon::createFromFormat('Y-m', $monthParam, config('app.timezone'))->startOfMonth()
            : null;

        if ($rangeMode) {
            // A blank end is OPEN: "From 22 Oct" means 22 Oct onwards (it used to
            // collapse to that single day and looked like bookings were missing);
            // a blank start means everything up to the To date.
            if ($from) {
                $query->where($rangeField, '>=', $from->copy()->startOfDay());
            }
            if ($to) {
                $query->where($rangeField, '<=', $to->copy()->endOfDay());
            }
            if ($request->boolean('ran')) {
                $query->where('pickup_at', '<=', now()); // only jobs that have run
            }
            // Chronological by the field being ranged on: a "came in" (created)
            // view reads first-of-month → last (the order they were booked); a
            // pickup view reads earliest trip → latest.
            $query->orderBy($rangeField);
            $filter = 'range';
        } elseif ($month) {
            $query->whereBetween('pickup_at', [$month, $month->copy()->endOfMonth()])->orderBy('pickup_at');
            $filter = 'month';
        } else {
            // Time filter for order. Default to Upcoming (soonest first); when
            // searching, default to All so a match isn't hidden by its date.
            // A search or a driver lookup shows every date (past and future), newest first.
            $filter = $request->query('filter') ?: (($q !== '' || trim((string) $request->query('driver')) !== '') ? 'all' : 'upcoming');
            match ($filter) {
                'today' => $query->whereBetween('pickup_at', [now()->startOfDay(), now()->endOfDay()])->orderBy('pickup_at'),
                // Jobs a driver is out on RIGHT NOW (set off → not yet completed),
                // matching the dashboard's "Active now" count — recency-guarded so
                // a job stuck in a driving status days ago can't show. Not tied to
                // today's date, so a late-night job that crossed midnight still shows.
                'active' => $query->whereIn('status', [
                    BookingStatus::EnRoute->value,
                    BookingStatus::Arrived->value,
                    BookingStatus::Collected->value,
                ])->where('pickup_at', '>=', now()->subHours(12))->orderBy('pickup_at'),
                // Bookings that CAME IN today (created today), for the dashboard
                // tile — listed in pickup-date order so the day headers read top-down.
                'booked-today' => $query->whereDate('created_at', today())->orderBy('pickup_at'),
                'past' => $query->where('pickup_at', '<', now()->startOfDay())->orderByDesc('pickup_at'),
                'all' => $query->orderByDesc('pickup_at'),
                default => $query->where('pickup_at', '>=', now()->startOfDay())->orderBy('pickup_at'), // upcoming
            };
        }

        // Status filter (orthogonal to the time/month scope): pick a single
        // status to view, e.g. just cancelled or just completed. With none
        // chosen we HIDE cancelled — a cancelled job isn't a journey that ran,
        // so it must not inflate the count. (No-show is kept: it still happened.)
        $status = $request->query('status');
        $statusFilter = in_array($status, BookingStatus::values(), true) ? $status : null;
        if ($statusFilter) {
            $query->where('status', $statusFilter);
        } elseif ($rangeMode) {
            // Range drill-through matches the Review figures, which exclude BOTH
            // cancelled and no-show (neither is revenue/a journey that ran).
            $query->whereNotIn('status', [BookingStatus::Cancelled->value, BookingStatus::NoShow->value]);
        } elseif ($q === '') {
            // Hide cancelled only in the browse view; a search should still find
            // a cancelled booking when you're looking one up by name/reference.
            $query->where('status', '!=', BookingStatus::Cancelled->value);
        }

        // Vehicle-type filter (from the Review "revenue by vehicle" table).
        $vehicle = (int) $request->query('vehicle');
        if ($vehicle > 0) {
            $query->where('vehicle_type_id', $vehicle);
        }

        // Payment split (from the Review page): paid vs still-owing.
        $payment = $request->query('payment');
        if ($payment === 'paid') {
            $query->where('payment_status', 'paid');
        } elseif ($payment === 'unpaid') {
            $query->where('payment_status', '!=', 'paid');
        }

        return compact('query', 'q', 'month', 'filter', 'statusFilter', 'driverName');
    }

    /**
     * Bookings where this driver ran an EXTRA car (meta extra_drivers), matched the
     * way payroll and the driver app match them: the phone's last 10 digits, else
     * the name (or a short name / callsign that resolves to it).
     *
     * @param  array<int, string>  $aliases
     * @return array<int, int>
     */
    private function extraCarBookingIds(string $driverName, array $aliases): array
    {
        $last10 = fn (?string $p) => substr(preg_replace('/\D+/', '', (string) $p), -10);
        $user = \App\Models\User::with('coverDriver')->where('name', $driverName)->first();
        $directory = $user?->coverDriver ?? \App\Models\CoverDriver::where('name', $driverName)->first();
        $phones = array_values(array_filter(array_unique([
            $last10($user?->phone), $last10($directory?->phone),
        ]), fn ($p) => strlen($p) === 10));

        $metaText = \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'mysql' ? 'CAST(meta AS CHAR)' : 'meta';

        return Booking::query()->select(['id', 'meta'])
            ->whereRaw("{$metaText} LIKE ?", ['%extra_drivers%'])
            ->get()
            ->filter(function (Booking $b) use ($aliases, $phones, $last10) {
                foreach ($b->extraDrivers() as $e) {
                    $p = $last10($e['phone'] ?? null);
                    if ($p !== '' && strlen($p) === 10 && in_array($p, $phones, true)) {
                        return true;
                    }
                    $name = mb_strtolower(trim((string) ($e['name'] ?? '')));
                    $full = $name !== '' ? mb_strtolower((string) Booking::resolveDriverFullName($name)) : '';
                    if ($name !== '' && (in_array($name, $aliases, true) || in_array($full, $aliases, true))) {
                        return true;
                    }
                }

                return false;
            })
            ->pluck('id')->all();
    }

    /**
     * Ops "needs attention" pins for the top of the list (admins only, on the
     * live browse view): jobs unallocated within 2h of pickup, flagged by the
     * ETO audit, or looking like a duplicate. Bounded to the next few days.
     *
     * @return \Illuminate\Support\Collection<int, array{booking: Booking, reasons: array<int, string>}>
     */
    private function attentionItems(Request $request, string $q, ?Carbon $month, ?string $statusFilter): \Illuminate\Support\Collection
    {
        // Only on the plain live view, and only for admins.
        if ($q !== '' || $month || $statusFilter || ! $request->user()->isAdmin()) {
            return collect();
        }

        return Booking::with(['customer', 'driver', 'vehicleType', 'airport'])
            ->whereNotIn('status', [
                BookingStatus::Cancelled->value, BookingStatus::NoShow->value, BookingStatus::Complete->value,
            ])
            ->whereBetween('pickup_at', [now(), now()->addDays(3)])
            ->orderBy('pickup_at')
            ->limit(80)
            ->get()
            ->map(function (Booking $b) {
                $reasons = [];
                if (! $b->driver_id && $b->pickup_at->lte(now()->addHours(2))) {
                    $reasons[] = 'unallocated';
                }
                if (! empty($b->meta['audit_issues'])) {
                    $reasons[] = 'audit';
                }
                if ($b->looksDuplicated()) {
                    $reasons[] = 'duplicate';
                }

                return ['booking' => $b, 'reasons' => $reasons];
            })
            ->filter(fn ($x) => $x['reasons'] !== [])
            ->take(10)
            ->values();
    }

    /**
     * CSV export of exactly the current list view (same month/filter/status/
     * search). For payroll and accounts — one button, one file.
     */
    public function export(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        ['query' => $query, 'month' => $month, 'filter' => $filter] = $this->applyBookingFilters($request);

        $tag = $month ? $month->format('Y-m') : ($filter ?: 'list');
        $filename = 'cet-bookings-'.$tag.'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Time', 'Ref', 'ETO Ref', 'Customer', 'Pickup', 'Drop-off',
                'Vehicle', 'Driver', 'Pax', 'Status', 'Fare', 'Payment', 'Booked on', 'Source']);

            $query->chunk(200, function ($rows) use ($out) {
                foreach ($rows as $b) {
                    fputcsv($out, [
                        $b->pickup_at?->format('Y-m-d'),
                        $b->pickup_at?->format('H:i'),
                        $b->reference,
                        $b->external_reference,
                        $b->displayCustomerName(),
                        $b->displayPickupAddress(),
                        $b->displayDropoffAddress(),
                        $b->displayVehicleType(),
                        $b->driver?->name ?? ($b->meta['driver_details']['name'] ?? 'Unassigned'),
                        $b->passengerCount(),
                        $b->status->label(),
                        $b->fareAmount(),
                        $b->payment_method?->label(),
                        $b->created_at?->timezone(config('app.timezone'))->format('Y-m-d H:i'),
                        // Where it came from — so "did the website/ads bring it?" is answerable.
                        filled($b->source_system) ? strtoupper((string) $b->source_system).' import'
                            : (['web' => 'Website', 'phone' => 'Office (typed in)', 'intake' => 'Paste a booking',
                                'portal' => 'Corporate portal'][$b->source] ?? ucfirst((string) ($b->source ?: 'unknown'))),
                    ]);
                }
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function create(Request $request): View
    {
        // Optionally prefill from an AI quote (quote=ID) so a quote converts to
        // a confirmed booking in seconds.
        $quote = $request->filled('quote')
            ? Quote::with('vehicleType')->find($request->integer('quote'))
            : null;

        // Optionally prefill from a customer (rebook=… from the CRM).
        $customer = $request->filled('customer')
            ? \App\Models\Customer::with('preferredVehicleType')->find($request->integer('customer'))
            : null;

        // Optionally prefill from an EMAIL enquiry (enquiry=ID) — pulls the whole
        // journey (pickup, drop-off, time, passengers, vehicle, price) the AI
        // already read from the email, so an emailed booking is one click away.
        $enquiry = $request->filled('enquiry')
            ? \App\Models\EmailEnquiry::find($request->integer('enquiry'))
            : null;

        return view('bookings.create', $this->formData($request) + [
            'quote' => $quote,
            'customer' => $customer,
            'enquiry' => $enquiry,
            'prefill' => $enquiry ? $this->prefillFromEnquiry($enquiry) : [],
        ]);
    }

    /** Map an email enquiry's AI-extracted fields onto the booking form. */
    private function prefillFromEnquiry(\App\Models\EmailEnquiry $enquiry): array
    {
        $ex = $enquiry->extracted ?? [];

        $pickupAt = null;
        if (! empty($ex['pickup_datetime'])) {
            try {
                $pickupAt = \Illuminate\Support\Carbon::parse($ex['pickup_datetime'])->format('Y-m-d\TH:i');
            } catch (\Throwable) {
                $pickupAt = null;
            }
        }

        $vehicleId = ! empty($ex['vehicle'])
            ? \App\Models\VehicleType::where('slug', $ex['vehicle'])->value('id')
            : null;

        return array_filter([
            'customer_name' => $enquiry->from_name ?: ($ex['customer_name'] ?? null),
            'customer_email' => $enquiry->from_email,
            'pickup_address' => $ex['pickup'] ?? null,
            'destination_address' => $ex['destination'] ?? null,
            'pickup_at' => $pickupAt,
            'passengers' => $ex['passengers'] ?? null,
            'vehicle_type_id' => $vehicleId,
            'quoted_price' => $enquiry->quote_amount,
            'special_requests' => $ex['notes'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    public function store(StoreBookingRequest $request): RedirectResponse
    {
        $booking = $this->bookings->createFromForm($request->validated(), $request->user());

        // VAT invoice chosen on the form (e.g. a phone booking for a company):
        // flag it + route to the Ltd/Square entity, and keep the company details
        // for the invoice. The company name becomes the invoice "bill to"; the
        // lead passenger still shows as the traveller.
        // On EVERY leg of a return — the trip is one VAT invoice. (It used to flag
        // only the outbound, so the return was priced and emailed without VAT.)
        if ($request->boolean('vat_invoice')) {
            $company = trim((string) $request->input('vat_company', ''));
            $details = array_filter([
                'company' => $company,
                'vat_number' => trim((string) $request->input('vat_number', '')),
                'address' => trim((string) $request->input('vat_address', '')),
            ], fn ($v) => $v !== '');
            $legs = $booking->fresh()->invoiceGroupBookings();
            foreach (($legs->isNotEmpty() ? $legs : collect([$booking])) as $leg) {
                $leg = $leg->fresh();
                $leg->setVatInvoiceRequested(true);
                $meta = $leg->meta ?? [];
                $meta['vat_details'] = $details;
                if ($company !== '') {
                    $meta['booker_name'] = $company; // invoice bills the company
                }
                $leg->forceFill(['meta' => $meta])->save();
                // The auto-made unpaid card line was created before VAT was added —
                // bring it up to the VAT-inclusive amount the customer will pay.
                $payable = $leg->amountPayable();
                if ($payable !== null) {
                    $leg->payments()->where('method', 'card')->whereIn('status', ['pending', 'link_sent'])
                        ->get()->each(fn ($p) => abs((float) $p->amount - (float) $leg->fareGross()) < 0.01
                            ? $p->forceFill(['amount' => $payable])->save() : null);
                }
            }
            $booking->refresh();
        }

        // Stamp the billing company on EVERY leg so it's explicit and permanent, like
        // the website does: a VAT-invoice booking is the Ltd (transfers), everyone else
        // is the PVT sister (chauffeurs). This is what drives the PVT email + invoice,
        // so a non-VAT booking is PVT regardless of which card provider is configured —
        // no silent fallback to the main company. Done before the emails go out.
        // An ACCOUNT booking is always invoiced with VAT, so it's the Ltd too (QA 25 Nov
        // 2026: account jobs were billed £320 + £64 VAT but stamped to PVT LTD).
        $isAccount = $request->input('payment_method') === 'account' || filled($request->input('corporate_account_id'));
        $entity = ($request->boolean('vat_invoice') || $isAccount) ? 'transfers' : 'chauffeurs';
        foreach ($booking->fresh()->invoiceGroupBookings() as $leg) {
            if (($leg->meta['billing_entity'] ?? null) !== $entity) {
                $leg->forceFill(['meta' => array_merge($leg->meta ?? [], ['billing_entity' => $entity])])->save();
            }
        }

        // Email the customer a confirmation for this office-made booking, when the
        // operator left the box ticked and the customer has an email. Deliberate,
        // one booking at a time (unlike a bulk import, which never emails). Once
        // per booking; a send failure is reported to the office, never fatal.
        if ($request->boolean('email_customer')) {
            // ONE confirmation for the whole trip: the email lists every journey (the
            // return too) and the trip total, with a pay link that charges the lot.
            // It used to send one per leg, which now would be two near-identical
            // emails. Sent from the outbound leg; every leg is marked as emailed.
            // A send failure is reported, never fatal.
            $group = $booking->fresh()->invoiceGroupBookings();
            $legs = $group->isNotEmpty() ? $group : collect([$booking->fresh()]);
            $legs = $legs->sortBy(fn ($b) => [$b->is_return_leg ? 1 : 0, $b->pickup_at?->timestamp ?? 0])->values()->take(1);
            foreach ($legs as $leg) {
                if (blank($leg->customer?->email)
                    || ! $leg->customerEmailAllowed()
                    || ! empty($leg->meta['customer_email_sent'])) {
                    continue;
                }
                try {
                    // For an unpaid CARD booking, include a "Pay now" link routed to the
                    // right provider (Square for VAT, Stripe otherwise); the link charges
                    // the whole trip for a return. Null for cash/account/paid.
                    $payUrl = $this->customerPayLink($leg);

                    \Illuminate\Support\Facades\Mail::to($leg->customer->email)
                        ->send(new \App\Mail\BookingConfirmationMail($leg, paid: false, payUrl: $payUrl));
                    $sentAt = now()->toIso8601String();
                    foreach (($group->isNotEmpty() ? $group : collect([$leg])) as $each) {
                        $each = $each->fresh();
                        $each->markCustomerEmailed($sentAt);
                    }
                } catch (\Throwable $e) {
                    \App\Support\MailFailure::report('admin booking confirmation', $e, $leg);
                }
            }
        }

        // Always tell the OFFICE (ops inbox) a new booking has been created —
        // for admin-made bookings too, not just the web widget. A paid one will
        // email the office again on payment (via the webhook).
        $this->status->emailOffice($booking->fresh(), 'new');

        // Link the originating quote, if this booking came from one.
        if ($request->filled('quote_id')) {
            Quote::where('id', $request->integer('quote_id'))
                ->whereNull('converted_booking_id')
                ->update(['converted_booking_id' => $booking->id]);
        }

        // Mark the source email enquiry as booked so it drops off the open inbox.
        if ($request->filled('enquiry_id')) {
            \App\Models\EmailEnquiry::where('id', $request->integer('enquiry_id'))
                ->update(['status' => 'booked', 'customer_id' => $booking->customer_id]);
        }

        return redirect()
            ->route('bookings.show', $booking)
            ->with('status', "Booking {$booking->reference} created successfully.");
    }

    /**
     * A hosted "Pay now" link for a customer's confirmation email — only for an
     * UNPAID card booking with a positive amount and a configured provider. The
     * amount is VAT-inclusive (amountPayable). Null otherwise (cash/account/paid,
     * or no card provider), so the email just shows the status with no button.
     */
    private function customerPayLink(Booking $booking): ?string
    {
        if (($booking->payment_method?->value ?? null) !== 'card' || $booking->fareIsPaid()) {
            return null;
        }
        $amount = $booking->amountPayable();
        if ($amount === null || $amount <= 0) {
            return null;
        }

        // A STABLE signed CET link, not a baked provider URL. The checkout is built
        // fresh when the customer clicks (widget.pay), so if the office corrects the
        // price the same link always charges the current figure — the old price can
        // never resurface in an email that's already been sent.
        return \Illuminate\Support\Facades\URL::signedRoute('widget.pay', ['booking' => $booking->id]);
    }

    /**
     * Read-only transcript of the texts on this booking's masked line, pulled
     * live from Twilio (nothing stored). Super-admins only — it shows the content
     * of private driver↔customer messages, so it's kept to the directors. Returns
     * JSON for the lazy-loaded panel on the booking page.
     */
    public function messages(Request $request, Booking $booking, \App\Services\Telephony\TwilioMessageLog $log): JsonResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        if (! $log->configured()) {
            return response()->json(['configured' => false, 'messages' => [], 'calls' => []]);
        }

        $messages = collect($log->forBooking($booking))->map(fn ($m) => [
            'sender' => $m['sender'],
            'body' => $m['body'],
            'at' => $m['sent_at']?->copy()->timezone(config('app.timezone'))->format('D d M, H:i'),
            'status' => $m['status'],
        ])->values();

        $calls = collect($log->callsForBooking($booking))->map(fn ($c) => [
            'caller' => $c['caller'],
            'callee' => $c['callee'],
            'at' => $c['at']?->copy()->timezone(config('app.timezone'))->format('D d M, H:i'),
            'duration' => $this->durationLabel((int) $c['duration'], (string) ($c['status'] ?? '')),
            'status' => $c['status'],
        ])->values();

        // A driver's text can't reach a passenger with a non-UK number (17 Dec 2026:
        // Zee → Bob, Twilio 21612): give the office a one-tap WhatsApp to pass it on BY
        // HAND, clearly from the office, with the one number to ring the driver.
        $relay = null;
        $pax = $booking->currentCustomerContactNumber();
        if (\App\Support\Phone::isForeign($pax) && ($wa = \App\Support\Phone::wa($pax))) {
            $driverName = $booking->driverPublicName() ?: 'your driver';
            $line = $booking->customerMaskedNumber();
            $relay = [
                'wa' => 'https://wa.me/'.$wa.'?text=',
                'prefix' => 'Message from your driver '.$driverName.', sent via the Central Executive Transfers office:'."\n\n",
                'suffix' => $line ? "\n\n".'To reach your driver, please call '.$line.' (texts can\'t reach your number).' : '',
            ];
        }

        return response()->json(['configured' => true, 'messages' => $messages, 'calls' => $calls, 'relay' => $relay]);
    }

    /** Human-readable call outcome: a duration when connected, else why it didn't. */
    private function durationLabel(int $seconds, string $status): string
    {
        $status = strtolower($status);
        if (in_array($status, ['no-answer', 'busy', 'failed', 'canceled', 'cancelled'], true)) {
            return match ($status) {
                'no-answer' => 'No answer',
                'busy' => 'Busy',
                'canceled', 'cancelled' => 'Cancelled',
                default => 'Failed',
            };
        }
        if ($seconds <= 0) {
            return 'Not connected';
        }
        $m = intdiv($seconds, 60);
        $s = $seconds % 60;

        return $m > 0 ? $m.'m '.$s.'s' : $s.'s';
    }

    public function show(Request $request, Booking $booking): View|RedirectResponse
    {
        // A director opened it: stop the "new booking" repeat pushes (24 Nov 2026).
        if ($request->user()?->isAdmin() && empty($booking->meta['seen_at'])) {
            $booking->forceFill(['meta' => array_merge($booking->meta ?? [], ['seen_at' => now()->toIso8601String()])])->saveQuietly();
        }

        // Drivers never see the full booking (prices, payment, comms) — they get
        // the driver job screen, and only for their own job.
        if ($request->user()->isDriver() && ! $request->user()->isAdmin()) {
            return $booking->driver_id === $request->user()->id
                ? redirect()->route('driver.job', $booking)
                : redirect()->route('driver.jobs');
        }

        // Authorisation: corporate clients can only view their own bookings.
        if ($request->user()->isCorporateClient()
            && ! $request->user()->corporateAccounts->pluck('id')->contains($booking->corporate_account_id)) {
            abort(403);
        }

        // Auto-follow the live calendar: when Google Calendar is connected, reading
        // this booking silently matches its time to the live event (the operator's
        // source of truth) so a time changed directly on Google shows here without
        // any button. Read-only — it never writes to Google. A no-op until the
        // credentials are configured on the server, and failures are swallowed so
        // the page always renders.
        $this->autoFollowCalendar($booking);

        // Recover location data: geocode the pickup/drop-off if we don't have it
        // (e.g. created while the Maps key was down), so the timeline's distance
        // checks and the driver geofence start working again. Cooldown-guarded.
        if ($request->user()->isAdmin()) {
            try { $booking->ensureEndsGeocoded(); } catch (\Throwable) {
            }
        }

        // Catch-up for a MISSED WEBHOOK on an online payment WE captured. This is
        // deliberately gated to bookings that carry a real provider payment record
        // (meta['square_payment'] — set only when our Stripe/Square webhook took the
        // money). It must NEVER fire for an imported/ETO booking that merely reads
        // "paid" (those have no square_payment), so we never retroactively email a
        // customer about an old booking that was taken elsewhere. Idempotent.
        if ($request->user()->isAdmin()
            && filled($booking->meta['square_payment'] ?? null)
            // A payment the OFFICE marked by hand never auto-emails the customer here.
            && ! $booking->latestPaymentIsOfficeRecorded()
            && ($booking->payment_status !== 'paid'
                || empty($booking->meta['paid_email_sent'])
                || empty($booking->meta['office_email_paid_sent']))) {
            $booking = app(BookingStatusService::class)->onFarePaid($booking);
        }

        // Self-heal the Payment history ledger: if the fare is paid but an older
        // "Pay now" card transaction was left reading "Pending" (paid before this
        // was wired), bring it into line on view. Cheap and idempotent.
        // Also when card money came in but the job still reads pending (CET-2B85BB: a £12
        // balance paid with no open line to tick kept showing as owed).
        if ($request->user()->isAdmin() && ($booking->fareIsPaid() || filled($booking->meta['square_payment'] ?? null))) {
            try { $booking->reconcileLedgerFromFarePaid(); } catch (\Throwable) {
            }
        }

        return view('bookings.show', $this->showData($request, $booking));
    }

    /**
     * If the live Google Calendar is reachable, scan this booking against it so
     * the page reflects the calendar exactly — including linking an ETO import
     * to its event by reference on first view, then mirroring the time and the
     * whole details block. Silent and best-effort: skipped when the calendar
     * isn't connected, and any error leaves our stored copy untouched so the
     * page always renders. The expensive match runs once per booking; after
     * that it's a fast single-event read.
     */
    private function autoFollowCalendar(Booking $booking): void
    {
        // OFF by default: the office runs the Command Centre as the source of truth,
        // so a booking's displayed data must NEVER be silently rewritten from the
        // Google Calendar on view — that caused "wrong data appears then corrects".
        // The manual "Match calendar" button still pulls from the calendar on demand.
        // Re-enable with the `calendar_autofollow` setting only if the calendar is
        // the source of truth again.
        if (! \App\Models\Setting::get('calendar_autofollow', false)) {
            return;
        }

        // THE OFFICE IS THE BOSS: the moment a booking is edited in the app, its
        // stored copy becomes the truth and the calendar auto-follow NEVER touches
        // it again — no field can be silently pulled back. The office re-syncs on
        // purpose only via the "Match calendar" button.
        if ($booking->manuallyEdited()) {
            return;
        }

        if (! $this->google->configured() || ! $this->google->active()) {
            return; // not connected — the manual "Scan calendar" button still works
        }

        $linked = filled($booking->calendarEvent?->google_event_id);
        if (! $linked) {
            // Only auto-SEARCH for bookings likely to be on the calendar (they
            // carry a reference), and at most once every few minutes, so an
            // unmatchable booking doesn't hit the API on every page view. The
            // manual "Scan calendar" button always searches on demand.
            if (blank($booking->external_reference)) {
                return;
            }
            $lastTry = $booking->meta['calendar_scan_attempted_at'] ?? null;
            if ($lastTry && \Illuminate\Support\Carbon::parse($lastTry)->gt(now()->subMinutes(10))) {
                return;
            }
            $booking->forceFill(['meta' => array_merge($booking->meta ?? [], [
                'calendar_scan_attempted_at' => now()->toDateTimeString(),
            ])])->save();
        }

        try {
            $this->timeSync->scan($booking);
        } catch (\Throwable $e) {
            // Never let a calendar read break the booking page.
            \Illuminate\Support\Facades\Log::warning('Auto-follow calendar scan failed', [
                'booking' => $booking->id, 'error' => $e->getMessage(),
            ]);
        }
    }

    public function edit(Request $request, Booking $booking): View|RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        // A completed / cancelled booking CAN still be edited — the office needs to
        // correct wrong details (a date, a name) without reverting the status and
        // losing the job's timeline. Editing fields never touches the status history.
        // Edit opens the WHOLE trip (directors, 28 Nov 2026): a return leg opens
        // its outbound, with the Return step filled in from this leg.
        if ($booking->is_return_leg && $booking->linked_booking_id
            && ($outbound = Booking::find($booking->linked_booking_id)) && ! $outbound->is_return_leg) {
            return redirect()->route('bookings.edit', $outbound);
        }

        $booking->load(['customer', 'stops']);

        // Directors (20 Nov 2026): Edit is the SAME form as New booking — same layout,
        // live prices for every vehicle and a "Use £X" re-quote — filled in from this
        // booking. Saving updates this booking (nothing new is created). The values go
        // in as "old input" so every field on the form picks them up; after a failed
        // save the office's own typed values win instead.
        if (! $request->session()->hasOldInput()) {
            $values = $this->bookingFormValues($booking);
            if ($ret = $this->returnLegOf($booking)) {
                $values = array_merge($values, $this->returnFormValues($booking, $ret));
            } elseif ($request->boolean('add_return') && ! $booking->is_return_leg) {
                // "Create return leg" (directors, 10 Dec 2026): open the FULL form with Return
                // picked, so the office sees and checks every detail of the new return before
                // saving. Blank return boxes mean "same as the outbound, reversed".
                $values['journey_type'] = 'return';
                $values = array_merge($values, [
                    'return_pickup_at' => '',
                    'return_pickup_address' => $booking->destination_address,
                    'return_pickup_postcode' => $booking->destination_postcode,
                    'return_destination_address' => $booking->pickup_address,
                    'return_destination_postcode' => $booking->pickup_postcode,
                    'return_flight_number' => '',
                    'return_passengers' => $values['passengers'],
                    'return_suitcases' => $values['suitcases'],
                    'return_hand_luggage' => $values['hand_luggage'],
                    'return_via_stops' => [''],
                    // The outbound keeps its own price; the return is priced on its own and the
                    // trip total on the form = outbound + return (kept in step by the form).
                    'leg_price_out' => $values['quoted_price'],
                    'leg_price_return' => '',
                    'keep_out_price' => $values['quoted_price'],
                ]);
            }
            // "Review & apply" on a customer's own edit (4 Dec 2026): their changes go
            // into the form for the office to check, price and save.
            if ($request->boolean('customer_change') && ($proposal = app(\App\Services\CustomerRequests::class)->proposal($booking))) {
                $proposed = (array) ($proposal['values'] ?? []);
                $dOut = (float) ($proposed['_delta_out'] ?? 0);
                $dRet = (float) ($proposed['_delta_ret'] ?? 0);
                unset($proposed['_delta_out'], $proposed['_delta_ret']);
                $values = array_merge($values, $proposed);
                // Their price + only what the change costs, on the leg it belongs to.
                $money = fn ($v) => number_format(max(0, (float) $v), 2, '.', '');
                if (($dOut || $dRet) && $values['quoted_price'] !== '') {
                    $values['quoted_price'] = $money((float) $values['quoted_price'] + $dOut + $dRet);
                    if (($values['leg_price_return'] ?? '') !== '') {
                        $values['leg_price_return'] = $money((float) $values['leg_price_return'] + $dRet);
                        $values['leg_price_out'] = $money((float) ($values['leg_price_out'] ?: 0) + $dOut);
                    }
                }
                foreach (['via_stops', 'return_via_stops'] as $k) {
                    if (isset($values[$k]) && $values[$k] === []) {
                        $values[$k] = [''];
                    }
                }
            }
            $request->session()->now('_old_input', $values);
        }

        return view('bookings.create', $this->formData($request) + [
            'editing' => $booking,
            'quote' => null,
            'customer' => $booking->customer,
            'enquiry' => null,
            'prefill' => [],
        ]);
    }

    /** The return leg paired with this outbound, if any. */
    private function returnLegOf(Booking $b): ?Booking
    {
        if ($b->is_return_leg || ! $b->linked_booking_id) {
            return null;
        }
        $ret = Booking::with(['customer', 'stops'])->find($b->linked_booking_id);

        return $ret && $ret->is_return_leg ? $ret : null;
    }

    /** The Return step of the form, filled in from the return leg (for Edit). */
    private function returnFormValues(Booking $out, Booking $ret): array
    {
        $r = $this->bookingFormValues($ret);
        $o = $this->bookingFormValues($out);
        $fare = fn ($v) => $v !== '' && $v !== null ? (float) $v : null;
        $outFare = $fare($o['quoted_price']);
        $retFare = $fare($r['quoted_price']);

        return [
            'journey_type' => 'return',
            'return_pickup_at' => $r['pickup_at'],
            'return_pickup_address' => $r['pickup_address'],
            'return_pickup_postcode' => $r['pickup_postcode'],
            'return_destination_address' => $r['destination_address'],
            'return_destination_postcode' => $r['destination_postcode'],
            'return_flight_number' => $r['flight_number'],
            'return_passengers' => $r['passengers'],
            'return_suitcases' => $r['suitcases'],
            'return_hand_luggage' => $r['hand_luggage'],
            'return_via_stops' => $ret->viaStops() ?: [''],
            'return_vehicle_type_id' => (string) $r['vehicle_type_id'] !== (string) $o['vehicle_type_id'] ? $r['vehicle_type_id'] : '',
            // The price box is the TRIP total; each leg keeps its own share.
            'quoted_price' => ($outFare !== null || $retFare !== null) ? number_format(($outFare ?? 0) + ($retFare ?? 0), 2, '.', '') : '',
            'leg_price_out' => $outFare !== null ? number_format($outFare, 2, '.', '') : '',
            'leg_price_return' => $retFare !== null ? number_format($retFare, 2, '.', '') : '',
        ];
    }

    /**
     * Split one Edit save of a whole return trip into the outbound's and the
     * return's own form data. Each leg keeps its own price share, extras and
     * notes; a shared field (customer, payment, VAT, notes…) only changes on the
     * return when the office actually changed it on the form.
     *
     * @return array{0: array, 1: array}
     */
    private function splitTripEdit(Booking $out, ?Booking $ret, array $data): array
    {
        $num = fn ($v) => $v !== null && $v !== '' && is_numeric($v) ? round((float) $v, 2) : null;
        $total = $num($data['quoted_price'] ?? null);
        $retPrice = $num($data['leg_price_return'] ?? null) ?? ($ret ? $num($ret->fareAmount()) : null);
        if (! $ret && $out->status->isTerminal()) {
            // Adding a return to a FINISHED job (directors, 10 Dec 2026): the outbound's
            // price never changes. The return gets its own price, or what the total adds.
            $outPrice = $num($out->fareAmount());
            $retPrice ??= ($total !== null && $outPrice !== null && $total > $outPrice) ? round($total - $outPrice, 2) : null;
        } elseif ($total === null) {
            $outPrice = $retPrice = null;
        } elseif ($retPrice === null || $retPrice > $total) {
            $outPrice = round($total / 2, 2);
            $retPrice = round($total - $outPrice, 2);
        } else {
            $outPrice = round($total - $retPrice, 2);
        }

        $outData = array_merge($data, ['journey_type' => 'one_way', 'quoted_price' => $outPrice]);

        $before = $this->bookingFormValues($out);
        $retData = $ret ? $this->bookingFormValues($ret) : $outData;
        if (! $ret) {
            // A NEW return starts unpaid, with no deposit and no outside reference of its
            // own — never the outbound's (10 Dec 2026: Kevin Mullen's return came out
            // "paid" because the form carries the outbound's payment status).
            $retData['payment_status'] = 'pending';
            $retData['deposit_amount'] = null;
            $retData['deposit_paid'] = false;
            $retData['external_reference'] = '';
        }
        foreach (['customer_name', 'lead_name', 'lead_phone', 'customer_phone', 'customer_email', 'payment_method',
            'corporate_account_id', 'cost_code', 'corporate_reference', 'vat_invoice', 'vat_company', 'vat_number',
            'vat_address', 'child_seats', 'booster_seats', 'infant_seats', 'special_requests', 'driver_notes',
            'wheelchair', 'ribbon', 'booking_source', 'heard_about'] as $k) {
            $was = (string) ($before[$k] ?? '');
            $now = (string) ($data[$k] ?? '');
            // Numbers are shown laid out ("07700 900123") but stored international
            // (+447700900123): the same number re-saved hasn't changed.
            $samePhone = in_array($k, ['lead_phone', 'customer_phone'], true)
                && \App\Support\Phone::e164($was) !== null && \App\Support\Phone::e164($was) === \App\Support\Phone::e164($now);
            if (! $ret || ($now !== $was && ! $samePhone)) {
                $retData[$k] = $data[$k] ?? null;
            }
        }

        $airport = fn ($a) => \App\Support\AirportMatcher::isAirport((string) $a);
        $pickup = trim((string) ($data['return_pickup_address'] ?? '')) ?: $data['destination_address'];
        $drop = trim((string) ($data['return_destination_address'] ?? '')) ?: $data['pickup_address'];
        $filled = fn ($k) => ($data['return_'.$k] ?? null) !== null && $data['return_'.$k] !== '';

        $retData = array_merge($retData, [
            'journey_type' => 'one_way',
            'pickup_at' => $data['return_pickup_at'],
            'pickup_address' => $pickup,
            'pickup_postcode' => $filled('pickup_address') ? ($data['return_pickup_postcode'] ?? null) : ($data['destination_postcode'] ?? null),
            'destination_address' => $drop,
            'destination_postcode' => $filled('destination_address') ? ($data['return_destination_postcode'] ?? null) : ($data['pickup_postcode'] ?? null),
            'flight_number' => $data['return_flight_number'] ?? null,
            'flight_landing_at' => $airport($pickup) ? $data['return_pickup_at'] : null,
            'passengers' => $filled('passengers') ? $data['return_passengers'] : ($data['passengers'] ?? null),
            'suitcases' => $filled('suitcases') ? $data['return_suitcases'] : ($data['suitcases'] ?? null),
            'hand_luggage' => $filled('hand_luggage') ? $data['return_hand_luggage'] : ($data['hand_luggage'] ?? null),
            'vehicle_type_id' => $filled('vehicle_type_id') ? $data['return_vehicle_type_id'] : $data['vehicle_type_id'],
            'quoted_price' => $retPrice,
        ]);
        if (! $airport($pickup)) {
            $retData['meet_greet'] = null;
        }
        // The return's OWN stops (4 Dec 2026). They used to be wiped / overwritten with
        // the outbound's on every save, so a return stop could never be added.
        $retData['via_stops'] = array_key_exists('return_via_stops', $data)
            ? array_values(array_filter(array_map('trim', (array) $data['return_via_stops'])))
            : ($ret ? $ret->viaStops() : []);
        if (! $ret) {
            // A brand-new return: no waiting or deposit carried over.
            $retData['waiting'] = null;
            $retData['deposit_amount'] = null;
            $retData['deposit_paid'] = null;
        }

        return [$outData, $retData];
    }

    /** The booking's current details as New-booking form values (for Edit). */
    private function bookingFormValues(Booking $b): array
    {
        $m = $b->meta ?? [];
        $passenger = (string) $b->displayCustomerName();
        $booker = (string) ($b->customer?->name ?? '');
        // Booked for someone else (e.g. a PA for a visitor): show the booker as the
        // customer and the traveller in "Passenger name", exactly like New booking.
        $forSomeoneElse = $booker !== '' && strcasecmp(trim($booker), trim($passenger)) !== 0
            && (filled($m['booked_by'] ?? null) || filled($m['lead_name'] ?? null));
        $wt = $b->waitingTimeInfo() ?? [];
        $vat = (array) ($m['vat_details'] ?? []);
        $isAirportPickup = \App\Support\AirportMatcher::isAirport((string) $b->pickup_address);
        $when = $b->pickup_at?->copy()->timezone(config('app.timezone'))->format('Y-m-d\TH:i');

        return [
            'customer_name' => $forSomeoneElse ? $booker : $passenger,
            'lead_name' => $forSomeoneElse ? $passenger : '',
            'lead_phone' => $m['lead_phone'] ?? '',
            'customer_phone' => $b->customerContactNumber(),
            'customer_email' => $b->customer?->email,
            'journey_type' => $b->journey_type === 'hourly' ? 'hourly' : 'one_way',
            'hours' => $b->hourlyHours() ?? $m['hours'] ?? 3,
            'pickup_address' => $b->pickup_address,
            'pickup_postcode' => $b->pickup_postcode,
            'destination_address' => $b->destination_address,
            'destination_postcode' => $b->destination_postcode,
            'via_stops' => $b->viaStops() ?: [''],
            'pickup_at' => $when,
            'flight_number' => $b->flight_number,
            'flight_landing_at' => $isAirportPickup ? $when : '',
            'airport_id' => $b->airport_id,
            'vehicle_type_id' => $b->vehicle_type_id,
            'vehicle_count' => (int) ($m['vehicle_count'] ?? 1),
            'passengers' => $b->passengerCount() ?? $b->passengers,
            'suitcases' => $b->displaySuitcases(),
            'hand_luggage' => $b->displayHandLuggage(),
            'child_seats' => $m['child_seats'] ?? 0,
            'booster_seats' => $m['booster_seats'] ?? 0,
            'infant_seats' => $m['infant_seats'] ?? 0,
            'meet_greet' => ! empty($m['meet_greet']) ? '1' : '',
            'meeting_board' => $m['meeting_board'] ?? '',
            'meeting_point' => $m['meeting_point'] ?? '',
            'wheelchair' => ! empty($m['wheelchair']) ? '1' : '',
            'ribbon' => ! empty($m['ribbon']) ? '1' : '',
            'waiting' => $b->waitingTimeInfo() !== null ? '1' : '',
            'waiting_minutes' => $wt['minutes'] ?? '',
            'waiting_where' => $wt['where'] ?? '',
            'driver_notes' => $b->driverNotes(),
            'special_requests' => $b->special_requests,
            'payment_method' => $b->payment_method?->value,
            // The price box shows what the job costs NOW (an office override wins).
            'quoted_price' => $b->fareAmount() !== null ? number_format((float) $b->fareAmount(), 2, '.', '') : '',
            'deposit_amount' => $b->depositAmount() ?: '',
            'deposit_paid' => $b->depositPaidAmount() > 0 ? '1' : '',
            'corporate_account_id' => $b->corporate_account_id,
            'cost_code' => $b->cost_code,
            'corporate_reference' => $b->corporate_reference,
            'vat_invoice' => ($m['vat_invoice_requested'] ?? false) ? '1' : '',
            'vat_company' => $vat['company'] ?? '',
            'vat_number' => $vat['vat_number'] ?? '',
            'vat_address' => $vat['address'] ?? '',
            'booking_source' => $m['enquiry_source'] ?? '',
            'heard_about' => $m['heard_about'] ?? '',
            'external_reference' => $b->external_reference,
            'payment_status' => $b->payment_status,
        ];
    }

    public function update(UpdateBookingRequest $request, Booking $booking): RedirectResponse
    {
        $data = $request->validated();
        $ret = $this->returnLegOf($booking);
        $tripNote = '';
        // What each leg shows the customer BEFORE this save, so only a leg that really
        // changed is marked for the "UPDATED" tag (directors, 14 Dec 2026).
        $fpBefore = [$booking->id => $booking->customerFacingFingerprint()];
        if ($ret) {
            $fpBefore[$ret->id] = $ret->fresh()->customerFacingFingerprint();
        }

        // Edit saves the WHOLE trip (directors, 28 Nov 2026): the outbound and the
        // return are updated together; picking Return on a one-way adds the return.
        if (($data['journey_type'] ?? null) === 'return' && ! $booking->is_return_leg) {
            [$outData, $retData] = $this->splitTripEdit($booking, $ret, $data);
            $isNew = ! $ret;
            if (! $ret) {
                $when = Carbon::parse($data['return_pickup_at'], config('app.timezone'));
                $ret = $this->makeReturnLeg($booking, $when, $data['return_flight_number'] ?? null);
            }
            $newReturn = $isNew;
            $retPrevFare = $ret->fareAmount();
            $retPrevVehicle = $ret->vehicle_type_id;
            $retBefore = $isNew ? null : $this->legFingerprint($ret->fresh());
            $this->bookings->updateFromForm($ret->fresh(), $retData);
            $this->afterLegEdit($request, $ret->fresh(), $retPrevFare, $retPrevVehicle, null, $retBefore);
            if (! empty($newReturn)) {
                // A new return rides with the outbound's driver (rotation: inherit, no advance).
                $ret->fresh()->syncReturnFromOutbound($booking->fresh(), driverOnly: true);
            }
            $tripNote = $isNew ? " Return leg {$ret->fresh()->reference} added." : " Return leg {$ret->reference} updated too.";
            $data = $outData;
        } elseif ($ret && ($data['journey_type'] ?? null) !== 'return') {
            $tripNote = " The return leg {$ret->reference} was left as it is: cancel it on its own page if it's not needed.";
        }

        [$payNote, $refundNote, $vatNote] = $this->afterLegEdit($request, $booking, null, null, $data);

        // Saved from "Review & apply" on the customer's own edit: that request is done.
        if ($request->boolean('apply_customer_change')) {
            app(\App\Services\CustomerRequests::class)->markHandled($booking->fresh(), $request->user());
            $tripNote .= ' The customer\'s changes are applied and the alerts have stopped: send them the updated confirmation.';
        }

        foreach (array_filter([$booking, $this->returnLegOf($booking->fresh())]) as $leg) {
            $leg = $leg->fresh();
            if (! isset($fpBefore[$leg->id]) || $fpBefore[$leg->id] !== $leg->customerFacingFingerprint()) {
                $leg->markChangedForCustomer();
            }
        }

        return redirect()
            ->route('bookings.show', $booking)
            ->with('status', "Booking {$booking->reference} updated.{$tripNote}{$payNote}{$refundNote}{$vatNote} The calendar isn't changed automatically — update the Google Calendar event yourself if needed.");
    }

    /**
     * Save one leg's edit (when $data is given) and run the follow-ups: VAT
     * details, masking line, edit stamp, driver pay. Returns the status notes.
     *
     * @return array{0:string,1:string,2:string}
     */
    private function afterLegEdit(Request $request, Booking $booking, $previousFare = null, $previousVehicle = null, ?array $data = null, ?array $before = null): array
    {
        if ($data !== null) {
            $before = $this->legFingerprint($booking);
            $previousFare = $booking->fareAmount();
            $previousVehicle = $booking->vehicle_type_id;
            $this->bookings->updateFromForm($booking, $data);
        }

        // VAT invoice (the Edit form is the New booking form now): keep the company
        // details current. Switching VAT OFF moves the job to the other company, so
        // it's refused once money has been taken (the payment sits with the Ltd).
        $vatNote = '';
        if ($request->has('vat_invoice')) {
            $fresh = $booking->fresh();
            $on = $request->boolean('vat_invoice');
            $was = (bool) ($fresh->meta['vat_invoice_requested'] ?? false);
            if ($on) {
                if (! $was) {
                    $fresh->setVatInvoiceRequested(true);
                    $fresh = $fresh->fresh();
                }
                $company = trim((string) $request->input('vat_company', ''));
                $meta = $fresh->meta ?? [];
                $meta['vat_details'] = array_filter([
                    'company' => $company,
                    'vat_number' => trim((string) $request->input('vat_number', '')),
                    'address' => trim((string) $request->input('vat_address', '')),
                ], fn ($v) => $v !== '');
                if ($company !== '') {
                    $meta['booker_name'] = $company;
                }
                $fresh->forceFill(['meta' => $meta])->save();
            } elseif ($was) {
                if ($fresh->fareIsPaid() || $fresh->onlinePaidTotal() > 0) {
                    $vatNote = ' VAT invoice left ON: the customer has already paid the VAT company.';
                } else {
                    $fresh->setVatInvoiceRequested(false);
                }
            }
        }

        // Adding a contact number can make masking possible on an already-
        // allocated job — open the line now so the office can hand it out.
        // Idempotent, and a no-op for admin drivers, unmasked jobs, missing
        // numbers or when masking is off.
        $booking->refresh()->loadMissing('customer', 'driver');
        // "UPDATED" only on a leg that really changed (4 Dec 2026: editing the return
        // marked the untouched outbound UPDATED in the customer's email too).
        if ($before === null || $before !== $this->legFingerprint($booking)) {
            $this->stampEdited($booking);
        }
        if ($booking->driver && ! $booking->status->isTerminal()) {
            app(\App\Services\Telephony\TwilioProxyService::class)->openSession($booking, $booking->driver);
        }

        // A new price or vehicle (e.g. V-Class → Executive) must carry through to the
        // driver's pay, exactly as "Set price" does: the AUTO figure follows; a hand-
        // typed/cover price or pay already handed over is left alone (Nov 2026).
        $payNote = '';
        if (abs((float) $booking->fareAmount() - (float) $previousFare) > 0.009 || $booking->vehicle_type_id !== $previousVehicle) {
            $newPay = $booking->recomputeAutoDriverPay($previousFare);
            if ($newPay !== null) {
                $payNote = ' Driver income updated to £'.number_format($newPay, 2).'.';
            }
        }
        $refundNote = $booking->fresh()->overpaidAmount() > 0.009
            ? ' The customer has paid more than the new price — use "Refund difference" below.' : '';

        return [$payNote, $refundNote, $vatNote];
    }

    /**
     * Cancel a booking with a recorded reason. Uses the status engine so the
     * transition is validated, audited and side-effects fire (waiting list).
     * The calendar event is left in place — removing it from Google Calendar is
     * a deliberate manual step for the operator.
     */
    public function cancel(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'cancellation_reason' => ['required', 'string', 'max:500'],
            'cancelled_by' => ['nullable', 'in:customer,us'],
        ]);

        // "Cancel the whole trip": every live leg of the return goes together.
        $legs = $request->boolean('cancel_trip')
            ? $booking->tripBookings()->reject(fn ($b) => ! $b->is($booking) && $b->status->isTerminal())
                ->push($booking)->unique('id')->values()
            : collect([$booking]);

        foreach ($legs as $leg) {
            try {
                $this->status->transition(
                    $leg,
                    BookingStatus::Cancelled,
                    $request->user(),
                    note: 'Cancelled: '.$data['cancellation_reason'],
                );
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['cancellation_reason' => $e->getMessage()]);
            }

            $leg = $leg->fresh();
            $leg->forceFill([
                'meta' => array_merge($leg->meta ?? [], [
                    'cancellation_reason' => $data['cancellation_reason'],
                    'cancelled_at' => now()->toDateTimeString(),
                    // Sets the email's tone: 'us' apologises instead of "thanks for letting us know".
                    'cancelled_by' => $data['cancelled_by'] ?? 'customer',
                ]),
            ])->save();
        }

        $refs = $legs->map(fn ($b) => $b->reference)->implode(' and ');

        // Kept as account credit instead of a refund (2 Dec 2026).
        $creditNote = '';
        $account = app(\App\Services\Accounts\CustomerAccount::class);
        if (! $request->boolean('keep_as_credit')) {
            // Account credit that paid for these journeys goes straight back on account,
            // never "refunded to the card" (2 Dec 2026).
            $back = $account->returnCreditFromCancelled($legs->map->fresh(), $request->user());
            if ($back > 0) {
                $creditNote = ' £'.number_format($back, 2).' account credit returned to '.($booking->customer?->name ?? 'the customer').'.';
            }
        }
        if ($request->boolean('keep_as_credit')) {
            $credit = $account->creditFromCancellation($booking->fresh(), $legs->map->fresh(), $request->user());
            if ($credit > 0) {
                $creditNote = ' £'.number_format($credit, 2).' kept as account credit for '.($booking->customer?->name ?? 'the customer').'.';
            }
        }

        return redirect()
            ->route('bookings.show', $booking)
            ->with('status', "Booking {$refs} cancelled.{$creditNote} Remember to remove it from Google Calendar if it was pushed there.");
    }

    /**
     * Note when the booking was last edited / re-priced, so the booking page can
     * prompt "Email the customer the updated booking" (a manual button — nothing is
     * ever sent automatically on an edit).
     */
    /** What the customer sees of a leg: if this changes, the leg is "UPDATED". */
    private function legFingerprint(Booking $b): array
    {
        $b = $b->fresh(['stops', 'customer']) ?? $b;
        $v = $this->bookingFormValues($b);

        return array_intersect_key($v, array_flip(['pickup_at', 'pickup_address', 'destination_address', 'via_stops', 'flight_number',
            'vehicle_type_id', 'passengers', 'suitcases', 'hand_luggage', 'child_seats', 'booster_seats', 'infant_seats', 'meet_greet',
            'quoted_price', 'payment_method', 'lead_name', 'customer_name', 'customer_phone', 'customer_email', 'special_requests', 'hours']));
    }

    private function stampEdited(Booking $booking): void
    {
        $booking->forceFill(['meta' => array_merge($booking->meta ?? [], [
            'last_edited_at' => now()->toIso8601String(),
        ])])->save();
    }

    /**
     * Preview the customer cancellation email in the browser (so the office sees
     * exactly what will go out before sending it). Admin only.
     */
    public function previewCancellationEmail(Request $request, Booking $booking): \Illuminate\Http\Response
    {
        abort_unless($request->user()->isAdmin(), 403);

        return response((new \App\Mail\BookingCancellationMail($booking, $request->query('tone')))->render());
    }

    /**
     * Preview the CUSTOMER confirmation email exactly as it would be sent — the
     * same mailable, pay link and PVT/VAT routing, rendered to the screen so the
     * office can check it before sending. Read-only: nothing is sent or saved.
     */
    public function previewConfirmationEmail(Request $request, Booking $booking): \Illuminate\Http\Response
    {
        abort_unless($request->user()->isAdmin(), 403);

        $fresh = $booking->fresh();
        // The same state the booking-page Resend / "Email updated booking" buttons
        // send (paid → receipt; balance due on card → pay link; cash/account → no
        // button), so the preview is exactly what goes out. ?updated=1 previews the
        // "Booking updated" version.
        $state = \App\Services\Messaging\ConfirmationEmailState::for($fresh);

        return response((new \App\Mail\BookingConfirmationMail(
            $fresh, paid: $state['paid'], payUrl: $state['payUrl'], updated: $request->boolean('updated'),
            markLegIds: $request->boolean('mark_legs_shown') ? array_values(array_filter(array_map('intval', (array) $request->query('mark_legs', [])))) : null,
        ))->render());
    }

    /**
     * The customer confirmation as a PDF to DOWNLOAD — exactly what the email says (same
     * mailable and state as the preview), for sending by WhatsApp or printing when email
     * isn't getting through (Microsoft outage, 13 Nov 2026). Nothing is sent or saved.
     */
    public function downloadConfirmation(Request $request, Booking $booking): \Illuminate\Http\Response
    {
        abort_unless($request->user()->isAdmin(), 403);

        $fresh = $booking->fresh();
        $state = \App\Services\Messaging\ConfirmationEmailState::for($fresh);
        $html = (new \App\Mail\BookingConfirmationMail(
            $fresh, paid: $state['paid'], payUrl: $state['payUrl'], updated: $request->boolean('updated'),
        ))->render();
        // Load our own images from disk (no remote fetching inside the PDF renderer).
        $html = str_replace(rtrim(url('/'), '/').'/images/', public_path('images').'/', $html);

        $options = new \Dompdf\Options;
        $options->set('isRemoteEnabled', false);
        $options->set('chroot', public_path());
        $pdf = new \Dompdf\Dompdf($options);
        $pdf->setPaper('A4');
        $pdf->loadHtml($html);
        $pdf->render();

        $ref = $fresh->external_reference ?: $fresh->reference;

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="CET-booking-'.preg_replace('/[^A-Za-z0-9-]/', '', (string) $ref).'.pdf"',
        ]);
    }

    /**
     * Preview the confirmation email from the create form BEFORE the booking is
     * saved — built from the details entered so far, so the office can check the
     * email before confirming (and before anything is sent to the customer).
     * Lenient (no full validation) and read-only: nothing is created or sent.
     */
    /**
     * Resend the CUSTOMER their booking confirmation on demand (office action from the
     * payment history). Sends the PAID receipt + invoice when the fare is paid,
     * otherwise the "complete payment" confirmation with the pay link — matching the
     * preview. A deliberate resend, so the once-only guards don't block it; but it
     * never emails an imported ETO/calendar customer, needs a customer email, and won't
     * send a "confirmation" for a cancelled/no-show booking.
     */
    public function resendConfirmationEmail(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        if (blank($booking->customer?->email)) {
            return back()->with('error', 'No customer email on file to send to.')->with('scroll', 'transactions');
        }
        if (in_array($booking->source_system, ['eto', 'calendar'], true)) {
            return back()->with('error', 'This is an imported booking — imported customers are never emailed.')->with('scroll', 'transactions');
        }
        if ($booking->status->isTerminal()) {
            return back()->with('error', 'This booking is '.$booking->status->value.' — use the cancellation email instead.')->with('scroll', 'transactions');
        }

        $fresh = $booking->fresh();
        $paid = $fresh->fareIsPaid();
        $payUrl = $paid ? null : $this->customerPayLink($fresh);

        try {
            \Illuminate\Support\Facades\Mail::to($fresh->customer->email)
                ->send(new \App\Mail\BookingConfirmationMail($fresh, paid: $paid, payUrl: $payUrl));
        } catch (\Throwable $e) {
            \App\Support\MailFailure::report('resend booking confirmation', $e, $fresh);

            return back()->with('error', 'Could not send the confirmation — '.$e->getMessage())->with('scroll', 'transactions');
        }

        return back()
            ->with('status', ($paid ? 'Paid confirmation' : 'Booking confirmation').' re-sent to '.$fresh->customer->email.'.')
            ->with('scroll', 'transactions');
    }

    /** Does an address read like an airport? (meet & greet only applies to airport pickups). */
    private function looksLikeAirport(?string $address): bool
    {
        // The shared matcher — the old local regex matched bare "doncaster", "luton",
        // "east midlands" and "terminal", so a Doncaster home pickup previewed meet &
        // greet on the email.
        return \App\Support\AirportMatcher::isAirport($address);
    }

    public function previewNewConfirmationEmail(Request $request): \Illuminate\Http\Response
    {
        abort_unless($request->user()?->isAdmin(), 403);

        try {
            $customer = new \App\Models\Customer([
                'name' => trim((string) $request->input('customer_name')) ?: 'Customer',
                'email' => trim((string) $request->input('customer_email')) ?: null,
                'phone' => \App\Support\Phone::normalise($request->input('customer_phone'), $request->input('customer_phone_country', 'GB')),
            ]);

            $needsInvoice = $request->boolean('vat_invoice');
            $price = $request->filled('quoted_price') ? round((float) $request->input('quoted_price'), 2) : null;
            // A return previews as the ONE combined email it sends: each leg carries
            // its own fare (the form's per-leg figures, else an even split of the
            // total, mirroring how the booking itself splits the fare).
            $isReturn = $request->input('journey_type') === 'return';
            $totalPrice = $price;
            $returnPrice = null;
            if ($isReturn) {
                if ($request->filled('leg_price_out')) {
                    $price = round((float) $request->input('leg_price_out'), 2);
                    $returnPrice = $request->filled('leg_price_return')
                        ? round((float) $request->input('leg_price_return'), 2)
                        : ($totalPrice !== null ? round($totalPrice - $price, 2) : null);
                } elseif ($price !== null) {
                    $price = round($totalPrice / 2, 2);
                    $returnPrice = round($totalPrice - $price, 2);
                }
                // A custom total the legs don't add up to → keep the legs' ratio.
                if ($totalPrice !== null && $price !== null && $returnPrice !== null && abs(($price + $returnPrice) - $totalPrice) > 0.009 && ($price + $returnPrice) > 0) {
                    $o = round($totalPrice * ($price / ($price + $returnPrice)), 2);
                    [$price, $returnPrice] = [$o, round($totalPrice - $o, 2)];
                }
            }

            $booking = new Booking([
                'reference' => $isReturn ? 'CET-PREVIEWA' : 'CET-PREVIEW',
                'is_return_leg' => false,
                'journey_type' => $request->input('journey_type', 'one_way'),
                'pickup_at' => $request->filled('pickup_at')
                    ? \Illuminate\Support\Carbon::parse($request->input('pickup_at'), config('app.timezone'))
                    : now(),
                'pickup_address' => $request->input('pickup_address'),
                'destination_address' => $request->input('destination_address'),
                'passengers' => (int) $request->input('passengers', 1),
                'flight_number' => $request->input('flight_number'),
                'quoted_price' => $price,
                'special_requests' => $request->input('special_requests'),
                'payment_method' => $needsInvoice ? 'card' : $request->input('payment_method', 'card'),
            ]);
            $meta = [
                'billing_entity' => $needsInvoice ? 'transfers' : 'chauffeurs',
                // So the preview shows luggage + seats exactly like the real email.
                'suitcases' => (int) $request->input('suitcases', 0),
                'hand_luggage' => (int) $request->input('hand_luggage', 0),
            ];
            // "Vehicles: 2" → the preview says "2 × V Class", like the real email.
            if (($vc = (int) $request->input('vehicle_count', 1)) > 1) {
                $meta['vehicle_count'] = min($vc, 5);
            }
            foreach (['child_seats', 'booster_seats', 'infant_seats'] as $seatKey) {
                if ((int) $request->input($seatKey, 0) > 0) {
                    $meta[$seatKey] = (int) $request->input($seatKey);
                }
            }
            if ($needsInvoice) {
                $meta['vat_invoice_requested'] = true;
            }
            // Booking for someone else: the preview names the lead passenger and the
            // booker exactly like the saved booking (14 Dec 2026: "Bob Feeser" was typed
            // but the preview left him out).
            $leadTyped = trim((string) $request->input('lead_name', ''));
            $bookerTyped = trim((string) $request->input('customer_name', ''));
            if ($leadTyped !== '' && mb_strtolower($leadTyped) !== mb_strtolower($bookerTyped)) {
                $meta['lead_name'] = $leadTyped;
                if ($bookerTyped !== '') {
                    $meta['booked_by'] = $bookerTyped;
                }
            }
            // Meet & greet is an ARRIVALS thing: only when the PICKUP is the airport,
            // never a drop-off/departure (mirrors the fixed form rule).
            if ($request->boolean('meet_greet') && $this->looksLikeAirport($request->input('pickup_address'))) {
                $meta['meet_greet'] = true;
            }
            if ($request->filled('flight_landing_at')) {
                $meta['flight_landing_at'] = $request->input('flight_landing_at');
            }
            $booking->meta = $meta;
            // A dummy tip token so the email's tip link never calls tipToken(), which
            // would try to SAVE this unsaved preview booking (and throw). Preview only.
            $booking->tip_token = 'PREVIEW';
            $booking->setRelation('customer', $customer);
            $booking->setRelation('payments', collect()); // no DB query on an unsaved booking
            if ($request->filled('vehicle_type_id')) {
                $booking->setRelation('vehicleType', \App\Models\VehicleType::find($request->integer('vehicle_type_id')));
            }

            // A placeholder link so the "Pay now" button appears exactly as it will
            // (the real signed link is minted once the booking is saved).
            $payUrl = ($price && $price > 0 && ($request->input('payment_method', 'card') === 'card' || $needsInvoice || $request->input('journey_type') === 'return'))
                ? '#preview-only'
                : null;

            // The return leg, built the same way the booking will be saved: its own
            // addresses (default the reverse), time, vehicle, flight and price.
            $legs = null;
            if ($isReturn) {
                $retPickup = trim((string) $request->input('return_pickup_address')) ?: $request->input('destination_address');
                $ret = new Booking([
                    'reference' => 'CET-PREVIEWB',
                    'journey_type' => 'return',
                    'is_return_leg' => true,
                    // Never copy the outbound time: a blank return time previews as "not set"
                    // (11 Nov 2026: a preview showed the return at 09:30, same as the outbound).
                    'pickup_at' => $request->filled('return_pickup_at')
                        ? \Illuminate\Support\Carbon::parse($request->input('return_pickup_at'), config('app.timezone'))
                        : null,
                    'pickup_address' => $retPickup,
                    'destination_address' => trim((string) $request->input('return_destination_address')) ?: $request->input('pickup_address'),
                    'passengers' => $request->filled('return_passengers') ? (int) $request->input('return_passengers') : $booking->passengers,
                    'flight_number' => trim((string) $request->input('return_flight_number'))
                        ?: (\App\Support\AirportMatcher::isAirport($retPickup) ? $request->input('flight_number') : null),
                    'quoted_price' => $returnPrice,
                    'payment_method' => $booking->payment_method?->value ?? 'card',
                ]);
                $retMeta = array_diff_key($meta, array_flip(['meet_greet', 'flight_landing_at']));
                foreach (['suitcases', 'hand_luggage'] as $lk) {
                    if ($request->filled('return_'.$lk)) {
                        $retMeta[$lk] = (int) $request->input('return_'.$lk);
                    }
                }
                if ($request->boolean('meet_greet') && \App\Support\AirportMatcher::isAirport($retPickup)) {
                    $retMeta['meet_greet'] = true;
                }
                $ret->meta = $retMeta;
                $ret->tip_token = 'PREVIEW';
                $ret->setRelation('customer', $customer);
                $ret->setRelation('payments', collect());
                $retVehicle = $request->filled('return_vehicle_type_id')
                    ? \App\Models\VehicleType::find($request->integer('return_vehicle_type_id'))
                    : ($booking->relationLoaded('vehicleType') ? $booking->vehicleType : null);
                $ret->setRelation('vehicleType', $retVehicle);
                $legs = collect([$booking, $ret]);
            }

            return response((new \App\Mail\BookingConfirmationMail($booking, paid: false, payUrl: $payUrl, previewLegs: $legs))->render());
        } catch (\Throwable $e) {
            \App\Support\MailFailure::report('confirmation email preview', $e);

            return response('<div style="font-family:system-ui,sans-serif;padding:28px;max-width:560px;margin:0 auto">'
                .'<h2 style="margin:0 0 8px">Preview not ready yet</h2>'
                .'<p style="color:#555">Fill in the pickup, drop-off, date/time, vehicle and price, then tap <b>Preview email</b> again.</p>'
                .'</div>');
        }
    }

    /**
     * Send the cancellation email to the customer — manual (the office previews it
     * first), never automatic. Confirms the cancellation and the refund.
     */
    public function sendCancellationEmail(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $email = $booking->customer?->email;
        if (! $email) {
            return back()->with('error', 'No customer email on file — can’t send the cancellation email.');
        }

        $mail = new \App\Mail\BookingCancellationMail($booking, $request->input('tone'));
        $covered = $mail->legs()['cancelled'];
        try {
            \Illuminate\Support\Facades\Mail::to($email)->send($mail);
        } catch (\Throwable $e) {
            \App\Support\MailFailure::report('cancellation email', $e, $booking);

            return back()->with('error', 'Could not send the cancellation email — please try again.');
        }

        // One email covers every cancelled leg of the trip — mark each, so the
        // other leg's page doesn't offer to send a second one.
        $sentAt = now()->toIso8601String();
        foreach ($covered as $leg) {
            $leg = $leg->fresh();
            $leg->forceFill(['meta' => array_merge($leg->meta ?? [], [
                'cancellation_email_sent' => $sentAt,
                'cancelled_by' => $mail->tone,
            ])])->save();
        }

        return back()->with('status', 'Cancellation email sent to '.$email.'.');
    }

    /**
     * Postpone a booking for a reschedule — the common "the customer's flight was
     * cancelled, they'll rebook once they have new details" case. NOT a
     * cancellation: the record and any payment are HELD against the booking,
     * ready to carry over to the new date. Under the hood it parks the job in the
     * Cancelled lifecycle state (so it drops off every live list, its reminders
     * are cleared and the masked line is closed — the right behaviour for a job
     * that isn't running) but flags meta['postponed'] so the office sees
     * "Postponed — awaiting reschedule", not "Cancelled". The calendar is never
     * touched automatically. Reschedule brings it back (see reschedule()).
     */
    public function postpone(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'postpone_reason' => ['nullable', 'string', 'max:500'],
        ]);
        $reason = ($data['postpone_reason'] ?? null) ?: 'Postponed — awaiting new details';

        try {
            $this->status->transition(
                $booking,
                BookingStatus::Cancelled,
                $request->user(),
                note: 'Postponed for reschedule: '.$reason,
            );
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['postpone_reason' => $e->getMessage()]);
        }

        // Free the driver so it leaves their list (it re-allocates on reschedule),
        // and flag the park so it reads as Postponed, not Cancelled. Payment and
        // fare are left exactly as they are — the money is held, not refunded.
        $booking->forceFill([
            'driver_id' => null,
            'meta' => array_merge($booking->meta ?? [], [
                'postponed' => true,
                'postponed_at' => now()->toDateTimeString(),
                'postpone_reason' => $reason,
                'postponed_from_pickup_at' => optional($booking->pickup_at)->toDateTimeString(),
                // This is not a real cancellation — don't leave a cancel reason on it.
                'cancellation_reason' => null,
                'cancelled_at' => null,
            ]),
        ])->save();

        return redirect()
            ->route('bookings.show', $booking)
            ->with('status', "Booking {$booking->reference} postponed. The payment is held against it — reschedule it below once the customer has their new details. Remove the Google Calendar event by hand if it was pushed there.");
    }

    /**
     * Reschedule a postponed (or otherwise closed) booking onto a new date/time,
     * carrying the existing payment over — no new charge. Brings the job back into
     * the live flow as Pending so it re-enters allocation. The calendar is never
     * changed automatically; the operator adds the new event by hand.
     */
    public function reschedule(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'pickup_at' => ['required', 'date'],
            'flight_number' => ['nullable', 'string', 'max:32'],
        ]);

        // Pickup times are UK-local wall time (never UTC) — parse in the app tz.
        $newPickup = Carbon::createFromFormat('Y-m-d\TH:i', $data['pickup_at'], config('app.timezone'))
            ?: Carbon::parse($data['pickup_at'], config('app.timezone'));
        $previous = optional($booking->pickup_at)->toDateTimeString();

        $booking->forceFill([
            'pickup_at' => $newPickup,
            'flight_number' => $data['flight_number'] ?? $booking->flight_number,
            'meta' => array_merge($booking->meta ?? [], [
                'postponed' => false,
                'postpone_reason' => null,
                'rescheduled_at' => now()->toDateTimeString(),
                'rescheduled_from' => $previous,
            ]),
        ])->save();

        // Carry the money over untouched and put it back into the live flow.
        if ($booking->status->isTerminal()) {
            $this->status->forceTransition(
                $booking,
                BookingStatus::Pending,
                $request->user(),
                note: 'Rescheduled to '.$newPickup->format('D d M Y, H:i'),
            );
        }

        return redirect()
            ->route('bookings.show', $booking)
            ->with('status', "Booking {$booking->reference} rescheduled to {$newPickup->format('D d M, H:i')}. The payment carried over — no new charge. Add it to Google Calendar yourself; the calendar is never changed automatically.");
    }

    /**
     * Clear a booking's ETO-audit flag — the office has checked it and it's fine
     * (or already dealt with). Removes meta['audit_issues'] so it drops off the
     * booking and the Needs-attention list. The office can do anything here.
     */
    public function clearAudit(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $booking->forceFill([
            'meta' => array_merge($booking->meta ?? [], [
                'audit_issues' => [],
                'audit_cleared_at' => now()->toDateTimeString(),
            ]),
        ])->save();

        return redirect()->route('bookings.show', $booking)
            ->with('status', "Audit flag cleared on {$booking->reference}.");
    }

    /**
     * "This isn't a return" — unlink two bookings ETO's a/b suffix wrongly paired
     * as outbound/return (two independent bookings on the same journey). Clears the
     * false "Return" label and the link on both legs. Both bookings stay — only the
     * wrong pairing is removed.
     */
    public function unlinkReturn(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $booking->unlinkReturnPair();

        return redirect()->route('bookings.show', $booking)
            ->with('status', "Unlinked {$booking->reference} — it's no longer treated as a return. Both bookings stay as separate jobs.");
    }

    /**
     * Live search for the "match as return pair" picker — browse/search existing
     * bookings to pair this one with. Excludes this booking, cancelled jobs and
     * anything already in a return pair; the same customer's other bookings are
     * surfaced first (the usual case). Returns JSON.
     */
    public function matchReturnSearch(Request $request, Booking $booking): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $q = trim((string) $request->query('q', ''));

        $matches = Booking::query()
            ->where('id', '!=', $booking->id)
            ->where('status', '!=', BookingStatus::Cancelled->value)
            ->whereNull('linked_booking_id')     // not already paired
            ->where('is_return_leg', false)      // not already someone's return
            ->when(mb_strlen($q) >= 2, function ($query) use ($q) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
                $query->where(function ($inner) use ($like) {
                    $inner->where('reference', 'like', $like)
                        ->orWhere('external_reference', 'like', $like)
                        ->orWhere('pickup_address', 'like', $like)
                        ->orWhere('destination_address', 'like', $like)
                        ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like));
                });
            })
            ->with(['customer', 'vehicleType'])
            // Same customer first, then most recent — the return is almost always
            // the same customer as the outbound.
            ->orderByRaw('CASE WHEN customer_id = ? THEN 0 ELSE 1 END', [$booking->customer_id ?? 0])
            ->orderByDesc('pickup_at')
            ->limit(20)
            ->get();

        $results = $matches->map(fn (Booking $b) => [
            'reference' => $b->reference,
            'name' => $b->displayName(),
            'when' => $b->pickup_at?->format('D d M Y, H:i'),
            'journey' => trim(($b->displayPickupAddress() ?? '').' → '.($b->displayDropoffAddress() ?? ''), ' →'),
            'operator' => ($b->customer_id && $booking->customer_id && $b->customer_id === $booking->customer_id) ? 'same customer' : null,
            'fare' => $b->fareGross() !== null ? '£'.number_format((float) $b->fareGross(), 2) : null,
        ])->values();

        return response()->json(['results' => $results]);
    }

    /**
     * Match this booking to an EXISTING booking as an outbound + return pair (by
     * reference), so the cash combines on the outbound leg. For when the two legs
     * came in as separate bookings.
     */
    public function matchReturn(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        if ($booking->linked_booking_id) {
            return back()->with('error', 'This booking is already part of a return pair — unlink it first.');
        }

        $data = $request->validate(['reference' => ['required', 'string', 'max:64']]);
        $ref = trim($data['reference']);

        $other = Booking::where('reference', $ref)->orWhere('external_reference', $ref)->first();
        if (! $other) {
            return back()->with('error', "No booking found with reference “{$ref}”.");
        }
        if ($other->is($booking)) {
            return back()->with('error', "That's this same booking — enter the OTHER leg's reference.");
        }
        if ($other->linked_booking_id) {
            return back()->with('error', "{$other->reference} is already part of a return pair — unlink it first.");
        }

        $booking->linkAsReturnPair($other);
        // The return follows the outbound: luggage, passengers, names, vehicle and driver.
        $pair = collect([$booking->fresh(), $other->fresh()]);
        $ret = $pair->firstWhere('is_return_leg', true);
        $out = $pair->firstWhere('is_return_leg', false);
        if ($ret && $out) {
            $ret->syncReturnFromOutbound($out);
        }

        return redirect()->route('bookings.show', $booking)
            ->with('status', "Matched {$booking->reference} and {$other->reference} as an outbound + return pair — the cash now combines on the outbound leg.");
    }

    /**
     * Create the return leg of an existing one-way booking in one tap: a new
     * booking with pickup and drop-off swapped, the same customer / vehicle /
     * passengers / payment, linked to the original both ways. It's left Pending
     * and unpriced for the office to price and allocate — nothing is pushed to the
     * calendar automatically. Does nothing if the booking is already a leg of a pair.
     */
    public function createReturnLeg(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        if ($booking->linked_booking_id || $booking->is_return_leg) {
            return redirect()->route('bookings.show', $booking)
                ->with('status', 'This booking is already part of a return pair.');
        }

        $data = $request->validate([
            'return_pickup_at' => ['required', 'date', 'after:now'],
            'flight_number' => ['nullable', 'string', 'max:32'],
        ]);

        // UK-local wall time — never shifted by a timezone conversion.
        $when = Carbon::createFromFormat('Y-m-d\TH:i', $data['return_pickup_at'], config('app.timezone'))
            ?: Carbon::parse($data['return_pickup_at'], config('app.timezone'));

        $return = $this->makeReturnLeg($booking, $when, $data['flight_number'] ?? null);
        // Same driver as the outbound (rotation: inherits, never advances).
        $return->fresh()->syncReturnFromOutbound($booking->fresh());
        $return = $return->fresh();

        return redirect()->route('bookings.show', $return)
            ->with('status', "Return leg {$return->reference} created — pickup and drop-off swapped, same luggage, passengers".($return->driver_id ? ' and driver' : '').". Set its price, then add it to Google Calendar yourself (nothing is pushed automatically).");
    }

    /** A return leg for a one-way booking: ends swapped, unpriced, unallocated, linked. */
    private function makeReturnLeg(Booking $booking, Carbon $when, ?string $flight): Booking
    {
        return \Illuminate\Support\Facades\DB::transaction(function () use ($booking, $when, $flight) {
            $leg = $booking->replicate(['reference', 'external_reference', 'status', 'driver_id', 'vehicle_id', 'affected_rotation', 'linked_booking_id', 'quoted_price', 'final_price',
                'driver_link_token', 'tip_token']);
            // Every *_token column is UNIQUE per booking (driver link, tip link…): a copy
            // must never carry one (10 Dec 2026: the return of CET-65F12A crashed on save
            // with a duplicate driver_link_token). The new leg gets its own when needed.
            foreach (array_keys($leg->getAttributes()) as $col) {
                if (str_ends_with($col, '_token')) {
                    $leg->setAttribute($col, null);
                }
            }
            // Match the outbound's reference so the pair reads as one trip: an …A
            // outbound gets the same reference ending B; an older reference without
            // the A gets "-R". Falls back to a fresh one only if that's taken.
            $base = (string) $booking->reference;
            $paired = preg_match('/A$/', $base) ? substr($base, 0, -1).'B' : $base.'-R';
            $leg->reference = Booking::where('reference', $paired)->exists() ? Booking::generateReference() : $paired;
            // The return leg is operator-created — it must NOT reuse the outbound's
            // external reference (that pair is unique per source_system and would
            // throw a duplicate-key error, and confuse the ETO re-ingest).
            $leg->external_reference = null;
            $leg->status = BookingStatus::Pending;
            // A new return hasn't been paid for — never inherit the outbound's "paid".
            $leg->payment_status = 'pending';
            $leg->driver_id = null;
            $leg->is_return_leg = true;
            // Swap the ends for the return.
            $leg->pickup_address = $booking->destination_address;
            $leg->pickup_postcode = $booking->destination_postcode;
            $leg->destination_address = $booking->pickup_address;
            $leg->destination_postcode = $booking->pickup_postcode;
            $leg->pickup_at = $when;
            $leg->flight_number = $flight;
            // The return is priced and paid separately by the office.
            $leg->quoted_price = null;
            $leg->final_price = null;

            // Drop per-leg meta that must not carry across (geocode, audit flags,
            // payroll, any discount/voucher, postpone/reschedule marks, overrides).
            $meta = $booking->meta ?? [];
            foreach (['geo', 'audit_issues', 'payroll', 'discount', 'voucher_code', 'contact_override',
                'rescheduled_from', 'rescheduled_at', 'postponed', 'postpone_reason', 'postponed_at',
                'postponed_from_pickup_at', 'cancellation_reason', 'cancelled_at', 'status_locked_at', 'status_locked_to',
                // Arrival-only details and email stamps belong to the outbound.
                'flight_landing_at', 'customer_email_sent', 'paid_email_sent', 'paid_email_for', 'office_email_new_sent',
                'office_email_paid_sent', 'office_email_paid_for', 'square_payment', 'pay_link', 'email_log', 'last_edited_at',
                // A return made from a FINISHED job (directors, 10 Dec 2026) must not inherit that
                // job's run: progress, waiting, driver links/acks, money and settlement marks.
                'stop_events', 'stops_reached', 'waiting', 'waiting_time', 'driver_details', 'driver_link_token',
                'driver_link_aliases', 'driver_link_unbranded', 'tip_token', 'extra_drivers', 'lead_car_passengers', 'lead_car_luggage',
                'child_seats_collected', 'cash_ack', 'at_risk_ack', 'driver_notes_ack', 'driver_locked', 'driver_tag',
                'fare_settled', 'confirmed_paid_at', 'payment_text', 'money_emoji', 'total_amount', 'payment_edited_at',
                'payment_alert_for', 'deposit', 'vat_paid', 'credit', 'credit_amount', 'kept_as_credit', 'credit_returned',
                'refunds', 'charge', 'cancellation', 'cancelled_by', 'cancellation_email_sent', 'cover_paid',
                'cover_payment_link', 'customer_cash_tip_noted', 'enroute', 'getting_ready', 'seen_at', 'location_request_at',
                'proxy_active_phone', 'lead_time_effective', 'matched_return', 'merged_references', 'not_duplicate_refs',
                'calendar_unverified', 'calendar_scan_attempted_at', 'online_seed', 'sent_via', 'eto_vehicle_reg',
                'eto_cancel_ignored_at', 'possible_duplicate_of', 'passed_through', 'possible_spam'] as $k) {
                unset($meta[$k]);
            }
            if (! \App\Support\AirportMatcher::isAirport($leg->pickup_address)) {
                // Both keys: ETO/Outlook imports store meet_and_greet, the forms meet_greet.
                unset($meta['meet_greet'], $meta['meet_and_greet'], $meta['meeting_board'], $meta['meeting_point']);
            }
            // The outbound's "Arrival (Meet & Greet)" label must not head the return's
            // calendar description — re-derive it from the return's own ends.
            if (isset($meta['journey_label'])) {
                $meta['journey_label'] = \App\Support\AirportMatcher::isAirport($leg->pickup_address) ? 'Arrival'
                    : (\App\Support\AirportMatcher::isAirport($leg->destination_address) ? 'Departure' : 'Transfer');
            }
            $leg->meta = $meta ?: null;
            $leg->save();

            // Link both ways so the pair is recognised.
            $leg->forceFill(['linked_booking_id' => $booking->id])->save();
            $booking->forceFill(['linked_booking_id' => $leg->id])->save();

            return $leg;
        });
    }

    /**
     * Delete a booking (admin). Soft-deletes so it vanishes from every list but is
     * still recoverable, and — per the safety rules — it does NOT touch the Google
     * Calendar event (the operator removes that by hand). A return trip's linked leg
     * is removed too, since it's one journey.
     */
    public function destroy(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $ref = $booking->reference;
        $linked = $booking->linkedBooking; // the other leg of a return, if any

        \Illuminate\Support\Facades\DB::transaction(function () use ($booking, $linked) {
            $linked?->delete();
            $booking->delete();
        });

        return redirect()
            ->route('bookings.index')
            ->with('status', "Booking {$ref}".($linked ? ' (and its return leg)' : '')
                ." deleted. It's removed from the Command Centre and recoverable if needed. "
                .'If it was on Google Calendar, remove that event by hand — the calendar is never touched automatically.');
    }

    /** Bulk action on several bookings from the list (currently: delete). */
    public function bulk(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'action' => ['required', 'in:delete'],
            'ids' => ['required', 'string'],
        ]);

        $ids = collect(explode(',', $data['ids']))
            ->map(fn ($id) => (int) trim($id))->filter()->unique()->values();

        $count = 0;
        \Illuminate\Support\Facades\DB::transaction(function () use ($ids, &$count) {
            foreach (Booking::whereIn('id', $ids)->get() as $booking) {
                Booking::withTrashed()->find($booking->linked_booking_id)?->delete();
                $booking->delete();
                $count++;
            }
        });

        return back()->with('status', "{$count} booking(s) deleted — they're in the Trash and recoverable. Google Calendar is untouched.");
    }

    /** The trash: recently deleted bookings an admin can restore or purge. */
    public function trash(Request $request): View
    {
        abort_unless($request->user()->isAdmin(), 403);

        $bookings = Booking::onlyTrashed()
            ->with(['customer', 'vehicleType'])
            ->orderByDesc('deleted_at')
            ->paginate(40);

        return view('bookings.trash', compact('bookings'));
    }

    /** Restore a deleted booking (and its return leg). */
    public function restore(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $linked = Booking::withTrashed()->find($booking->linked_booking_id);
        $booking->restore();
        $linked?->restore();

        return redirect()->route('bookings.show', $booking)
            ->with('status', "Booking {$booking->reference} restored.");
    }

    /** Permanently delete a booking from the trash — cannot be undone. */
    public function forceDestroy(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $ref = $booking->reference;
        $linked = Booking::withTrashed()->find($booking->linked_booking_id);
        \Illuminate\Support\Facades\DB::transaction(function () use ($booking, $linked) {
            $linked?->forceDelete();
            $booking->forceDelete();
        });

        return redirect()->route('bookings.trash')
            ->with('status', "Booking {$ref} permanently deleted. The Google Calendar event, if any, is untouched.");
    }

    /**
     * Merge a duplicate booking into this one. $booking is the copy we KEEP;
     * the duplicate is folded in (driver, tips, calendar link, any blank fields,
     * merged meta) and then removed — a "replace", not a bare delete. Only allowed
     * when the two are genuinely the same journey (same pickup minute + customer),
     * so a bad request can't merge two unrelated bookings. Calendar untouched.
     */
    public function merge(Request $request, Booking $booking, \App\Services\Bookings\BookingMerger $merger): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate(['dupe_id' => ['required', 'integer']]);

        $dupe = Booking::findOrFail($data['dupe_id']);
        if ($dupe->id === $booking->id) {
            throw ValidationException::withMessages(['dupe_id' => 'A booking cannot be merged into itself.']);
        }

        // Only merge a booking the page actually flagged as a same-journey twin,
        // so a stray request can never fold two unrelated jobs together.
        if (! $booking->duplicateCandidates()->contains('id', $dupe->id)) {
            throw ValidationException::withMessages([
                'dupe_id' => 'These bookings are not the same journey, so they were not merged.',
            ]);
        }

        $mergedRef = $dupe->external_reference ?: $dupe->reference;
        $merger->mergeAndDelete($booking, $dupe);

        return redirect()
            ->route('bookings.show', $booking)
            ->with('status', "Merged {$mergedRef} into this booking — one record now. Google Calendar was not touched.");
    }

    /**
     * Add an EXTRA driver/car to a multi-car job (e.g. a 3-car wedding). Each
     * gets its own shareable link and its own per-car status.
     */
    public function addExtraDriver(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'reg' => ['nullable', 'string', 'max:20'],
            'car' => ['nullable', 'string', 'max:80'],
            'passengers' => ['nullable', 'integer', 'min:0', 'max:60'],
            'suitcases' => ['nullable', 'integer', 'min:0', 'max:60'],
            'hand' => ['nullable', 'integer', 'min:0', 'max:60'],
        ]);

        $booking->addExtraDriver($data);

        return redirect()->to(route("bookings.show", $booking)."#extra-cars")->with('status', "Added {$data['name']} as another car — copy their link below to send it.");
    }

    /**
     * Set how many passengers ride in one car (shown on that car's link). The
     * lead car uses the token "lead"; extra cars use their own token.
     */
    public function setExtraDriverPassengers(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'token' => ['required', 'string'],
            'passengers' => ['nullable', 'integer', 'min:0', 'max:60'],
            'suitcases' => ['nullable', 'integer', 'min:0', 'max:60'],
            'hand' => ['nullable', 'integer', 'min:0', 'max:60'],
        ]);
        $n = $data['passengers'] ?? null;
        // Luggage is only touched when the form sent the luggage boxes.
        $withLuggage = $request->has('suitcases') || $request->has('hand');
        $s = isset($data['suitcases']) ? (int) $data['suitcases'] : null;
        $h = isset($data['hand']) ? (int) $data['hand'] : null;
        if ($withLuggage && ($s !== null || $h !== null)) {
            $s ??= 0;
            $h ??= 0;
        }

        if ($data['token'] === 'lead') {
            $booking->setLeadCarPassengers($n);
            if ($withLuggage) {
                $booking->setLeadCarLuggage($s, $h);
            }

            return redirect()->to(route("bookings.show", $booking)."#lead-car")->with('status', 'Lead car updated.');
        }

        $car = $booking->extraDriver($data['token']);
        abort_if($car === null, 404);

        $booking->setExtraDriverPassengers($data['token'], $n);
        if ($withLuggage) {
            $booking->setExtraDriverLuggage($data['token'], $s, $h);
        }

        return redirect()->to(route("bookings.show", $booking)."#extra-cars")->with('status', 'Car updated.');
    }

    /**
     * Copy this job's extra cars onto ANOTHER booking the operator picks (usually
     * the return leg). Defaults to the linked leg when no target is chosen.
     */
    public function copyExtraDrivers(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'target_booking_id' => ['nullable', 'integer', 'exists:bookings,id'],
        ]);

        $target = ! empty($data['target_booking_id'])
            ? Booking::find($data['target_booking_id'])
            : $booking->linkedBooking;

        if (! $target) {
            return redirect()->to(route("bookings.show", $booking)."#extra-cars")->with('status', 'Pick which booking to match the cars to.');
        }
        if ($target->is($booking)) {
            return redirect()->to(route("bookings.show", $booking)."#extra-cars")->with('status', "That's this same booking — pick the other leg.");
        }

        $added = $booking->copyExtraDriversTo($target);

        return redirect()->to(route("bookings.show", $booking)."#extra-cars")->with('status', $added > 0
            ? "Matched {$added} car(s) onto {$target->reference} — each has its own link to send."
            : "{$target->reference} already has these cars.");
    }

    /** Remove an extra car from a multi-car job. */
    public function removeExtraDriver(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate(['token' => ['required', 'string']]);
        $booking->removeExtraDriver($data['token']);

        return redirect()->to(route("bookings.show", $booking)."#extra-cars")->with('status', 'Removed that car from the job.');
    }

    /** Set pay / record a payment for ONE extra car — paid separately per car. */
    public function extraDriverPayroll(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'token' => ['required', 'string'],
            'action' => ['required', 'in:set,record'],
            'amount' => ['required', 'numeric', 'min:0', 'max:100000'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        $car = $booking->extraDriver($data['token']);
        abort_if($car === null, 404);

        $amount = round((float) $data['amount'], 2);
        if ($data['action'] === 'set') {
            $booking->setExtraDriverPay($data['token'], $amount);
            $status = "Pay for {$car['name']} set to £".number_format($amount, 2).'.';
        } else {
            $booking->recordExtraDriverPayment($data['token'], $amount, $request->user()->name, $data['note'] ?? null);
            $status = '£'.number_format($amount, 2)." recorded as paid to {$car['name']}.";
        }

        return redirect()->to(route("bookings.show", $booking)."#extra-cars")->with('status', $status);
    }

    /**
     * Mark a flagged pair as NOT a duplicate — two genuinely separate jobs that
     * just share a pickup time (e.g. two customers booked for the same minute).
     * Recorded on BOTH bookings so neither flags the other again, and keyed by
     * reference so it survives a re-import.
     */
    public function keepSeparate(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate(['dupe_id' => ['required', 'integer']]);
        $other = Booking::findOrFail($data['dupe_id']);
        if ($other->id === $booking->id) {
            throw ValidationException::withMessages(['dupe_id' => 'A booking cannot be separated from itself.']);
        }

        $booking->markNotDuplicateOf($other);
        $other->markNotDuplicateOf($booking);

        $ref = $other->external_reference ?: $other->reference;

        return redirect()
            ->route('bookings.show', $booking)
            ->with('status', "Marked {$ref} as a separate booking — these two won't be flagged as duplicates again.");
    }

    /**
     * Record (or clear) a cancellation charge on a cancelled/no-show booking:
     * the fee kept from the customer and the driver's share. Keeps the job on
     * payroll (driver's cut) and in revenue (the fee) instead of vanishing.
     */
    public function setCancellationCharge(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        if ($request->boolean('clear')) {
            $booking->clearCancellationCharge();

            return back()->with('status', 'Cancellation charge removed — original fare restored.');
        }

        if ($request->boolean('clear_refund')) {
            $booking->clearCancellationRefund();

            return back()->with('status', 'Refund record removed.');
        }

        $data = $request->validate([
            'fee' => ['required', 'numeric', 'min:0', 'max:100000'],
            'driver_pay' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'refund' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'refund_reason' => ['nullable', 'string', 'max:300'],
        ]);

        $driverPay = ($data['driver_pay'] ?? null) !== null && $data['driver_pay'] !== ''
            ? (float) $data['driver_pay'] : null;

        // Record the refund FIRST: a full refund sets the charge to £0, which zeroes
        // the fare — and for a job paid without a ledger row the "paid" figure is
        // derived from that fare, so it must be read before the charge is applied.
        $refund = ($data['refund'] ?? null) !== null && $data['refund'] !== ''
            ? (float) $data['refund'] : null;
        if ($refund !== null && $refund > 0.001) {
            $booking->setCancellationRefund($refund, $data['refund_reason'] ?? null, $request->user());
        } else {
            $booking->clearCancellationRefund();
        }

        $booking->setCancellationCharge((float) $data['fee'], $driverPay, $request->user());

        $msg = 'Cancellation saved — £'.number_format((float) $data['fee'], 2).' kept';
        if ($driverPay !== null) {
            $msg .= ', £'.number_format($driverPay, 2).' to '.$booking->payrollDriverName();
        }
        $msg .= '.';
        if ($refund !== null && $refund > 0.001) {
            $msg .= ' Refund of £'.number_format($refund, 2).' recorded — process it in Square by hand.';
        }

        return back()->with('status', $msg);
    }

    /** @return array<string, mixed> */
    /**
     * Toggle number masking for a single job. Turning it OFF frees both sides
     * to use their real numbers (handy on a return leg where they already have
     * each other's number) and closes any open masked line. Turning it back ON
     * reopens a fresh masked line for a live non-admin driver.
     */
    public function toggleMasking(Request $request, Booking $booking, \App\Services\Telephony\TwilioProxyService $proxy): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $off = ! $booking->maskingDisabled();
        $hasColumn = \Illuminate\Support\Facades\Schema::hasColumn('bookings', 'masking_disabled');

        // Apply to BOTH legs of a return journey so unmasking one doesn't leave
        // the other masked. Writes the durable column (when migrated) AND the
        // meta flag, so the setting sticks no matter what.
        $legs = Booking::query()
            ->where('id', $booking->id)
            ->orWhere('id', $booking->linked_booking_id)
            ->orWhere('linked_booking_id', $booking->id)
            ->get();

        foreach ($legs as $leg) {
            $attrs = ['meta' => array_merge($leg->meta ?? [], ['masking_disabled' => $off])];
            if ($hasColumn) {
                $attrs['masking_disabled'] = $off;
            }
            $leg->forceFill($attrs)->save();
        }

        if ($off) {
            foreach ($legs as $leg) {
                $proxy->closeSession($leg, 'masking disabled for job');
            }

            return back()->with('status', "Masking OFF for {$booking->reference} — both sides use their real numbers.");
        }

        // Re-mask: open a fresh line if there's a live, non-admin driver.
        if ($booking->driver && ! $booking->status->isTerminal() && ! $booking->driver->isAdmin()) {
            $proxy->openSession($booking->fresh(['customer', 'driver']), $booking->driver);
        }

        return back()->with('status', "Masking back ON for {$booking->reference}.");
    }

    /**
     * Per-booking masking timing: how many minutes BEFORE pickup the masked line
     * goes live, and how many hours AFTER drop-off it closes. Applies to both
     * legs of a return, and reflects the change straight away — opens the line if
     * we're now inside the window, or closes it if the window's been pulled in.
     */
    public function maskingTiming(Request $request, Booking $booking, \App\Services\Telephony\TwilioProxyService $proxy): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'lead_minutes' => ['required', 'integer', 'min:0', 'max:1440'],
            'grace_hours' => ['required', 'numeric', 'min:0', 'max:48'],
        ]);

        $legs = Booking::query()
            ->where('id', $booking->id)
            ->orWhere('id', $booking->linked_booking_id)
            ->orWhere('linked_booking_id', $booking->id)
            ->get();

        foreach ($legs as $leg) {
            $leg->forceFill(['meta' => array_merge($leg->meta ?? [], [
                'masking_lead_minutes' => (int) $data['lead_minutes'],
                'masking_grace_hours' => (float) $data['grace_hours'],
            ])])->save();

            // The number is live from allocation — make sure the line is open (the
            // window only gates when calls CONNECT, handled at call time).
            $leg->refresh()->loadMissing('customer', 'driver');
            if ($leg->driver && ! $leg->status->isTerminal()) {
                $proxy->openSession($leg, $leg->driver);
            }
        }

        return back()->with('status', "Masking timing saved — calls connect from {$data['lead_minutes']} min before pickup, stop drop-off +{$data['grace_hours']}h.");
    }

    /**
     * Per-pickup contacts for a shared / multi-pickup job. Each via stop that's a
     * separate PARTY carries its own name + number so masking can follow the
     * journey (the current pickup is live, the collected one drops). ADMIN-ONLY:
     * these numbers are never shown to a driver — they only drive the masked line.
     * Stored in meta['stop_contacts'] keyed by via-stop index; a blank number
     * clears that stop's contact (back to a plain waypoint).
     */
    public function pickupContacts(Request $request, Booking $booking, \App\Services\Telephony\TwilioProxyService $proxy): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'contacts' => ['array'],
            'contacts.*.name' => ['nullable', 'string', 'max:120'],
            'contacts.*.phone' => ['nullable', 'string', 'max:40'],
        ]);

        $contacts = [];
        foreach ((array) ($data['contacts'] ?? []) as $i => $row) {
            $phone = trim((string) ($row['phone'] ?? ''));
            if ($phone === '') {
                continue; // blank → not a separate party, just a waypoint
            }
            $contacts[(int) $i] = array_filter([
                'name' => trim((string) ($row['name'] ?? '')) ?: null,
                'phone' => $phone,
            ], fn ($v) => $v !== null);
        }

        $booking->forceFill(['meta' => array_merge($booking->meta ?? [], [
            'stop_contacts' => $contacts,
        ])])->save();

        // If a mask is open, re-point it at the party who's live now — the number
        // may have just changed. Best-effort; never block the save.
        if ($booking->driver && ! $booking->status->isTerminal()) {
            try {
                $proxy->syncCustomerParticipant($booking->fresh());
            } catch (\Throwable) {
                // masking hiccup must never fail an office edit
            }
        }

        return back()->with('status', 'Pickup contacts saved — each party is reachable on the masked line for their own leg. Numbers stay office-only.');
    }

    /**
     * Save the office "Notes for the driver" — a free-text brief that shows on the
     * driver's job screen for them to read and confirm. Admin-only. Changing the
     * text clears any previous "read" acknowledgement so the driver re-confirms.
     * Numbers should NOT be put here (drivers see it) — reach the customer on the
     * masked line; the panel warns of this.
     */
    /**
     * The customer's preferred notification language — used to pick the wording
     * for confirmation / reminder messages. Stored in meta['notification_language'].
     */
    public function notificationLanguage(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'notification_language' => ['nullable', 'string', 'max:40'],
        ]);

        $meta = $booking->meta ?? [];
        $lang = trim((string) ($data['notification_language'] ?? ''));
        if ($lang === '' || strcasecmp($lang, 'English') === 0) {
            unset($meta['notification_language']);
        } else {
            $meta['notification_language'] = $lang;
        }
        $booking->forceFill(['meta' => $meta])->save();

        return back()->with('status', 'Preferred notification language set to '.$booking->notificationLanguage().'.')
            ->with('scroll', 'booking-details');
    }

    public function driverNotes(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'driver_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $booking->setDriverNotes($data['driver_notes'] ?? null);

        return back()->with('status', blank($data['driver_notes'] ?? null)
            ? 'Notes for the driver cleared.'
            : 'Notes for the driver saved — they’ll see it on their job screen and confirm they’ve read it.');
    }

    /**
     * Per-booking LEAD TIME — the clock time the driver would set their alarm for
     * this job. The "Getting ready" prompt and the emergency escalation key off
     * it, so we never alert before their alarm. Parsed in the app timezone (UK
     * local). Blank clears it, falling back to the smart drive-time estimate.
     */
    public function leadTime(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'lead_time' => ['nullable', 'date'],
        ]);

        if (empty($data['lead_time'])) {
            $booking->setLeadTime(null);

            return back()->with('status', 'Lead time cleared — back to the smart estimate.');
        }

        $at = \Illuminate\Support\Carbon::parse($data['lead_time'], config('app.timezone'));
        $booking->setLeadTime($at);

        return back()->with('status', 'Lead time saved — the driver is alerted from '.$at->format('D d M, H:i').'.');
    }

    /**
     * Ask the assigned driver to share their location now: flag the request on
     * the booking and push their phone. Their job screen answers with a one-off
     * ping (works at any live stage, even before Set off).
     */
    public function requestLocation(Request $request, Booking $booking, \App\Services\Push\WebPushService $push): \Illuminate\Http\JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        if (! $booking->driver_id || $booking->status->isTerminal()) {
            return response()->json(['ok' => false, 'reason' => 'no_live_driver'], 422);
        }

        $booking->forceFill(['meta' => array_merge($booking->meta ?? [], [
            'location_request_at' => now()->toIso8601String(),
        ])])->save();

        $sent = $booking->driver
            ? $push->sendToUser(
                $booking->driver,
                'Location request',
                'The office needs your location — tap to share.',
                ['url' => route('driver.job', $booking), 'tag' => 'locreq-'.$booking->id],
            )
            : 0;

        return response()->json(['ok' => true, 'pushed' => $sent, 'requested_at' => now()->toIso8601String()]);
    }

    /**
     * Set the job's price (the final fare) straight from the booking page, so a
     * job that was mispriced — e.g. cover cost us more than we charged — can be
     * corrected without opening the full edit form. Writes final_price (the figure
     * fareAmount() uses); blank clears it back to the quote.
     */
    /**
     * Mark (or clear) this booking as a cover job we did for another operator, so
     * we can invoice THEM. Stores their name + contact + the agreed amount; a
     * blank name clears it back to a normal customer-billed job.
     */
    public function setCoverFor(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ]);

        $booking->setCoverFor(filled($data['name'] ?? null) ? $data : null);

        return back()->with('status', filled($data['name'] ?? null)
            ? 'Cover job saved — you can now invoice '.$data['name'].'.'
            : 'Cover-job details cleared — this is back to a normal customer booking.');
    }

    /** Turn a VAT invoice on/off for this booking — VAT (20%) is then added on top. */
    public function setVatInvoice(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $on = $request->boolean('vat');
        // A return trip is one invoice: switch VAT on every live leg together, so
        // the outbound and return never disagree (one with VAT, one without).
        $legs = $booking->tripBookings();
        foreach (($legs->count() > 1 ? $legs : collect([$booking])) as $leg) {
            $leg->is($booking) ? $booking->setVatInvoiceRequested($on) : $leg->fresh()->setVatInvoiceRequested($on);
        }

        $gross = $legs->count() > 1
            ? round($booking->fresh()->tripBookings()->sum(fn ($b) => (float) ($b->amountPayable() ?? 0)), 2)
            : $booking->amountPayable();

        return back()->with('status', $on
            ? 'VAT invoice on — billed by Central Executive Transfers Ltd (card via Square). Total with 20% VAT is £'.number_format((float) $gross, 2).'.'
            : 'No VAT — billed by Central Executive Transfers PVT LTD (card via Stripe), standard price.');
    }

    /**
     * Set (or clear, with blank) the name printed as "Bill to" on this booking's
     * invoice — the office's final say when the stored booker/customer name is
     * wrong for the invoice (e.g. a shared number saved under a spouse).
     */
    public function setInvoiceName(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate(['invoice_name' => ['nullable', 'string', 'max:120']]);
        $name = trim((string) ($data['invoice_name'] ?? ''));

        $meta = $booking->meta ?? [];
        if ($name === '') {
            unset($meta['invoice_name']);
        } else {
            $meta['invoice_name'] = $name;
        }
        $booking->forceFill(['meta' => $meta])->save();

        return back()->with('status', $name === ''
            ? 'Invoice name cleared — it uses the booking\'s customer again.'
            : "Invoice will be billed to {$name}.");
    }

    public function setPrice(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'final_price' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ]);

        $previousFare = $booking->fareAmount();
        $price = $data['final_price'] ?? null; // missing field = clear the price, never a crash
        $fp = $booking->customerFacingFingerprint();
        $booking->forceFill(['final_price' => $price === '' ? null : $price])->save();
        $this->stampEdited($booking);
        if ($fp !== $booking->fresh()->customerFacingFingerprint()) {
            $booking->fresh()->markChangedForCustomer();
        }

        // A corrected price must cascade: recompute the AUTO driver pay (90% of the
        // new fare) so driver income and payroll follow the new figure at once. A
        // hand-set/cover price or a job already part-paid is left untouched.
        $newPay = $booking->recomputeAutoDriverPay($previousFare);

        $cleared = $data['final_price'] === null || $data['final_price'] === '';
        $status = $cleared
            ? 'Price cleared — back to the quoted figure.'
            : 'Job price set to £'.number_format((float) $data['final_price'], 2).'.';
        if ($newPay !== null) {
            $status .= ' Driver income updated to £'.number_format($newPay, 2).'.';
        }

        return back()->with('status', $status);
    }

    /**
     * Set or clear the billable waiting minutes by hand — the office override,
     * usable even after the job is completed (e.g. a driver forgot to tap POB and
     * the auto figure is wrong). Blank / "clear" removes the override so it falls
     * back to the automatic (capped) figure.
     */
    public function setWaiting(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'waiting_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'clear' => ['nullable', 'boolean'],
        ]);

        if (! empty($data['clear']) || ($data['waiting_minutes'] ?? null) === null) {
            $booking->setWaitingMinutes(! empty($data['clear']) ? 0 : null);

            return back()->with('status', ! empty($data['clear'])
                ? 'Waiting charge removed — set to no billable waiting.'
                : 'Waiting override cleared — back to the automatic figure.');
        }

        $booking->setWaitingMinutes((int) $data['waiting_minutes']);

        return back()->with('status', 'Waiting time set to '.(int) $data['waiting_minutes'].' billable min.');
    }

    /**
     * Toggle whether this booking's shareable driver link is UNBRANDED — for jobs
     * given to outsourced/third-party drivers who shouldn't see the CET branding.
     */
    public function setDriverLinkBranding(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $unbranded = $request->boolean('unbranded');
        $booking->forceFill([
            'meta' => array_merge($booking->meta ?? [], ['driver_link_unbranded' => $unbranded]),
        ])->save();

        return back()->with('status', $unbranded
            ? 'Driver link is now unbranded — safe to send to an outsourced driver.'
            : 'Driver link branding restored.');
    }

    /**
     * Set this booking's contact number (and optionally the lead name) — e.g. when
     * a real number was found in the notes and the driver-visible note was hidden.
     * Stored as a per-booking override so masking, driver-details and reminders all
     * use it, without touching the shared customer record.
     */
    public function setContact(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'contact_number' => ['required', 'string', 'max:32'],
            'lead_name' => ['nullable', 'string', 'max:120'],
        ]);

        $meta = $booking->meta ?? [];
        $meta['contact_override'] = trim($data['contact_number']);
        // Never overwrite a known passenger with the booker's own name (CET-B3411F).
        $isBooker = in_array(Booking::normaliseName($data['lead_name'] ?? ''), $booking->knownBookerNames(), true);
        if (filled($data['lead_name'] ?? null) && ! ($isBooker && filled($meta['lead_name'] ?? null))) {
            $meta['lead_name'] = trim($data['lead_name']);
        }
        $booking->forceFill(['meta' => $meta])->save();

        // Activate this number for masking straight away. The switchboard bridge
        // already reads the contact live on every call; a Twilio Proxy session,
        // though, is tied to a number at open time, so reopen it on the new one.
        try {
            app(\App\Services\Telephony\TwilioProxyService::class)->refreshCustomerContact($booking->fresh());
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[masking] refresh after contact change failed: '.$e->getMessage());
        }

        return back()->with('status', 'Contact number updated — masking now connects this number ('
            .$meta['contact_override'].')'.(filled($data['lead_name'] ?? null) ? ' and the name is set.' : '.'));
    }

    /**
     * Ring the assigned driver's phone NOW with a spoken nudge asking them to open
     * the app and update their status. This is the operator's manual version of the
     * watchdog's at-risk call — one call, placed on demand (e.g. the driver's gone
     * quiet and you want them prompted without typing a WhatsApp). Rings the DRIVER
     * only, never the customer.
     */
    public function ringDriver(Request $request, Booking $booking, \App\Services\Telephony\OfficeAlertCall $call): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        if (! $booking->driver_id || $booking->status->isTerminal()) {
            return back()->with('error', 'No live driver on this job to ring.');
        }
        if (blank($booking->driver?->phone)) {
            return back()->with('error', 'That driver has no phone number saved — add one on their user account first.');
        }
        if (! $call->configured()) {
            return back()->with('error', 'Automated calls aren’t set up yet (Twilio numbers missing). Tap the driver’s number to call them yourself.');
        }

        $where = $booking->pickup_address ? \Illuminate\Support\Str::of($booking->pickup_address)->limit(60) : 'your next job';
        $placed = $call->ringDriver(
            $booking,
            'Please open your driver app and update the status for '.$where.' now.',
        );

        return $placed
            ? back()->with('status', 'Calling '.($booking->driver->name ?? 'the driver').' now — they’ll be asked to update their status.')
            : back()->with('error', 'Couldn’t place the call just now. Try again, or call the driver directly.');
    }

    /**
     * JSON snapshot of the driver's latest position for this job + the pending
     * request state — polled by the booking page to update the live card.
     */
    public function locationData(Request $request, Booking $booking): \Illuminate\Http\JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $loc = $booking->latestLocation();
        $requestedAt = $booking->locationRequestedAt();

        return response()->json([
            'has_driver' => (bool) $booking->driver_id,
            'requested_at' => $requestedAt?->toIso8601String(),
            'requested_age' => $requestedAt ? (int) abs(now()->diffInSeconds($requestedAt)) : null,
            'pending' => $booking->locationRequestPending(),
            'ping' => $loc ? [
                'lat' => (float) $loc->latitude,
                'lng' => (float) $loc->longitude,
                'heading' => $loc->heading !== null ? (float) $loc->heading : null,
                'captured_at' => $loc->captured_at->toIso8601String(),
                'age' => (int) abs(now()->diffInSeconds($loc->captured_at)),
            ] : null,
        ]);
    }

    private function showData(Request $request, Booking $booking): array
    {
        $booking->load([
            'customer', 'vehicleType', 'driver', 'stops', 'corporateAccount',
            'calendarEvent', 'statusHistory.changedBy', 'payments',
        ]);

        // Customer comms thread (admins only). Reminder wording is refreshed to
        // the current driver/vehicle so the "Send on WhatsApp" text is up to date.
        $messages = collect();
        if ($request->user()->isAdmin()) {
            // Backfill reminders for bookings that didn't go through the form
            // (e.g. ETO imports) so a reminder is always ready to send.
            if ($booking->pickup_at?->isFuture() && ! $booking->status->isTerminal()) {
                $this->notifier->ensureReminders($booking);
            }

            $messages = $booking->messages()->orderBy('created_at')->get();
            foreach ($messages as $m) {
                // Always show the current reminder wording — so a driver/passenger
                // set or changed AFTER it was marked sent is reflected in the
                // "Send on WhatsApp" text (you can re-send the updated version).
                if ($m->isReminder()) {
                    $m->body = $this->notifier->reminderBody($booking);
                } elseif ($m->isReviewRequest()) {
                    $m->body = $this->notifier->reviewBody($booking);
                }
            }
        }

        // Newest first, capped — the full history is rarely needed and made the
        // page very long. Show the latest handful; older entries stay in the DB.
        $auditLogs = $request->user()->isAdmin()
            ? $booking->auditLogs()->with('user')->latest('created_at')->limit(8)->get()
            : collect();
        $auditLogTotal = $request->user()->isAdmin() ? $booking->auditLogs()->count() : 0;

        // Drivers to prefill the "driver for this job" picker (admins only):
        // the cover-driver roster plus any system drivers not already in it.
        $jobDrivers = collect();
        if ($request->user()->isAdmin()) {
            $cover = \App\Models\CoverDriver::where('is_active', true)->orderBy('name')->get()
                ->map(fn ($d) => ['name' => $d->name, 'phone' => $d->phone, 'reg' => $d->vehicle_reg, 'car' => $d->vehicle]);

            $seen = $cover->map(fn ($d) => strtolower($d['name']))->all();
            $system = \App\Models\User::where('is_active', true)->whereHas('driverProfile')
                ->with('driverProfile.defaultVehicle')->orderBy('name')->get()
                ->map(fn ($d) => [
                    'name' => $d->driverProfile?->callsign ?: \Illuminate\Support\Str::before($d->name, ' '),
                    'phone' => $d->phone,
                    'reg' => $d->driverProfile?->defaultVehicle?->registration,
                    'car' => trim(implode(' ', array_filter([
                        $d->driverProfile?->defaultVehicle?->colour,
                        $d->driverProfile?->defaultVehicle?->make,
                        $d->driverProfile?->defaultVehicle?->model,
                    ]))),
                ])
                ->reject(fn ($d) => in_array(strtolower($d['name']), $seen, true));

            $jobDrivers = $cover->concat($system)->values();
        }

        // System drivers (with a login) that can be ALLOCATED to this job right
        // from the booking page — same allocate flow as the dispatch board.
        $allocatableDrivers = $request->user()->isAdmin()
            ? \App\Models\User::where('is_active', true)->whereHas('driverProfile')
                ->with('driverProfile.defaultVehicle')->orderBy('name')->get()
            : collect();

        // Whether the live calendar can be scanned for this booking — used to
        // show the "Scan calendar" button even for ETO imports that don't yet
        // have a stored event id (the scan matches them by reference).
        $canScan = $request->user()->isAdmin()
            && $this->google->configured() && $this->google->active();

        // Where "← Back to bookings" returns to — the last list view the operator
        // had open (their month/filter/search/page), falling back to the list.
        $backUrl = session('bookings.return_url', route('bookings.index'));

        // Candidate bookings to match extra cars onto (the return leg etc.): the
        // same customer's OTHER non-cancelled bookings, newest first, with the
        // linked leg surfaced first when there is one.
        $matchTargets = collect();
        if ($request->user()->isAdmin() && $booking->hasExtraDrivers() && $booking->customer_id) {
            $matchTargets = Booking::where('customer_id', $booking->customer_id)
                ->where('id', '!=', $booking->id)
                ->where('status', '!=', BookingStatus::Cancelled->value)
                ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$booking->linked_booking_id ?? 0])
                ->orderByDesc('pickup_at')
                ->limit(25)
                ->get(['id', 'reference', 'external_reference', 'pickup_at', 'pickup_address', 'destination_address', 'is_return_leg']);
        }

        return compact('booking', 'auditLogs', 'auditLogTotal', 'messages', 'jobDrivers', 'allocatableDrivers', 'canScan', 'backUrl', 'matchTargets');
    }

    /**
     * Set the driver details shown on this job's reminder — an existing driver
     * prefilled from the picker, or a third-party driver typed in by hand. Stored
     * on the booking so the WhatsApp reminder includes the "• Driver details"
     * block before the operator sends it.
     */
    public function setDriverDetails(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'reg' => ['nullable', 'string', 'max:16'],
            'car' => ['nullable', 'string', 'max:80'],
        ]);

        $booking->forceFill([
            'meta' => array_merge($booking->meta ?? [], [
                'driver_details' => array_filter([
                    'name' => $data['name'],
                    'phone' => $data['phone'] ?? null,
                    'reg' => $data['reg'] ? strtoupper($data['reg']) : null,
                    'car' => $data['car'] ?? null,
                ], fn ($v) => $v !== null && $v !== ''),
            ]),
        ])->save();

        return back()->with('status', 'Driver details added — they now appear in the reminder below.');
    }

    /**
     * Payroll on a job (admin only): set what the job pays the driver, or
     * record money handed over — so the office always knows who's been paid,
     * how much, and what's still owed. Stored on the booking's meta (no
     * migration) with a timestamped history of every payment.
     */
    /**
     * Manually create a review request for a completed job — overrides the
     * once-per-customer rule, so the office can always ask when it wants to.
     */
    public function requestReview(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        if (blank($booking->customer?->phone)) {
            return back()->with('status', 'No phone number on file for this customer — add one, then request the review.');
        }
        if ($booking->messages()->where('type', 'review_request')->exists()) {
            return back()->with('status', 'A review request already exists for this booking — it’s on the Review requests list.');
        }

        $msg = $this->notifier->scheduleReviewRequest($booking, force: true);

        return back()->with('status', $msg
            ? 'Review request created — it’s on the Review requests list to send on WhatsApp.'
            : 'Couldn’t create a review request (a return leg may still be running).');
    }

    /**
     * Turn review requests on/off for a booking. Off = never ask this customer for
     * this trip (e.g. a bad experience) and drop any queued-but-unsent review from
     * the send list. On = back to the normal review flow.
     */
    public function setReviewSending(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $allow = $request->boolean('allow');
        $booking->setReviewSuppressed(! $allow);

        return back()->with('status', $allow
            ? 'Review requests are back ON for this booking.'
            : 'Review requests are OFF for this booking — the customer won’t be asked, and any queued review was removed.');
    }

    /**
     * Correct the linked customer record's phone to THIS booking's contact number —
     * the fix for a booking that got filed under a record holding another booker's
     * number. Messaging already uses the booking's contact; this just tidies the
     * stored record so it stops showing the wrong number.
     */
    public function fixContact(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $contact = $booking->contactNumberMismatch();
        if (! $contact || ! $booking->customer) {
            return back()->with('status', 'Nothing to fix — the contact number already matches.');
        }

        $customer = $booking->customer;

        // Never overwrite a record that OTHER bookings share — that would change
        // the wrong person's number (e.g. this booking is filed under a different
        // customer). Re-file THIS booking under a record that owns the booking's
        // number instead (matched, or created from the booking's own name), and
        // leave the shared record untouched.
        $sharedByOthers = \App\Models\Booking::where('customer_id', $customer->id)
            ->where('id', '!=', $booking->id)->exists();

        if ($sharedByOthers) {
            $target = \App\Models\Customer::where('phone', $contact)->first()
                ?? \App\Models\Customer::create(array_filter([
                    'name' => $booking->displayName(),
                    'phone' => $contact,
                    'email' => null,
                ], fn ($v) => $v !== null && $v !== ''));
            $booking->forceFill(['customer_id' => $target->id])->save();
            $booking->markFieldEdited('customer_name'); // the office owns it now — ingest must not revert

            return back()->with('status', "This booking was filed under {$customer->name}, who has other bookings — re-filed it under {$target->name} ({$contact}) and left {$customer->name}'s record untouched.");
        }

        $customer->forceFill(['phone' => $contact])->save();

        return back()->with('status', "Customer record number corrected to the booking's contact ({$contact}).");
    }

    public function payroll(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'action' => ['required', 'in:set,record,tip,company_collected,confirm_cash,mark_paid,set_payee,undo_payment'],
            'amount' => [\Illuminate\Validation\Rule::requiredIf(
                fn () => in_array($request->input('action'), ['set', 'record', 'tip', 'confirm_cash'], true)
            ), 'nullable', 'numeric', 'min:0', 'max:100000'],
            'method' => ['required_if:action,tip', 'in:cash,card'],
            'note' => ['nullable', 'string', 'max:200'],
            'payee' => ['nullable', 'string', 'max:120'],
            'collected' => ['nullable', 'boolean'],
            'index' => ['required_if:action,undo_payment', 'nullable', 'integer', 'min:0'],
        ]);

        // Undo a recorded payment (e.g. "marked paid in full" by mistake / the
        // driver wasn't actually paid). Reverses just that entry's amount from the
        // right bucket and removes it, so the driver is owed it again. Our records
        // only — this never touches the customer's payment.
        if ($data['action'] === 'undo_payment') {
            $payroll = $booking->meta['payroll'] ?? [];
            $history = $payroll['history'] ?? [];
            $idx = (int) $data['index'];
            if (! isset($history[$idx])) {
                return $this->afterPayroll($request, $booking)
                    ->with('status', 'That payment entry was already removed.');
            }
            $entry = $history[$idx];
            $amount = round((float) ($entry['amount'] ?? 0), 2);
            $isTip = ($entry['kind'] ?? null) === 'tip'
                || stripos((string) ($entry['note'] ?? ''), 'tip') !== false;
            if ($isTip) {
                $payroll['tips_paid'] = round(max(0, ((float) ($payroll['tips_paid'] ?? 0)) - $amount), 2);
            } else {
                $payroll['paid'] = round(max(0, ((float) ($payroll['paid'] ?? 0)) - $amount), 2);
            }
            unset($history[$idx]);
            $payroll['history'] = array_values($history);
            $booking->forceFill(['meta' => array_merge($booking->meta ?? [], ['payroll' => $payroll])])->save();

            return $this->afterPayroll($request, $booking)->with('status',
                '£'.number_format($amount, 2).' payment reverted — '.$booking->payrollDriverName().' is owed it again.');
        }

        // Route this job's driver fee to a PAYEE (e.g. Kash supplied the driver,
        // so we settle with Kash). Blank clears it back to paying the driver.
        if ($data['action'] === 'set_payee') {
            $payee = trim((string) ($data['payee'] ?? ''));
            $meta = $booking->meta ?? [];
            if ($payee === '') {
                unset($meta['pay_to']);
            } else {
                $meta['pay_to'] = $payee;
            }
            $booking->forceFill(['meta' => $meta])->save();

            return $this->afterPayroll($request, $booking)->with('status', $payee === ''
                ? 'Cleared — this job pays the driver directly again.'
                : "This job's pay now goes to {$booking->payTo()}.");
        }

        // One-tap "Mark paid": record whatever is still owed as handed over, so the
        // whole job is settled in a single click from the payroll list or a booking
        // card. No-op (and never negative) when there's nothing left to pay.
        if ($data['action'] === 'mark_paid') {
            $payRemaining = $booking->driverPayRemaining() ?? 0.0;
            $tipRemaining = $booking->cardTipsRemaining();
            $total = round($payRemaining + $tipRemaining, 2);

            // Nothing to settle: no pay set and no card tip owed → nudge to set pay.
            if ($total <= 0.001) {
                return $this->afterPayroll($request, $booking)->with('status',
                    $booking->driverPay() === null
                        ? 'Set this job\'s driver pay first, then mark it paid.'
                        : 'Nothing left to pay on this job.');
            }

            $payroll = $booking->meta['payroll'] ?? ['pay' => null, 'paid' => 0, 'history' => []];
            // Settle the job pay still owed…
            if ($payRemaining > 0.001) {
                $payroll['paid'] = round(((float) ($payroll['paid'] ?? 0)) + $payRemaining, 2);
                $payroll['history'][] = [
                    'amount' => round($payRemaining, 2),
                    'at' => now()->toDateTimeString(),
                    'by' => $request->user()->name,
                    'note' => 'Marked paid in full',
                    'kind' => 'pay',
                ];
            }
            // …and the card tip owed, so it lands in the driver's earnings for the job.
            if ($tipRemaining > 0.001) {
                $payroll['tips_paid'] = round(((float) ($payroll['tips_paid'] ?? 0)) + $tipRemaining, 2);
                $payroll['history'][] = [
                    'amount' => round($tipRemaining, 2),
                    'at' => now()->toDateTimeString(),
                    'by' => $request->user()->name,
                    'note' => 'Card tip paid to driver',
                    'kind' => 'tip',
                ];
            }
            $booking->forceFill(['meta' => array_merge($booking->meta ?? [], ['payroll' => $payroll])])->save();

            return $this->afterPayroll($request, $booking)->with('status',
                $booking->payrollDriverName().' marked paid in full for this job (£'.number_format($total, 2).').');
        }

        // A cash job: confirm (or correct) the cash the driver collects from the
        // customer and move on. Stored as an override so a re-parse of the payment
        // line can't undo the correction. Never owed by the business, so we stop
        // here — nothing to "set" or "record".
        if ($data['action'] === 'confirm_cash') {
            $payroll = $booking->meta['payroll'] ?? ['pay' => null, 'paid' => 0, 'history' => []];
            $payroll['cash_collected'] = round((float) $data['amount'], 2);
            $payroll['cash_confirmed'] = true;
            $booking->forceFill(['meta' => array_merge($booking->meta ?? [], ['payroll' => $payroll])])->save();

            return $this->afterPayroll($request, $booking)
                ->with('status', 'Cash confirmed — £'.number_format($payroll['cash_collected'], 2).' collected by the driver from the customer.');
        }

        // The 0.01% cash exception: the customer paid the BUSINESS by card, so the
        // business owes the driver. Toggle it and stop here — the office then sets
        // the pay amount as for any card job. Reverting restores cash-settled.
        if ($data['action'] === 'company_collected') {
            $payroll = $booking->meta['payroll'] ?? ['pay' => null, 'paid' => 0, 'history' => []];
            $on = $request->boolean('collected');
            $payroll['company_collected'] = $on;
            $booking->forceFill(['meta' => array_merge($booking->meta ?? [], ['payroll' => $payroll])])->save();

            $status = $on
                ? 'Marked as paid by card to the business — the business now owes '.$booking->payrollDriverName().' their pay. Set the amount below.'
                : 'Reverted to a cash job settled with the driver.';

            return $this->afterPayroll($request, $booking)->with('status', $status);
        }

        // A gratuity for the driver — kept in the booking_tips ledger, separate
        // from job pay and safe from any meta rewrite.
        if ($data['action'] === 'tip') {
            $amount = round((float) $data['amount'], 2);
            $booking->logTip($amount, $data['method'], note: $data['note'] ?? null, loggedBy: $request->user()->name);

            $where = $data['method'] === 'cash' ? 'cash (driver already has it)' : 'card (owed to the driver)';

            return $this->afterPayroll($request, $booking)
                ->with('status', '£'.number_format($amount, 2)." tip logged for {$booking->payrollDriverName()} — {$where}.");
        }

        $payroll = $booking->meta['payroll'] ?? ['pay' => null, 'paid' => 0, 'history' => []];

        if ($data['action'] === 'set') {
            $payroll['pay'] = round((float) $data['amount'], 2);
            $payroll['pay_auto'] = false; // a hand-set figure — don't auto-recompute it later
            $status = 'Driver pay set to £'.number_format($payroll['pay'], 2).'.';
        } else {
            $amount = round((float) $data['amount'], 2);
            $payroll['paid'] = round(((float) ($payroll['paid'] ?? 0)) + $amount, 2);
            $payroll['history'][] = [
                'amount' => $amount,
                'at' => now()->toDateTimeString(),
                'by' => $request->user()->name,
                'note' => $data['note'] ?? null,
                'kind' => 'pay',
            ];
            $status = '£'.number_format($amount, 2).' recorded as paid to '.$booking->payrollDriverName().'.';
        }

        $booking->forceFill(['meta' => array_merge($booking->meta ?? [], ['payroll' => $payroll])])->save();

        return $this->afterPayroll($request, $booking)->with('status', $status);
    }

    /**
     * Where to land after setting pay / recording a payment / logging a tip.
     * When the action came from the Payroll list (from=payroll), go straight back
     * to that list — freshly rendered, so a job that's just had its pay set drops
     * off immediately — instead of leaving the operator on the booking page. From
     * the booking page itself, return to the payroll section, not the top.
     */
    private function afterPayroll(Request $request, Booking $booking): RedirectResponse
    {
        if ($request->input('from') === 'payroll') {
            // Preserve whichever period the payroll page was on — a custom date
            // range (from+to) or a month — so paying doesn't reset the view.
            $rangeFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->input('range_from')) ? $request->input('range_from') : null;
            $rangeTo = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->input('range_to')) ? $request->input('range_to') : null;
            if ($rangeFrom && $rangeTo) {
                return redirect()->to(route('payroll.index', ['from' => $rangeFrom, 'to' => $rangeTo]).'#missing-pay');
            }
            $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->input('month')) ? $request->input('month') : null;

            return redirect()->to(route('payroll.index', array_filter(['month' => $month])).'#missing-pay');
        }

        // From the bookings list: stay on that list (same filter/page/scroll) so
        // the "Driver paid" badge just flips in place.
        if ($request->input('from') === 'bookings') {
            return redirect()->back();
        }

        return redirect()->to(route('bookings.show', $booking).'#payroll');
    }

    /**
     * Scan this booking against the LIVE Google Calendar: read the event as it
     * stands right now and bring everything on our side — pickup time, title,
     * pickup location, slot and the whole details block — exactly into line.
     * Read-only on Google. Reports precisely what was corrected.
     */
    /**
     * COMMAND CENTRE TAKES OVER: push this booking's details FROM the Command
     * Centre TO Google Calendar (the inverse of the old "match calendar"). The
     * app is the source of truth; this rebuilds the event from the booking and
     * sends it to Google, so the calendar mirrors the Command Centre — never the
     * other way round.
     */
    public function pushCalendar(Request $request, Booking $booking, \App\Services\CalendarEventBuilder $builder, \App\Services\Calendar\GoogleCalendarService $google): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $event = $builder->buildFor($booking);

        if ($google->configured() && $google->active() && $google->push($event)) {
            return back()->with('status', 'Pushed this booking to Google Calendar from the Command Centre.');
        }

        return back()->with('status', 'Rebuilt the calendar entry from the Command Centre — it will appear on Google on the next sync.');
    }

    public function scanCalendar(Request $request, Booking $booking, \App\Services\Calendar\CalendarTimeSync $sync, \App\Services\Calendar\GoogleCalendarService $google): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        // Pressing this button is the operator's deliberate "use the calendar as
        // the truth" override: throw away any edit made in the app so the
        // mirrored calendar values (addresses, via stops, details) actually show
        // instead of the edited ones. A normal Save still sticks — and the
        // AUTOMATIC calendar refresh never clears an edit; only this button does.
        $meta = $booking->meta ?? [];
        $discardedEdit = ! empty($meta['edited_fields'])
            || ! empty($meta['manually_edited_at'])
            || $booking->stops()->exists();
        unset($meta['edited_fields'], $meta['manually_edited_at'], $meta['stops'], $meta['stops_reached'], $meta['stop_events'], $meta['eto_via'], $meta['driver_locked']);
        $booking->forceFill(['meta' => $meta])->save();
        $booking->stops()->delete();
        $booking->setRelation('stops', $booking->stops()->getRelated()->newCollection());

        $result = $sync->scan($booking);

        // With the edit flags cleared, the display now mirrors the calendar. Pin
        // the calendar's addresses into the booking's own columns too, so code
        // that reads the raw columns (not just the display accessors) agrees.
        if ($result['status'] === 'ok') {
            $booking->refresh();
            $columns = [];
            if (filled($pick = $booking->calendarField('Pickup Location'))) {
                $columns['pickup_address'] = $pick;
            }
            if (filled($drop = $booking->calendarField('Drop-off Location'))) {
                $columns['destination_address'] = $drop;
            }
            if ($columns !== []) {
                $booking->forceFill($columns)->save();
            }
        }

        if ($result['status'] !== 'ok') {
            $ref = $booking->external_reference ?: $booking->reference;
            $diag = $result['diag'] ?? [];

            if (! $google->configured()) {
                $why = 'Google Calendar isn’t connected on the server.';
            } elseif (! $google->active()) {
                $why = 'Calendar sync is paused right now.';
            } elseif (! empty($diag['token_error'])) {
                // The precise reason Google/the server refused a token.
                $why = $diag['token_error'];
            } elseif (empty($diag['read'])) {
                $why = 'Couldn’t read your Google Calendar (a temporary Google error or the calendar isn’t shared with the service account). Try again in a moment.';
            } else {
                // We DID read the calendar but found no matching event.
                $hits = (int) ($diag['ref_hits'] ?? 0) + (int) ($diag['name_hits'] ?? 0);
                $why = $hits > 0
                    ? "Read your calendar and found {$hits} event(s) mentioning “{$ref}” or the customer, but none had “Booking Reference: {$ref}” in the details. Check the reference on the calendar event matches."
                    : "Searched your calendar for “{$ref}” and the customer name but found no matching event. Check the event is on {$this->calendarLabel()} and its reference is in the details.";
            }

            return back()->with('status', '⚠ Scan couldn’t verify against the live calendar: '.$why);
        }

        if ($result['changes'] === [] && ! $discardedEdit) {
            return back()->with('status', '✅ Scanned the live calendar — this booking matches it exactly. Nothing to correct.');
        }

        $note = $discardedEdit
            ? '↩️ Reverted to the calendar — your app edits were discarded and this booking now matches the calendar exactly.'
            : '🗓 Scanned the live calendar — '.count($result['changes']).' thing(s) corrected to match it.';

        return back()
            ->with('status', $note)
            ->with('scanChanges', $result['changes']);
    }

    /** The calendar name for messages (Setting override, else the CET default). */
    private function calendarLabel(): string
    {
        return (string) \App\Models\Setting::get('calendar_id', 'admin@centralexecutivetransfers.co.uk');
    }

    /**
     * Match the booking's pickup time to the live calendar event (read-only) —
     * for when the operator corrected the time on the calendar and the system
     * needs to catch up. Never edits the calendar.
     */
    public function syncTime(Request $request, Booking $booking, \App\Services\Calendar\CalendarTimeSync $sync, \App\Services\Calendar\GoogleCalendarService $google): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $result = $sync->pullTime($booking);

        // A clear reason when the live read can't run — the usual cause of
        // "I edited Google but nothing updates" is that the calendar API isn't
        // connected on the server, so we can't read your live edit back.
        $unavailable = ! $google->configured()
            ? 'Google Calendar isn’t connected on the server, so live edits can’t be read. Connect it, or use “Edit booking” to set the time here.'
            : (! $google->active()
                ? 'Calendar sync is paused, so live edits can’t be read right now.'
                : 'Couldn’t read this booking from the live calendar (the event may no longer be linked). Use “Edit booking” to set the time here.');

        return back()->with('status', match ($result['status']) {
            'updated' => "Pickup time updated to {$result['new']} to match the calendar (was {$result['old']}).",
            'matches' => 'The live calendar shows the same time already — nothing to change.',
            default => $unavailable,
        });
    }

    /** @return array<string, mixed> */
    private function formData(Request $request): array
    {
        $user = $request->user();

        return [
            'vehicleTypes' => VehicleType::forOffice($user->isAdmin())->orderBy('sort_order')->get(),
            'airports' => Airport::where('is_active', true)->orderBy('name')->get(),
            'corporateAccounts' => $user->isAdmin()
                ? CorporateAccount::where('is_active', true)->with('contacts:id,corporate_account_id,email')->orderBy('name')->get()
                : $user->corporateAccounts()->where('is_active', true)->get(),
        ];
    }
}
