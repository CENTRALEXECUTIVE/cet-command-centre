<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Driver payroll overview (admin): for a month, every job's driver pay grouped
 * per driver — total pay, what's been handed over, and what's still owed — plus
 * completed jobs that don't have a pay amount set yet so nothing is missed.
 * All figures come from each booking's payroll block (set on the booking page).
 */
class PayrollController extends Controller
{
    /**
     * End-of-day cash & pay reconciliation for one day. Shows, per driver, the
     * cash they collected from customers (which they hold), what the job pays
     * them, and the single NET figure that settles up:
     *
     *   net = pay − cash in hand − already paid + card tips owed
     *
     * A positive net is money the business hands the driver; a negative net is
     * cash the driver hands back (they collected more than their pay). So at the
     * end of a shift every driver settles to exactly their earnings.
     */
    public function daily(Request $request): View
    {
        abort_unless($request->user()->isAdmin(), 403);

        $date = $request->query('date');
        $day = ($date ? Carbon::createFromFormat('Y-m-d', $date, config('app.timezone')) : now())->startOfDay();
        $end = $day->copy()->endOfDay();

        $jobs = Booking::with(['driver', 'customer', 'tipEntries', 'calendarEvent', 'calendarEvents', 'linkedBooking.calendarEvents'])
            ->whereBetween('pickup_at', [$day, $end])
            ->where(fn ($q) => $q
                ->whereNotIn('status', [BookingStatus::Cancelled->value, BookingStatus::NoShow->value])
                ->orWhereNotNull('meta->cancellation->fee')) // charged cancellations still pay the driver
            ->orderBy('pickup_at')
            ->get();

        $drivers = $jobs
            ->filter(fn (Booking $b) => $b->driver_id || $b->driverPay() !== null || $b->driverSettledByCustomer())
            ->groupBy(fn (Booking $b) => $b->payrollDriverName())
            ->map(function ($group, $name) {
                $pay = round($group->sum(fn (Booking $b) => $b->driverPay() ?? 0), 2);
                $cash = round($group->sum(fn (Booking $b) => $b->driverSettledByCustomer() ? ($b->cashDueToDriver() ?? 0) : 0), 2);
                $paid = round($group->sum(fn (Booking $b) => $b->driverPaidAmount()), 2);
                // Only card tips NOT yet paid out are still owed in the net settle-up.
                $cardTips = round($group->sum(fn (Booking $b) => $b->cardTipsRemaining()), 2);

                return [
                    'name' => $name,
                    'jobs' => $group->values(),
                    'count' => $group->count(),
                    'pay' => $pay,
                    'cash' => $cash,
                    'card_tips' => $cardTips,
                    'net' => round($pay - $cash - $paid + $cardTips, 2), // + business owes / − driver owes
                ];
            })
            ->sortByDesc('count')->values();

        return view('admin.payroll.daily', [
            'day' => $day,
            'drivers' => $drivers,
            'totals' => [
                'jobs' => $jobs->count(),
                'cash_collected' => round($drivers->sum('cash'), 2),
                'to_pay_out' => round($drivers->sum(fn ($d) => max(0, $d['net'])), 2),
                'to_collect_back' => round($drivers->sum(fn ($d) => max(0, -$d['net'])), 2),
                'card_tips' => round($drivers->sum('card_tips'), 2),
            ],
        ]);
    }

    /**
     * Payroll for a period: the jobs in it and ONE row per payee (driver name),
     * extra-car pay folded in. Shared by the page and the CSV export so the two
     * can never disagree.
     *
     * @return array{0: \Illuminate\Support\Collection, 1: \Illuminate\Support\Collection}
     */
    private function payrollFor(Carbon $start, Carbon $end): array
    {

        $bookings = Booking::with(['driver.driverProfile.defaultVehicle', 'customer', 'airport', 'tipEntries', 'calendarEvent', 'calendarEvents', 'linkedBooking.calendarEvents'])
            ->whereBetween('pickup_at', [$start, $end])
            ->where(fn ($q) => $q
                ->whereNotIn('status', [BookingStatus::Cancelled->value])
                ->orWhereNotNull('meta->cancellation->fee')) // charged cancellations still pay the driver
            ->orderBy('pickup_at')
            ->get();

        // A job is relevant to payroll if it has pay set OR carries a tip.
        $relevant = $bookings->filter(fn (Booking $b) => $b->driverPay() !== null || $b->tipsTotal() > 0);

        // ONE row per driver NAME. A driver who also runs an extra car on a
        // multi-car job is NOT split into a separate "extra car" section — their
        // extra-car pay is folded into their own named row, so each person shows
        // once with everything they're owed.
        $blank = fn (string $name) => [
            'name' => $name, 'driver_id' => null, 'phone' => null, 'reg' => null,
            'jobs' => collect(), 'car_jobs' => collect(),
            'pay' => 0.0, 'paid' => 0.0, 'remaining' => 0.0, 'tips' => 0.0, 'card_tips_owed' => 0.0,
            'offset_jobs' => collect(), 'offset' => 0.0, 'net' => 0.0,
        ];

        $rows = [];
        // Group by the PAYEE — so a job whose fee is routed to Kash lands in
        // Kash's card, not the driver who actually drove it.
        foreach ($relevant->groupBy(fn (Booking $b) => $b->payrollPayeeName()) as $name => $jobs) {
            // Link the card to a driver directory by the card NAME (the payee),
            // so a payee card points at the payee — not the sub-driver.
            $byName = \App\Models\User::where('role', \App\Enums\UserRole::Driver->value)
                ->where('name', $name)->with('driverProfile.defaultVehicle')->first();
            $leadDriver = $byName ?: $jobs->pluck('driver')->filter()->first();
            $rows[$name] = array_merge($blank($name), [
                'driver_id' => $leadDriver?->id,
                'phone' => $leadDriver?->phone,
                // The payee/driver's reg (their default vehicle), else the first job's.
                'reg' => ($byName?->driverProfile?->defaultVehicle?->registration
                    ? strtoupper($byName->driverProfile->defaultVehicle->registration)
                    : $jobs->map->driverVehicleReg()->filter()->first()),
                'jobs' => $jobs->values(),
                'pay' => round($jobs->sum(fn (Booking $b) => $b->driverPay()), 2),
                'paid' => round($jobs->sum(fn (Booking $b) => $b->driverPaidAmount() + $b->cardTipsPaid()), 2),
                // Owed = job pay still due PLUS card tips not yet paid out — the tip
                // is part of the driver's earnings for the job.
                'remaining' => round($jobs->sum(fn (Booking $b) => ($b->driverPayRemaining() ?? 0) + $b->cardTipsRemaining()), 2),
                'tips' => round($jobs->sum(fn (Booking $b) => $b->tipsTotal()), 2),
                'card_tips_owed' => round($jobs->sum(fn (Booking $b) => $b->cardTipsRemaining()), 2),
            ]);
        }

        // Extra cars → fold into the same-named driver's row (create one if the
        // driver only ran extra cars this month).
        foreach ($bookings as $b) {
            foreach ($b->extraDrivers() as $d) {
                if (($d['pay'] ?? null) === null) {
                    continue; // no pay figure set yet
                }
                $name = $this->extraCarPayee($d, $rows);
                $rows[$name] ??= $blank($name);
                $pay = (float) ($d['pay'] ?? 0);
                $paid = (float) ($d['paid'] ?? 0);
                $rows[$name]['car_jobs'] = $rows[$name]['car_jobs']->push([
                    'booking' => $b, 'entry' => $d, 'car' => $b->extraDriverCarNumber($d['token'] ?? ''),
                ]);
                $rows[$name]['pay'] = round($rows[$name]['pay'] + $pay, 2);
                $rows[$name]['paid'] = round($rows[$name]['paid'] + $paid, 2);
                $rows[$name]['remaining'] = round($rows[$name]['remaining'] + max(0, $pay - $paid), 2);
                // Best-effort link to the driver's directory when they only ran
                // extra cars (no lead job to borrow the id from).
                if (! $rows[$name]['driver_id']) {
                    $match = \App\Models\User::where('role', \App\Enums\UserRole::Driver->value)
                        ->where('name', $name)->with('driverProfile.defaultVehicle')->first();
                    $rows[$name]['driver_id'] = $match?->id;
                    $rows[$name]['phone'] = $rows[$name]['phone'] ?: $match?->phone;
                    $matchReg = $match?->driverProfile?->defaultVehicle?->registration;
                    $rows[$name]['reg'] = $rows[$name]['reg']
                        ?: (strtoupper(trim((string) ($matchReg ?: ($d['reg'] ?? '')))) ?: null);
                }
            }
        }

        // A partner company we pay (Silverline) that ALSO owes us for cover jobs: what it
        // owes is taken off what we pay it, and listed on its statement (18 Dec 2026).
        $openCover = self::openCoverJobs();
        foreach ($rows as $name => $row) {
            $owed = $openCover->filter(fn (Booking $b) => Booking::sameCompany($b->coverFor()['name'] ?? '', $name))->values();
            $rows[$name]['offset_jobs'] = $owed;
            $rows[$name]['offset'] = round($owed->sum(fn (Booking $b) => (float) ($b->coverForAmount() ?? 0)), 2);
            $rows[$name]['net'] = round($rows[$name]['remaining'] - $rows[$name]['offset'], 2);
        }

        $drivers = collect(array_values($rows))->sortByDesc('remaining')->values();

        return [$bookings, $drivers];
    }

    /**
     * Which payroll card an extra car's pay belongs on. Matched on the PHONE
     * (last 10 digits, like the driver app) before the name, so "Majid" typed on
     * an extra car lands on Majid Ali's card instead of a separate one
     * (directors, 13 Dec 2026). Falls back to the full-name resolver, then the
     * typed name.
     *
     * @param  array<string, mixed>  $entry
     * @param  array<string, array<string, mixed>>  $rows
     */
    private function extraCarPayee(array $entry, array $rows): string
    {
        $name = trim((string) ($entry['name'] ?? '')) ?: 'Extra driver';
        $tail = fn (?string $p) => substr(preg_replace('/\D+/', '', (string) $p), -10);
        $phone = $tail($entry['phone'] ?? null);

        if (strlen($phone) === 10) {
            foreach ($rows as $key => $row) {
                if ($tail($row['phone'] ?? null) === $phone) {
                    return (string) $key;
                }
            }
            $user = \App\Models\User::where('role', \App\Enums\UserRole::Driver->value)->whereNotNull('phone')->get(['id', 'name', 'phone'])
                ->first(fn ($u) => $tail($u->phone) === $phone);
            if ($user) {
                return $user->name;
            }
        }

        if (isset($rows[$name])) {
            return $name;
        }

        return Booking::resolveDriverFullName($name) ?? $name;
    }

    /**
     * Resolve the payroll period as a DATE RANGE. A from+to range wins; a legacy
     * ?month= is accepted and converted to that month's range; otherwise it defaults
     * to the current month shown as a from/to range. Always returns a range — the
     * payroll view only offers a date range, never a bare month.
     *
     * @return array{0: Carbon, 1: Carbon, 2: array<string,string>, 3: string}
     */
    private function resolvePeriod(Request $request): array
    {
        $tz = config('app.timezone');
        $from = $request->input('from');
        $to = $request->input('to');
        $month = $request->input('month');

        if ($from && $to) {
            try {
                $start = Carbon::createFromFormat('Y-m-d', $from, $tz)->startOfDay();
                $end = Carbon::createFromFormat('Y-m-d', $to, $tz)->endOfDay();
            } catch (\Throwable) {
                $start = now($tz)->startOfMonth();
                $end = $start->copy()->endOfMonth();
            }
        } else {
            if ($month) {
                // Legacy ?month= links still open that month's range.
                $start = rescue(fn () => Carbon::createFromFormat('Y-m', $month, $tz), now($tz))->startOfMonth();
                $end = $start->copy()->endOfMonth();
            } else {
                // Default (directors, 8 Nov 2026): THIS week, Monday to Sunday (UK).
                // Change the dates on the page for any other range.
                $start = now($tz)->startOfWeek(Carbon::MONDAY)->startOfDay();
                $end = $start->copy()->addDays(6)->endOfDay();
            }
        }
        if ($end->lt($start)) {
            [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
        }

        return [
            $start, $end,
            ['from' => $start->format('Y-m-d'), 'to' => $end->format('Y-m-d')],
            $start->format('d M Y').' – '.$end->format('d M Y'),
        ];
    }

    /**
     * Mark EVERY job owed to one driver (payee) in the period as paid, in a single
     * click — settles each job's pay remaining + any card tip owed. Saves the office
     * clicking each booking individually.
     */
    /** Cover jobs another company hasn't paid us for yet (every date, cancelled left out). */
    private static function openCoverJobs(): \Illuminate\Support\Collection
    {
        return Booking::whereNotNull('meta->cover_for')
            ->where('status', '!=', BookingStatus::Cancelled->value)
            ->orderBy('pickup_at')->get()
            ->filter(fn (Booking $b) => $b->isCoverJob() && ! $b->isCoverPaid() && (float) ($b->coverForAmount() ?? 0) > 0)
            ->values();
    }

    public function markDriverPaid(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'payee' => ['required', 'string', 'max:120'],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'month' => ['nullable', 'string', 'max:7'],
        ]);
        [$start, $end, $periodParam] = $this->resolvePeriod($request);

        $jobs = Booking::whereBetween('pickup_at', [$start, $end])
            ->where(fn ($q) => $q->whereNotIn('status', [BookingStatus::Cancelled->value])->orWhereNotNull('meta->cancellation->fee'))
            ->get()
            ->filter(fn (Booking $b) => $b->payrollPayeeName() === $data['payee']);

        $count = 0;
        $total = 0.0;
        foreach ($jobs as $job) {
            $settled = $job->settleDriverPayOwed($request->user()->name);
            if ($settled > 0) {
                $count++;
                $total += $settled;
            }
        }

        // Extra cars on this payee's card (folded in by payrollFor) are paid too —
        // "Mark all paid" left Majid's Car 2 (£297) owed (directors, 13 Dec 2026).
        [, $drivers] = $this->payrollFor($start, $end);
        $card = $drivers->firstWhere('name', $data['payee']);
        foreach (($card['car_jobs'] ?? collect()) as $c) {
            $token = (string) ($c['entry']['token'] ?? '');
            $owed = $token !== '' ? ($c['booking']->extraDriverPayRemaining($token) ?? 0) : 0;
            if ($owed > 0) {
                $c['booking']->recordExtraDriverPayment($token, $owed, $request->user()->name, 'Mark all paid (payroll)');
                $count++;
                $total += $owed;
            }
        }

        // Settle what the company owes us against this payment: its cover jobs are marked
        // paid by offset, oldest first, up to what we were paying it (never beyond).
        $offsetTotal = 0.0;
        $offsetRefs = [];
        if ($total > 0) {
            foreach ((self::openCoverJobs())->filter(fn (Booking $b) => Booking::sameCompany($b->coverFor()['name'] ?? '', $data['payee'])) as $cj) {
                $amt = (float) ($cj->coverForAmount() ?? 0);
                if ($amt <= 0 || $offsetTotal + $amt > $total + 0.001) {
                    continue;
                }
                $cj->markCoverPaid(['amount' => $amt, 'provider' => 'offset',
                    'reference' => 'Taken off '.$data['payee'].' driver pay by '.$request->user()->name]);
                $offsetTotal += $amt;
                $offsetRefs[] = $cj->reference;
            }
        }

        return redirect()->to(route('payroll.index', $periodParam).'#driver-'.\Illuminate\Support\Str::slug($data['payee']))
            ->with('status', $count === 0
                ? "Nothing outstanding for {$data['payee']} in this period."
                : 'Marked £'.number_format($total, 2)." paid across {$count} job(s) for {$data['payee']}."
                    .($offsetTotal > 0 ? ' Less £'.number_format($offsetTotal, 2).' they owed us ('.implode(', ', $offsetRefs).'), now settled: pay them £'.number_format($total - $offsetTotal, 2).'.' : ''));
    }

    /**
     * CSV of the payroll for the chosen period (same figures as the page): one
     * line per job per payee, then a totals line per driver and a grand total.
     */
    public function export(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        [$start, $end, $periodParam] = $this->resolvePeriod($request);
        [, $drivers] = $this->payrollFor($start, $end);
        $tz = config('app.timezone');
        $money = fn ($v) => $v === null ? '' : number_format((float) $v, 2, '.', '');
        $filename = 'cet-payroll-'.$periodParam['from'].'-to-'.$periodParam['to'].'.csv';

        return response()->streamDownload(function () use ($drivers, $tz, $money) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Driver', 'Date', 'Time', 'Ref', 'From', 'To', 'Vehicle', 'Status', 'Fare', 'Paid into', 'Driver pay', 'Paid', 'Remaining', 'Tips']);
            foreach ($drivers as $d) {
                foreach ($d['jobs'] as $b) {
                    $at = $b->pickup_at?->copy()->setTimezone($tz);
                    fputcsv($out, [
                        $d['name'], $at?->format('Y-m-d'), $at?->format('H:i'),
                        $b->external_reference ?: $b->reference,
                        $b->pickup_address, $b->destination_address,
                        $b->displayVehicleType(), $b->status?->label(),
                        $money($b->fareAmount()), $b->moneyAccount()['label'] ?? '',
                        $money($b->driverPay()), $money($b->driverPaidAmount() + $b->cardTipsPaid()),
                        $money(($b->driverPayRemaining() ?? 0) + $b->cardTipsRemaining()), $money($b->tipsTotal()),
                    ]);
                }
                foreach ($d['car_jobs'] as $c) {
                    $b = $c['booking'];
                    $e = $c['entry'];
                    $at = $b->pickup_at?->copy()->setTimezone($tz);
                    $pay = (float) ($e['pay'] ?? 0);
                    $paid = (float) ($e['paid'] ?? 0);
                    fputcsv($out, [
                        $d['name'], $at?->format('Y-m-d'), $at?->format('H:i'),
                        ($b->external_reference ?: $b->reference).' (extra car '.($c['car'] ?? '').')',
                        $b->pickup_address, $b->destination_address, $b->displayVehicleType(), $b->status?->label(),
                        '', $b->moneyAccount()['label'] ?? '',
                        $money($pay), $money($paid), $money(max(0, $pay - $paid)), '',
                    ]);
                }
                fputcsv($out, [$d['name'].' TOTAL', '', '', '', '', '', '', '', '', '',
                    $money($d['pay']), $money($d['paid']), $money($d['remaining']), $money($d['tips'])]);
            }
            fputcsv($out, ['ALL DRIVERS TOTAL', '', '', '', '', '', '', '', '', '',
                $money($drivers->sum('pay')), $money($drivers->sum('paid')), $money($drivers->sum('remaining')), $money($drivers->sum('tips'))]);
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function index(Request $request): View
    {
        abort_unless($request->user()->isAdmin(), 403);

        // Always a DATE RANGE — the payroll view no longer offers a bare month.
        [$start, $end, $periodParam, $rangeLabel] = $this->resolvePeriod($request);
        [$bookings, $drivers] = $this->payrollFor($start, $end);

        // Totals come from ALL drivers (the tiles always show the full picture).
        $totals = [
            'pay' => round($drivers->sum('pay'), 2),
            'paid' => round($drivers->sum('paid'), 2),
            'remaining' => round($drivers->sum('remaining'), 2),
            'tips' => round($drivers->sum('tips'), 2),
            'card_tips_owed' => round($drivers->sum('card_tips_owed'), 2),
        ];

        // Tapping a tile filters the driver list to that category.
        $filter = in_array($request->query('filter'), ['paid', 'owed', 'tips'], true)
            ? $request->query('filter') : 'all';
        $shown = match ($filter) {
            'paid' => $drivers->filter(fn ($d) => $d['paid'] > 0)->values(),
            'owed' => $drivers->filter(fn ($d) => $d['remaining'] > 0)->values(),
            'tips' => $drivers->filter(fn ($d) => $d['tips'] > 0)->values(),
            default => $drivers,
        };

        // Jobs that have RUN with no pay set yet — the "don't forget these" list.
        // Uses the same "has run" rule as the completed count (pickup passed, not
        // cancelled/no-show) rather than status === Complete, because the office
        // works off the calendar and rarely hand-marks a job Complete — so this
        // now surfaces EVERY job still needing a pay amount, matching "still to pay".
        // Every completed job that still needs a pay figure — the "fill these in"
        // list. Cash jobs settle with the driver directly (customer pays them on
        // the day) so they never need a figure and are excluded. We DON'T require
        // a driver to be assigned: pre-Command-Centre imports often have no driver
        // yet, and the office still wants to fill their pay in (they show as
        // "Unassigned" and can be opened to attach a driver).
        $missingPay = $bookings
            ->filter(fn (Booking $b) => $b->driverPay() === null
                && ! $b->driverSettledByCustomer()
                && $b->status !== BookingStatus::NoShow
                && $b->pickup_at && $b->pickup_at->lte(now()))
            ->sortBy('pickup_at')
            ->values();

        // Month coverage: jobs that have actually RUN this month (completed) —
        // the SAME definition the Review page uses: non-cancelled, non-no-show,
        // pickup already passed. Then how many of those the driver's been PAID IN
        // FULL. Upcoming jobs don't count — you pay a driver after the job runs.
        $completed = $bookings->filter(fn (Booking $b) => $b->status !== BookingStatus::NoShow
            && $b->pickup_at && $b->pickup_at->lte(now()));
        $completedCount = $completed->count();
        // A driver is "paid" for a job when it's a cash job (settled with the
        // customer directly) OR pay is set and nothing remains.
        $paidCount = $completed
            ->filter(fn (Booking $b) => $b->driverSettledByCustomer()
                || ($b->driverPay() !== null && ($b->driverPayRemaining() ?? 1) <= 0))
            ->count();

        return view('admin.payroll.index', [
            'month' => $start,
            'rangeLabel' => $rangeLabel,
            'periodParam' => $periodParam,
            'drivers' => $shown,
            'filter' => $filter,
            'missingPay' => $missingPay,
            'totals' => $totals,
            'completedCount' => $completedCount,
            'paidCount' => $paidCount,
            'squareStatus' => app(\App\Services\Payments\SquareTipService::class)->status(),
        ]);
    }
}
