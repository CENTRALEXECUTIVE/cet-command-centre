<?php

namespace App\Services\Reporting;

use App\Enums\BookingStatus;
use App\Models\Booking;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Revenue & operations reporting. All figures are drawn from COMPLETED bookings,
 * valuing each at final_price (falling back to quoted_price). Revenue is the
 * SQL-portable expression COALESCE(final_price, quoted_price, 0).
 */
class ReportService
{
    // What a job EARNS: the fare, or only our margin on a cover job (Booking::revenueSql).
    private static function revenue(): string
    {
        return Booking::revenueSql();
    }

    /**
     * Revenue-earning jobs in the period: every booking whose pickup falls in the
     * window and that WASN'T cancelled or a no-show. We deliberately don't require
     * status = Complete — operators rarely hand-mark jobs complete, so a job that
     * has run (pickup in the past, not cancelled) counts toward revenue.
     */
    private function completed(CarbonInterface $start, CarbonInterface $end): Builder
    {
        return Booking::query()
            ->where(function (Builder $q) {
                // A job that has run (not cancelled, pickup passed) …
                $q->where(fn (Builder $qq) => $qq
                    ->whereNotIn('status', [BookingStatus::Cancelled->value, BookingStatus::NoShow->value])
                    ->where('pickup_at', '<=', now()))
                    // … OR a charged cancellation, whose fee is earned at cancel time.
                    ->orWhereNotNull('meta->cancellation->fee');
            })
            ->whereBetween('pickup_at', [$start, $end]);
    }

    /**
     * One business in detail: every customer who's travelled with them, ranked by
     * booking count, with each customer's spend and last trip — so a repeat client
     * is obvious at a glance.
     *
     * A booking belongs to the business when it's tagged directly, when the
     * traveller's customer record is, OR when it was booked by / for the business
     * (booker name, contact name, or the company's email domain) — so a JELD-WEN
     * passenger the office never hand-tagged still rolls up here.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function businessCustomers(int $accountId): Collection
    {
        $map = $this->corporateNameMap();

        return Booking::query()
            ->where('status', '!=', BookingStatus::Cancelled->value)
            ->with('customer')
            ->get()
            ->filter(fn (Booking $b) => $this->accountIdForBooking($b, $map) === $accountId)
            ->groupBy('customer_id')
            ->map(function (Collection $group) {
                $lastAt = $group->pluck('pickup_at')->filter()->max();

                return [
                    'customer' => $group->first()->customer,
                    'name' => $group->first()->customer?->name ?? 'Unknown',
                    'bookings' => $group->count(),
                    'revenue' => round($group->sum(fn (Booking $b) => $b->earnedRevenue()), 2),
                    'last_booking' => $lastAt?->format('d M Y'),
                    'repeat' => $group->count() >= 2,
                ];
            })
            ->sortByDesc('bookings')
            ->values();
    }

    /**
     * Resolve which corporate account (if any) a booking belongs to, trying every
     * signal in turn: the booking's own tag, the traveller's customer tag, then a
     * fuzzy match of the booker name / traveller name / email domain against the
     * business's names, codes, slugs and named contacts. Returns the account id or
     * null for a genuinely private customer.
     *
     * @param  array<string, int>  $map  normalised identifier => account id
     */
    public function accountIdForBooking(Booking $b, array $map): ?int
    {
        if ($b->corporate_account_id) {
            return (int) $b->corporate_account_id;
        }
        if ($b->customer?->corporate_account_id) {
            return (int) $b->customer->corporate_account_id;
        }

        // Fuzzy: does any business identifier appear in the booker, the traveller
        // name, or the email? (≥4 chars, so a short code can't false-match.)
        $haystacks = array_map(
            fn ($s) => $this->normaliseName($s),
            [$this->bookerText($b), $b->customer?->name, $b->customer?->email]
        );

        foreach ($map as $key => $id) {
            if (strlen($key) < 4) {
                continue;
            }
            foreach ($haystacks as $h) {
                if ($h !== '' && str_contains($h, $key)) {
                    return $id;
                }
            }
        }

        return null;
    }

    /**
     * A lookup of every corporate business identifier — its name, slug, account
     * code, and each named contact — normalised to a bare lower-case key, mapping
     * to the account id. Cached briefly (the report is read far more than the
     * accounts change), so grouping a page of bookings stays cheap.
     *
     * @return array<string, int>
     */
    public function corporateNameMap(): array
    {
        return \Illuminate\Support\Facades\Cache::remember('corporate_name_map', 300, function () {
            // Domains that never identify a real business — free web-mail, plus
            // example/reserved/test domains (which would otherwise let a generic
            // contact address sweep unrelated people into an account).
            $freeMail = ['gmailcom', 'googlemailcom', 'hotmailcom', 'hotmailcouk', 'outlookcom', 'yahoocom', 'yahoocouk', 'icloudcom', 'livecom', 'livecouk', 'aolcom', 'msncom', 'mecom', 'btinternetcom', 'skycom', 'protonmailcom', 'examplecom', 'examplenet', 'exampleorg', 'emailcom'];
            $domainKey = function (?string $email) use ($freeMail) {
                $email = strtolower(trim((string) $email));
                $at = strrpos($email, '@');
                if ($at === false) {
                    return null;
                }
                $raw = substr($email, $at + 1);
                // Reserved / non-routable TLDs are never a real company domain.
                foreach (['.test', '.local', '.invalid', '.localhost', '.example'] as $tld) {
                    if (str_ends_with($raw, $tld)) {
                        return null;
                    }
                }
                $domain = $this->normaliseName($raw);

                return ($domain !== '' && strlen($domain) >= 4 && ! in_array($domain, $freeMail, true)) ? $domain : null;
            };

            $map = [];
            foreach (\App\Models\CorporateAccount::with('contacts')->get() as $account) {
                foreach ([$account->name, $account->slug, $account->account_code] as $identifier) {
                    $key = $this->normaliseName($identifier);
                    if ($key !== '') {
                        $map[$key] = $account->id;
                    }
                }
                // The business email DOMAIN rolls in everyone who books off it —
                // so once JELD-WEN has one @jeld-wen contact, all their people match.
                if ($d = $domainKey($account->billing_email)) {
                    $map[$d] = $account->id;
                }
                foreach ($account->contacts as $contact) {
                    foreach ([$this->normaliseName($contact->name), $this->normaliseName($contact->email)] as $key) {
                        if ($key !== '') {
                            $map[$key] = $account->id;
                        }
                    }
                    if ($d = $domainKey($contact->email)) {
                        $map[$d] = $account->id;
                    }
                }
            }

            // Learn each account's domain from the customers ALREADY tagged to it —
            // so once one @jeld-wen person is on the account, every other @jeld-wen
            // traveller rolls in automatically, no manual domain entry needed.
            foreach (\App\Models\Customer::whereNotNull('corporate_account_id')
                ->whereNotNull('email')->get(['corporate_account_id', 'email']) as $c) {
                if ($d = $domainKey($c->email)) {
                    $map[$d] = (int) $c->corporate_account_id;
                }
            }

            return $map;
        });
    }

    /** The booker text on a booking (who placed it), across the import/paste sources. */
    private function bookerText(Booking $b): ?string
    {
        foreach (['booked_by', 'booker_name', 'eto_customer'] as $key) {
            $value = trim((string) ($b->meta[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    /** Lower-case, alphanumeric-only form of a name for fuzzy matching. */
    private function normaliseName(?string $value): string
    {
        return (string) preg_replace('/[^a-z0-9]+/', '', strtolower(trim((string) $value)));
    }

    /** Non-cancelled jobs in the period, INCLUDING future ones (for payment split). */
    private function scheduled(CarbonInterface $start, CarbonInterface $end): Builder
    {
        return Booking::query()
            ->where(function (Builder $q) {
                $q->whereNotIn('status', [BookingStatus::Cancelled->value, BookingStatus::NoShow->value])
                    // Charged cancellations still count toward money on the books.
                    ->orWhereNotNull('meta->cancellation->fee');
            })
            ->whereBetween('pickup_at', [$start, $end]);
    }

    /**
     * Profit view for the period: turnover (fares of jobs that ran), the driver
     * cost (cash the drivers kept on cash jobs + pay the business hands out on
     * card/account jobs), and the margin left — broken down per driver and per
     * corporate account. fare − driverCost lands on the business's real take
     * (a cash job nets just the deposit the business kept).
     *
     * @return array{jobs:int, revenue:float, driver_cost:float, profit:float, margin_pct:int, cash_to_drivers:float, per_driver:Collection, per_account:Collection}
     */
    public function profit(CarbonInterface $start, CarbonInterface $end): array
    {
        // Load what driverCost() reads (payment lines, the paired return) in one go —
        // it was one query per job (1,100+ on the profit page, QA 25 Nov 2026).
        $jobs = $this->completed($start, $end)->with(['driver', 'corporateAccount', 'customer', 'calendarEvent', 'calendarEvents', 'linkedBooking.calendarEvents', 'linkedBooking.calendarEvent', 'vehicleType'])->get();

        $breakdown = function (Collection $group, string $name): array {
            $fares = round($group->sum(fn (Booking $b) => $b->fareAmount() ?? 0), 2);
            $cost = round($group->sum(fn (Booking $b) => $b->driverCost()), 2);

            return ['name' => $name, 'jobs' => $group->count(), 'fares' => $fares, 'cost' => $cost, 'profit' => round($fares - $cost, 2)];
        };

        $revenue = round($jobs->sum(fn (Booking $b) => $b->fareAmount() ?? 0), 2);
        $driverCost = round($jobs->sum(fn (Booking $b) => $b->driverCost()), 2);
        $commission = round($revenue - $driverCost, 2); // the margin the business makes
        $adSpend = round((float) \App\Models\AdMetric::whereBetween('date', [$start->toDateString(), $end->toDateString()])->sum('spend'), 2);
        $netProfit = round($commission - $adSpend, 2);

        return [
            'jobs' => $jobs->count(),
            'revenue' => $revenue,
            'driver_cost' => $driverCost,
            'commission' => $commission,
            'ad_spend' => $adSpend,
            'net_profit' => $netProfit,
            'margin_pct' => $revenue > 0 ? (int) round($commission / $revenue * 100) : 0,
            'net_margin_pct' => $revenue > 0 ? (int) round($netProfit / $revenue * 100) : 0,
            'cash_to_drivers' => round($jobs->filter(fn (Booking $b) => $b->driverSettledByCustomer())
                ->sum(fn (Booking $b) => $b->cashDueToDriver() ?? 0), 2),
            'per_driver' => $jobs->groupBy(fn (Booking $b) => $b->payrollDriverName())
                ->map($breakdown)->sortByDesc('profit')->values(),
            'per_account' => $jobs->filter(fn (Booking $b) => $b->corporateAccount)
                ->groupBy(fn (Booking $b) => $b->corporateAccount->name)
                ->map($breakdown)->sortByDesc('fares')->values(),
        ];
    }

    /**
     * Outstanding money for a period — the two liabilities the office chases:
     *  • owed TO DRIVERS: pay earned on jobs that have run but not yet handed over
     *    (driverPayRemaining), grouped by driver — what payroll still has to pay.
     *  • owed BY ACCOUNTS: invoiced (account) jobs that have run and aren't marked
     *    paid, grouped by corporate account — invoices to raise/chase.
     * Deliberately only these two, which the app already computes reliably.
     *
     * @return array{
     *   driver_total: float, driver_rows: \Illuminate\Support\Collection,
     *   account_total: float, account_rows: \Illuminate\Support\Collection
     * }
     */
    public function moneyOwed(CarbonInterface $start, CarbonInterface $end): array
    {
        $jobs = $this->completed($start, $end)->with(['driver', 'corporateAccount', 'customer'])->get();

        // Owed to drivers.
        $driverJobs = $jobs->filter(fn (Booking $b) => ($b->driverPayRemaining() ?? 0) > 0.01);
        $driverRows = $driverJobs
            ->groupBy(fn (Booking $b) => $b->payrollDriverName() ?: 'Unassigned')
            ->map(fn (Collection $g, string $name) => [
                'name' => $name,
                'jobs' => $g->count(),
                'amount' => round($g->sum(fn (Booking $b) => $b->driverPayRemaining() ?? 0), 2),
            ])->sortByDesc('amount')->values();

        // Owed by accounts (invoiced jobs not marked paid).
        $accountJobs = $jobs->filter(fn (Booking $b) => $b->corporateAccount
            && ($b->payment_method?->value ?? null) === \App\Enums\PaymentMethod::Account->value
            && $b->payment_status !== 'paid');
        $accountRows = $accountJobs
            ->groupBy(fn (Booking $b) => $b->corporateAccount->name)
            ->map(fn (Collection $g, string $name) => [
                'name' => $name,
                'jobs' => $g->count(),
                'amount' => round($g->sum(fn (Booking $b) => $b->fareAmount() ?? 0), 2),
            ])->sortByDesc('amount')->values();

        return [
            'driver_total' => round($driverRows->sum('amount'), 2),
            'driver_rows' => $driverRows,
            'account_total' => round($accountRows->sum('amount'), 2),
            'account_rows' => $accountRows,
        ];
    }

    /**
     * Month-by-month turnover, commission and net profit for the last N whole
     * months (oldest → newest), so the trend/direction of the business is visible
     * at a glance rather than one month in isolation.
     *
     * @return list<array{label: string, month: string, revenue: float, commission: float, net_profit: float}>
     */
    public function profitTrend(int $months = 12): array
    {
        $months = max(1, min(24, $months));
        $rows = [];
        $cursor = now()->startOfMonth()->subMonths($months - 1);

        for ($i = 0; $i < $months; $i++) {
            $start = $cursor->copy()->startOfMonth();
            $end = $cursor->copy()->endOfMonth();
            $p = $this->profit($start, $end);
            $rows[] = [
                'label' => $start->format('M y'),
                'month' => $start->format('Y-m'),
                'revenue' => $p['revenue'],
                'commission' => $p['commission'],
                'net_profit' => $p['net_profit'],
            ];
            $cursor->addMonth();
        }

        return $rows;
    }

    /**
     * Income from bookings that CAME THROUGH in the period — keyed on when the
     * booking was created, not when the job runs. This is what to compare against
     * Google Ads spend for the same window: the ads generated the bookings that
     * came in that month, whatever date the pickup lands on. Cancelled/no-show
     * excluded (no income).
     *
     * @return array{revenue: float, jobs: int, average_fare: float}
     */
    public function createdSummary(CarbonInterface $start, CarbonInterface $end): array
    {
        $base = Booking::query()
            ->whereNotIn('status', [BookingStatus::Cancelled->value, BookingStatus::NoShow->value])
            ->whereBetween('created_at', [$start, $end]);

        $jobs = (clone $base)->count();
        $revenue = (float) (clone $base)->sum(DB::raw(self::revenue()));

        return [
            'revenue' => round($revenue, 2),
            'jobs' => $jobs,
            'average_fare' => $jobs ? round($revenue / $jobs, 2) : 0.0,
        ];
    }

    /** @return array{revenue: float, jobs: int, average_fare: float} */
    public function summary(CarbonInterface $start, CarbonInterface $end): array
    {
        $base = $this->completed($start, $end);
        $jobs = (clone $base)->count();
        $revenue = (float) (clone $base)->sum(DB::raw(self::revenue()));

        return [
            'revenue' => round($revenue, 2),
            'jobs' => $jobs,
            'average_fare' => $jobs ? round($revenue / $jobs, 2) : 0.0,
        ];
    }

    /**
     * Reserved (booked) figures: every non-cancelled job in the period INCLUDING
     * upcoming ones — the full value of business on the books, vs summary()'s
     * earned figure which only counts jobs that have already run.
     *
     * @return array{revenue: float, jobs: int}
     */
    public function reservedSummary(CarbonInterface $start, CarbonInterface $end): array
    {
        $base = $this->scheduled($start, $end);

        return [
            'revenue' => round((float) (clone $base)->sum(DB::raw(self::revenue())), 2),
            'jobs' => (clone $base)->count(),
        ];
    }

    /** Earnings and job count per driver. */
    public function earningsByDriver(CarbonInterface $start, CarbonInterface $end): Collection
    {
        return $this->completed($start, $end)
            ->whereNotNull('driver_id')
            ->selectRaw('driver_id, COUNT(*) as jobs, SUM('.self::revenue().') as revenue')
            ->groupBy('driver_id')
            ->with('driver:id,name')
            ->orderByDesc('revenue')
            ->get();
    }

    /** Bookings and revenue per vehicle type. */
    public function byVehicleType(CarbonInterface $start, CarbonInterface $end): Collection
    {
        return $this->completed($start, $end)
            ->selectRaw('vehicle_type_id, COUNT(*) as jobs, SUM('.self::revenue().') as revenue')
            ->groupBy('vehicle_type_id')
            ->with('vehicleType:id,name')
            ->orderByDesc('jobs')
            ->get();
    }

    /** Top customers by revenue. */
    public function topCustomers(CarbonInterface $start, CarbonInterface $end, int $limit = 10): Collection
    {
        return $this->completed($start, $end)
            ->selectRaw('customer_id, COUNT(*) as jobs, SUM('.self::revenue().') as revenue')
            ->groupBy('customer_id')
            ->with('customer:id,name')
            ->orderByDesc('revenue')
            ->limit($limit)
            ->get();
    }

    /**
     * Top customers for the Review page, but with corporate customers ROLLED UP
     * under their business: every JELD-WEN / LB Foster passenger counts toward the
     * one business line, while private customers stay as themselves. Ranked by
     * revenue. Each row carries a type ('business'|'customer'), an id and a
     * clickable url — a business opens its rebooking breakdown, a private customer
     * their booking history.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function topEntities(CarbonInterface $start, CarbonInterface $end, int $limit = 12): Collection
    {
        return $this->entities($start, $end)->take($limit)->values();
    }

    /**
     * EVERY customer/business active in the period (businesses rolled up), ranked
     * by revenue, each row carrying a 'repeat' flag (2+ bookings in the window).
     * topEntities takes the head of this for the leaderboard; the Review page uses
     * the whole list to count and list repeat customers.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function entities(CarbonInterface $start, CarbonInterface $end): Collection
    {
        $map = $this->corporateNameMap();
        $accounts = \App\Models\CorporateAccount::get(['id', 'name'])->keyBy('id');

        $jobs = $this->completed($start, $end)
            ->with(['customer:id,name,email,phone,corporate_account_id'])
            ->get(['id', 'customer_id', 'corporate_account_id', 'final_price', 'quoted_price', 'meta']);

        $rev = fn (Collection $g) => round($g->sum(fn (Booking $b) => $b->earnedRevenue()), 2);

        // Split corporate bookings (rolled under their business) from private ones.
        $corporate = [];
        $individual = collect();
        foreach ($jobs as $b) {
            $acct = $this->accountIdForBooking($b, $map);
            if ($acct) {
                ($corporate[$acct] ??= collect())->push($b);
            } else {
                $individual->push($b);
            }
        }

        $entities = collect();

        foreach ($corporate as $accountId => $group) {
            $entities->push([
                'type' => 'business',
                'id' => $accountId,
                'name' => $accounts->get($accountId)?->name ?? 'Business',
                'jobs' => $group->count(),
                'revenue' => $rev($group),
                'customers' => $group->pluck('customer_id')->filter()->unique()->count(),
                'repeat' => $group->count() >= 2,
            ]);
        }

        // Merge the SAME private person booked under name variants or separate
        // records (matched by shared email, phone, or title-stripped name).
        foreach ($this->mergeSamePerson($individual) as $person) {
            $entities->push([
                'type' => 'customer',
                'id' => $person['id'],
                'name' => $person['name'],
                'jobs' => $person['jobs']->count(),
                'revenue' => $rev($person['jobs']),
                'customers' => 1,
                'merged' => $person['records'], // >1 when duplicate records were joined
                'repeat' => $person['jobs']->count() >= 2,
            ]);
        }

        return $entities->sortByDesc('revenue')->values();
    }

    /**
     * Group individual bookings so the SAME person counts once, even when they were
     * booked under name variants or separate customer records — e.g. "Karl Walton"
     * and "Dr Karl Walton", or "Richard" and "Richard Mauer" sharing a phone/email.
     * Union-find over three signals: normalised email, phone (international digits),
     * and title-stripped name. Bookings with no customer stay separate.
     *
     * @return array<int, array{id:int, name:string, records:int, jobs:Collection}>
     */
    private function mergeSamePerson(Collection $jobs): array
    {
        // One signal set per customer record.
        $sig = [];
        foreach ($jobs as $b) {
            $cid = (int) ($b->customer_id ?? 0);
            if ($cid === 0 || isset($sig[$cid])) {
                continue;
            }
            $c = $b->customer;
            $sig[$cid] = [
                'email' => $this->normaliseEmail($c?->email),
                'phone' => (string) \App\Support\Phone::wa($c?->phone),
                'name' => $this->normalisePersonName($c?->name),
                'display' => trim((string) ($c?->name)) ?: 'Unknown',
            ];
        }

        // Union-find: any shared signal joins two records into one person.
        $parent = [];
        foreach (array_keys($sig) as $cid) {
            $parent[$cid] = $cid;
        }
        $find = function ($x) use (&$parent, &$find) {
            while ($parent[$x] !== $x) {
                $parent[$x] = $parent[$parent[$x]];
                $x = $parent[$x];
            }

            return $x;
        };
        $seen = ['email' => [], 'phone' => [], 'name' => []];
        foreach ($sig as $cid => $s) {
            foreach (['email', 'phone', 'name'] as $k) {
                $v = $s[$k];
                if ($v === '') {
                    continue;
                }
                if (isset($seen[$k][$v])) {
                    $parent[$find($cid)] = $find($seen[$k][$v]);
                } else {
                    $seen[$k][$v] = $cid;
                }
            }
        }

        // Bucket customer records by their merged root.
        $roots = [];
        foreach (array_keys($sig) as $cid) {
            $roots[$find($cid)][] = $cid;
        }

        $out = [];
        foreach ($roots as $cids) {
            $groupJobs = $jobs->filter(fn (Booking $b) => in_array((int) ($b->customer_id ?? -1), $cids, true))->values();
            $out[] = [
                'id' => $cids[0],
                'name' => $this->bestDisplayName(array_map(fn ($cid) => $sig[$cid]['display'], $cids)),
                'records' => count($cids),
                'jobs' => $groupJobs,
            ];
        }

        // Bookings with no linked customer stand alone — never merged blindly.
        foreach ($jobs->filter(fn (Booking $b) => (int) ($b->customer_id ?? 0) === 0) as $b) {
            $out[] = ['id' => 0, 'name' => $b->customer?->name ?? 'Unknown', 'records' => 1, 'jobs' => collect([$b])];
        }

        return $out;
    }

    /** Lower-case, validated email (blank when not a real email). */
    private function normaliseEmail(?string $email): string
    {
        $email = strtolower(trim((string) $email));

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
    }

    /** Title-stripped, alphanumeric name key (so "Dr Karl Walton" == "Karl Walton"). */
    private function normalisePersonName(?string $name): string
    {
        $n = strtolower(trim((string) $name));
        $n = (string) preg_replace('/^(dr|mr|mrs|ms|miss|prof|professor|sir|dame|lord|lady|rev|mx)\.?\s+/', '', $n);

        return (string) preg_replace('/[^a-z0-9]+/', '', $n);
    }

    /** Pick the clearest display name from a merged person's records. */
    private function bestDisplayName(array $names): string
    {
        $names = array_values(array_filter(array_map('trim', $names)));
        if ($names === []) {
            return 'Unknown';
        }
        $counts = array_count_values($names);
        usort($names, fn ($a, $b) => [$counts[$b], strlen($b)] <=> [$counts[$a], strlen($a)]);

        // Drop a leading title for the label (keep the fuller name otherwise).
        return trim((string) preg_replace('/^(Dr|Mr|Mrs|Ms|Miss|Prof|Professor|Sir|Dame|Lord|Lady|Rev|Mx)\.?\s+/i', '', $names[0]));
    }

    /** Top routes by volume (pickup → destination). */
    public function topRoutes(CarbonInterface $start, CarbonInterface $end, int $limit = 10): Collection
    {
        return $this->completed($start, $end)
            ->selectRaw('pickup_address, destination_address, COUNT(*) as jobs, SUM('.self::revenue().') as revenue')
            ->groupBy('pickup_address', 'destination_address')
            ->orderByDesc('jobs')
            ->limit($limit)
            ->get();
    }

    /**
     * Revenue and job count per calendar month across the period, in date order.
     * Grouped in PHP so it's portable across MySQL and SQLite.
     */
    /**
     * NEW CUSTOMERS PER MONTH — a customer counts as "new" in the month of their
     * FIRST-EVER booking (by journey date, so imported history counts too). Split
     * by the channel of that first booking: the WEBSITE (what Google Ads drives)
     * vs everything else (phone/WhatsApp/repeat/etc.). Each month is lined up with
     * that month's Google Ads spend + conversions (from imported AdMetric rows) and
     * the cost per new web customer — the number that says whether the ads are
     * paying for themselves. Every month in the range is returned, even ones with
     * spend but no new customers (an overspend signal).
     *
     * @return array<int, array<string, mixed>>
     */
    public function newCustomersByMonth(CarbonInterface $start, CarbonInterface $end): array
    {
        $startMonth = $start->copy()->startOfMonth();
        $endMonth = $end->copy()->endOfMonth();

        // Earliest booking per customer, across ALL time, with its source — so a
        // customer whose first booking predates the range is never counted "new".
        $firstByCustomer = Booking::query()
            ->whereNotNull('customer_id')
            ->whereNotNull('pickup_at')
            ->orderBy('pickup_at')
            ->get(['customer_id', 'pickup_at', 'source'])
            ->groupBy('customer_id')
            ->map(fn (Collection $g) => $g->first());

        // Build the complete month series first, so gaps still show.
        $rows = [];
        for ($m = $startMonth->copy(); $m->lte($endMonth); $m->addMonth()) {
            $ym = $m->format('Y-m');
            $rows[$ym] = [
                'month' => $ym,
                'label' => $m->copy()->format('M Y'),
                'new_customers' => 0,
                'web' => 0,
                'other' => 0,
            ];
        }

        foreach ($firstByCustomer as $first) {
            $d = $first->pickup_at;
            if ($d->lt($startMonth) || $d->gt($endMonth)) {
                continue;
            }
            $ym = $d->format('Y-m');
            if (! isset($rows[$ym])) {
                continue;
            }
            $rows[$ym]['new_customers']++;
            if ($first->source === 'web') {
                $rows[$ym]['web']++;
            } else {
                $rows[$ym]['other']++;
            }
        }

        // Google Ads spend + conversions per month, from imported AdMetric rows.
        $ads = \App\Models\AdMetric::query()
            ->whereBetween('date', [$startMonth->copy()->startOfDay(), $endMonth->copy()->endOfDay()])
            ->get(['date', 'spend', 'conversions'])
            ->groupBy(fn ($a) => $a->date->format('Y-m'));

        foreach ($rows as $ym => &$r) {
            $monthAds = $ads->get($ym);
            $spend = round((float) ($monthAds?->sum('spend') ?? 0), 2);
            $r['ad_spend'] = $spend;
            $r['ad_conversions'] = (int) ($monthAds?->sum('conversions') ?? 0);
            // Cost to acquire one new WEB customer — the ads-attributable channel.
            $r['cost_per_web'] = ($r['web'] > 0 && $spend > 0) ? round($spend / $r['web'], 2) : null;
            // And across all new customers, for a looser all-in view.
            $r['cost_per_new'] = ($r['new_customers'] > 0 && $spend > 0) ? round($spend / $r['new_customers'], 2) : null;
        }
        unset($r);

        return array_values($rows);
    }

    public function monthlyRevenue(CarbonInterface $start, CarbonInterface $end): Collection
    {
        $now = now();

        // Pull ALL non-cancelled jobs (incl. upcoming) so each month can show both
        // earned (run) and reserved (booked) figures.
        return $this->scheduled($start, $end)
            ->selectRaw('pickup_at, '.self::revenue().' as revenue')
            ->get()
            ->groupBy(fn ($b) => $b->pickup_at->format('Y-m'))
            ->map(function ($group, $ym) use ($now) {
                $earned = $group->filter(fn ($b) => $b->pickup_at->lte($now));

                return [
                    'month' => $ym,
                    'label' => \Illuminate\Support\Carbon::createFromFormat('Y-m', $ym)->format('M Y'),
                    'jobs' => $earned->count(),
                    'revenue' => round((float) $earned->sum('revenue'), 2),
                    'booked_jobs' => $group->count(),
                    'booked_revenue' => round((float) $group->sum('revenue'), 2),
                ];
            })
            ->sortKeys()
            ->values();
    }

    /**
     * A transparency breakdown of what's actually being counted in the period, so
     * the headline job/revenue figures can be sanity-checked: how many counted
     * jobs, how many are return legs (a return is two legs), how many have no
     * fare, how many share a booking reference (possible duplicates), and how
     * many were excluded as cancelled/no-show.
     *
     * @return array<string, int>
     */
    public function dataHealth(CarbonInterface $start, CarbonInterface $end): array
    {
        $base = $this->completed($start, $end);

        $noPrice = (clone $base)
            ->where(fn ($q) => $q->whereNull('final_price')->orWhere('final_price', '<=', 0))
            ->where(fn ($q) => $q->whereNull('quoted_price')->orWhere('quoted_price', '<=', 0))
            ->count();

        // Booking references that appear more than once in the window.
        $dupeRefs = Booking::query()
            ->whereBetween('pickup_at', [$start, $end])
            ->whereNotNull('external_reference')
            ->where('external_reference', '!=', '')
            ->groupBy('external_reference')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('external_reference');

        return [
            'jobs' => (clone $base)->count(),
            'return_legs' => (clone $base)->where('is_return_leg', true)->count(),
            'no_price' => $noPrice,
            'duplicate_refs' => $dupeRefs->count(),
            'excluded' => Booking::whereIn('status', [BookingStatus::Cancelled->value, BookingStatus::NoShow->value])
                ->whereBetween('pickup_at', [$start, $end])->count(),
        ];
    }

    /** Cancellations/no-shows in the period, and the cancellation rate. */
    public function cancellations(CarbonInterface $start, CarbonInterface $end): array
    {
        $cancelled = Booking::query()
            ->whereIn('status', [BookingStatus::Cancelled->value, BookingStatus::NoShow->value])
            ->whereBetween('pickup_at', [$start, $end])
            ->count();
        $ran = $this->completed($start, $end)->count();
        $total = $cancelled + $ran;

        return [
            'cancelled' => $cancelled,
            'total' => $total,
            'rate_pct' => $total ? round(($cancelled / $total) * 100, 1) : 0.0,
        ];
    }

    /**
     * Money collected vs genuinely still owed for the period.
     *
     * A job counts as COLLECTED if it's marked paid OR its pickup has already
     * passed — because a job that has run has been paid (card up front, cash
     * taken by the driver on the day). "Pending" only means money still to come
     * on a FUTURE job (a cash fare the driver will collect on the pickup day), so
     * OUTSTANDING is limited to not-yet-run, unpaid jobs.
     *
     * @return array{collected: float, outstanding: float}
     */
    public function paymentSplit(CarbonInterface $start, CarbonInterface $end): array
    {
        $now = now();
        $base = $this->scheduled($start, $end); // include future jobs here

        $collected = (float) (clone $base)
            ->where(fn ($q) => $q->where('payment_status', 'paid')->orWhere('pickup_at', '<', $now))
            ->sum(DB::raw(self::revenue()));

        // Unpaid AND still in the future = a cash fare yet to be collected.
        $outstanding = (float) (clone $base)
            ->where('payment_status', '!=', 'paid')
            ->where('pickup_at', '>=', $now)
            ->sum(DB::raw(self::revenue()));

        return ['collected' => round($collected, 2), 'outstanding' => round($outstanding, 2)];
    }

    /** Compare a period against the immediately preceding equal-length period. */
    public function comparison(CarbonInterface $start, CarbonInterface $end): array
    {
        $length = $start->diffInDays($end) + 1;
        $prevEnd = $start->copy()->subDay()->endOfDay();
        $prevStart = $prevEnd->copy()->subDays($length - 1)->startOfDay();

        $current = $this->summary($start, $end);
        $previous = $this->summary($prevStart, $prevEnd);

        return [
            'current' => $current,
            'previous' => $previous,
            'revenue_change_pct' => $this->pctChange($previous['revenue'], $current['revenue']),
            'jobs_change_pct' => $this->pctChange($previous['jobs'], $current['jobs']),
        ];
    }

    private function pctChange(float $from, float $to): ?float
    {
        if ($from == 0.0) {
            return $to > 0 ? 100.0 : null;
        }

        return round((($to - $from) / $from) * 100, 1);
    }

    /**
     * VAT invoices in a date range — the figures for the VAT return. Every booking
     * billed WITH VAT (a requested VAT invoice, or an account job) in the window,
     * with its net / VAT / gross and whether the VAT has been received. Totals and
     * the outstanding-VAT figure are summed at the end.
     *
     * @return array{rows: \Illuminate\Support\Collection, net: float, vat: float, gross: float, vat_received: float, vat_outstanding: float, count: int}
     */
    /**
     * VAT report (directors, 6 Dec 2026): VAT is owed on EVERYTHING that landed in the
     * Ltd's account (Tide) — every customer, VAT invoice or not. It's the VAT inside
     * the money received: received × rate / (1 + rate) (1/6 at 20%).
     *
     * Counted as landing in the Ltd: card payments taken by the Ltd (Square, Tide link),
     * invoice / bank payments, deposits, and jobs marked paid by hand (flagged so the
     * office can check them). NOT counted: money the PVT LTD took (Stripe), cash the
     * driver collected, and account credit (that money was counted when first paid).
     * A VAT customer who paid without the VAT added is settled ("Paid without VAT"):
     * the VAT comes out of what they paid. Only unpaid VAT invoices have VAT to come.
     */
    public function vatInvoices(CarbonInterface $start, CarbonInterface $end): array
    {
        $rate = (float) app(\App\Services\Payments\VatService::class)->rate();
        $inside = fn (float $gross) => round($gross * $rate / (1 + $rate), 2);

        $rows = Booking::query()
            ->where('payment_status', '!=', 'refunded')
            // By the date the booking CAME THROUGH (directors, 6 Dec 2026), not the
            // journey date. ETO imports keep ETO's own "Created at" as created_at.
            ->whereBetween('created_at', [$start, $end])
            ->with(['customer.corporateAccount', 'corporateAccount', 'payments'])
            ->orderBy('created_at')
            ->get()
            ->map(function (Booking $b) use ($inside) {
                [$ltd, $how, $byHand] = $this->moneyIntoLtd($b);
                $isVat = $b->vatInvoiceRequested();
                $cancelled = in_array($b->status, [BookingStatus::Cancelled, BookingStatus::NoShow], true);
                if ($ltd <= 0.009 && (! $isVat || $cancelled || $b->fareGross() === null)) {
                    return null; // nothing landed in the Ltd and nothing VAT still to come
                }
                $gross = $isVat ? round((float) (($b->fareVatBreakdown() ?? [])['gross'] ?? 0), 2) : round((float) ($b->amountPayable() ?? 0), 2);
                $full = $ltd >= $gross - 0.01;
                $settled = $full || $b->fareIsPaid() || $cancelled;
                $status = ! $isVat ? 'no_vat_invoice'
                    : ($full ? 'paid' : ($settled ? 'paid_no_vat' : ($ltd > 0 ? 'part' : 'unpaid')));
                $owed = ($isVat && ! $settled) ? round($gross - $ltd, 2) : 0.0;

                return [
                    'id' => $b->id,
                    'reference' => $b->reference,
                    'date' => $b->created_at,
                    'journey' => $b->pickup_at,
                    'company' => $b->customer?->corporateAccount?->name ?: $b->bookerName(),
                    'vat_invoice' => $isVat,
                    'how' => $how,
                    'by_hand' => $byHand,
                    'net' => $isVat ? round((float) (($b->fareVatBreakdown() ?? [])['net'] ?? 0), 2) : round($gross - $inside($gross), 2),
                    'vat' => $isVat ? round((float) (($b->fareVatBreakdown() ?? [])['vat'] ?? 0), 2) : $inside($gross),
                    'gross' => $gross,
                    'received' => $ltd,
                    'vat_due' => $inside($ltd),
                    'absorbed' => $status === 'paid_no_vat' ? round($gross - $ltd, 2) : 0.0,
                    'still_owed' => $owed,
                    'vat_outstanding' => $inside($owed),
                    'status' => $status,
                    'paid' => in_array($status, ['paid', 'paid_no_vat', 'no_vat_invoice'], true),
                ];
            })
            ->filter()
            ->values();

        $vatRows = $rows->where('vat_invoice', true);

        return [
            'rows' => $rows,
            'net' => round($vatRows->sum('net'), 2),
            'vat' => round($vatRows->sum('vat'), 2),
            'gross' => round($vatRows->sum('gross'), 2),
            'received' => round($rows->sum('received'), 2),
            'received_vat_customers' => round($vatRows->sum('received'), 2),
            'received_other_customers' => round($rows->where('vat_invoice', false)->sum('received'), 2),
            'vat_received' => round($rows->sum('vat_due'), 2),
            'vat_outstanding' => round($rows->sum('vat_outstanding'), 2),
            'absorbed' => round($rows->sum('absorbed'), 2),
            'absorbed_count' => $rows->where('status', 'paid_no_vat')->count(),
            'by_hand_count' => $rows->where('by_hand', true)->count(),
            'still_owed' => round($rows->sum('still_owed'), 2),
            'count' => $rows->count(),
        ];
    }

    /**
     * Money from this booking that landed in the Ltd: [amount, how, marked-by-hand].
     *
     * @return array{0: float, 1: string, 2: bool}
     */
    private function moneyIntoLtd(Booking $b): array
    {
        $history = (array) ($b->meta['square_payment']['history'] ?? (! empty($b->meta['square_payment']) ? [$b->meta['square_payment']] : []));
        $entity = collect($history)->pluck('entity')->filter()->last() ?? ($b->meta['billing_entity'] ?? 'transfers');
        if ($entity === 'chauffeurs') {
            return [0.0, 'Stripe (PVT LTD)', false]; // the sister company took it
        }

        // The itemised ledger, when there is one: card / invoice lines, never cash or credit.
        if ($b->payments->isNotEmpty()) {
            $lines = $b->payments->where('status', 'paid')
                ->reject(fn ($p) => $p->method === 'cash' || ! empty($p->meta['credit']));
            $hows = $lines->map(fn ($p) => $p->method === 'account' ? 'Invoice / bank' : ($p->tide_payment_link ? 'Tide link' : 'Card'))->unique()->implode(' + ');

            return [round((float) $lines->sum('amount'), 2), $hows ?: '—', false];
        }

        $online = collect($history)->reject(fn ($h) => str_starts_with((string) ($h['id'] ?? ''), 'MANUAL-'));
        $manual = collect($history)->filter(fn ($h) => str_starts_with((string) ($h['id'] ?? ''), 'MANUAL-'));
        $amount = (float) $online->sum('amount');
        $how = $amount > 0 ? 'Card (Square, Ltd)' : '';
        $byHand = false;
        if ($manual->isNotEmpty()) {
            $amount += (float) $manual->sum('amount');
            $how = trim($how.' + marked paid by hand', ' +');
            $byHand = true;
        }
        $deposit = ! empty($b->meta['deposit']['paid']) && empty($b->meta['deposit']['from_credit']) ? $b->depositPaidAmount() : 0.0;
        if ($deposit > 0) {
            $amount += $deposit;
            $how = trim($how.' + deposit', ' +');
        }
        // Marked paid with no amount recorded, on a non-cash job: the fare, flagged to check.
        $method = $b->payment_method?->value ?? (string) $b->payment_method;
        if ($amount <= 0.009 && $b->payment_status === 'paid' && $method !== 'cash') {
            $amount = (float) ($b->fareGross() ?? 0);
            $how = 'Marked paid by hand';
            $byHand = true;
        }

        return [round(min($amount, (float) ($b->amountPayable() ?? $amount) + (float) $b->extraChargesTotal()), 2), $how ?: '—', $byHand];
    }
}
