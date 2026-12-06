<?php

namespace App\Http\Controllers;

use App\Services\Reporting\AdsDashboardService;
use App\Services\Reporting\ReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Revenue & marketing reports (admin): earnings by driver, top routes, bookings
 * by vehicle type, period comparison, and the Google Ads dashboard.
 */
class ReportController extends Controller
{
    public function __construct(
        private readonly ReportService $reports,
        private readonly AdsDashboardService $ads,
    ) {}

    public function revenue(Request $request): View
    {
        [$start, $end] = $this->range($request);

        return view('reports.revenue', [
            'start' => $start,
            'end' => $end,
            'comparison' => $this->reports->comparison($start, $end),
            'byDriver' => $this->reports->earningsByDriver($start, $end),
            'byVehicle' => $this->reports->byVehicleType($start, $end),
            'topRoutes' => $this->reports->topRoutes($start, $end),
        ]);
    }

    public function profit(Request $request): View
    {
        // Always a DATE RANGE. A from/to range is used as given; a legacy ?month= is
        // converted to that month's range; otherwise it defaults to the current
        // month shown as a range. No bare-month view.
        $tz = config('app.timezone');
        $startQ = $request->date('start');
        $endQ = $request->date('end');
        $month = $request->query('month');

        if ($startQ || $endQ) {
            $start = ($startQ ?? $endQ)->copy()->startOfDay();
            $end = ($endQ ?? $startQ)->copy()->endOfDay();
        } else {
            $start = ($month ? rescue(fn () => Carbon::createFromFormat('Y-m', $month, $tz), now($tz)) : now($tz))->startOfMonth();
            $end = $start->copy()->endOfMonth();
        }
        if ($end->lt($start)) {
            [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
        }

        return view('reports.profit', [
            'rangeStart' => $start,
            'rangeEnd' => $end,
            'data' => $this->reports->profit($start, $end),
            'trend' => $this->reports->profitTrend(12),
        ]);
    }

    /**
     * Money owed — what payroll still has to pay drivers and what's outstanding on
     * corporate-account invoices, for a date range (default: this month to date).
     */
    public function owed(Request $request): View
    {
        $startQ = $request->date('start');
        $endQ = $request->date('end');
        $start = ($startQ ?: now()->startOfMonth())->copy()->startOfDay();
        $end = ($endQ ?: now())->copy()->endOfDay();
        if ($end->lt($start)) {
            [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
        }

        return view('reports.owed', [
            'rangeStart' => $start,
            'rangeEnd' => $end,
            'data' => $this->reports->moneyOwed($start, $end),
        ]);
    }

    /** One business in detail — its customers, repeat clients and spend. */
    public function business(Request $request, \App\Models\CorporateAccount $account): View
    {
        abort_unless($request->user()->isAdmin(), 403);

        $customers = $this->reports->businessCustomers($account->id);

        return view('reports.business', [
            'account' => $account,
            'customers' => $customers,
            'totals' => [
                'bookings' => $customers->sum('bookings'),
                'revenue' => round($customers->sum('revenue'), 2),
                'customers' => $customers->count(),
                'repeat_customers' => $customers->where('repeat', true)->count(),
            ],
        ]);
    }

    public function ads(Request $request): View
    {
        [$start, $end] = $this->range($request);

        return view('reports.ads', [
            'start' => $start,
            'end' => $end,
            'data' => $this->ads->forPeriod($start, $end),
        ]);
    }

    /**
     * Google Ads OFFLINE CONVERSIONS: every real booking that carries a Google
     * click ID (gclid), as a CSV in Google's import template, so Google Ads can
     * credit actual bookings and their real fare to the keyword/ad that won them
     * — not just the calls and web events it tracks itself. Upload in Google Ads:
     * Goals → Conversions → Uploads (conversion action "CET completed booking",
     * source "Import → conversions from clicks"). No customer details included.
     */
    public function offlineConversions(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        [$start, $end] = $this->range($request);
        $tz = config('app.timezone');

        $bookings = \App\Models\Booking::query()
            ->whereBetween('created_at', [$start->copy()->startOfDay(), $end->copy()->endOfDay()])
            ->whereNotIn('status', ['cancelled', 'no_show'])
            ->orderBy('created_at')
            ->get()
            ->filter(fn ($b) => filled($b->meta['marketing']['gclid'] ?? null));

        $name = 'google-ads-offline-conversions-'.$start->format('Ymd').'-'.$end->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($bookings, $tz) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Parameters:TimeZone='.$tz]);
            fputcsv($out, ['Google Click ID', 'Conversion Name', 'Conversion Time', 'Conversion Value', 'Conversion Currency']);
            foreach ($bookings as $b) {
                $value = (float) ($b->amountPayable() ?? 0);
                foreach ($b->tripBookings() as $leg) {
                    if (! $leg->is($b) && $leg->is_return_leg) {
                        $value += (float) ($leg->amountPayable() ?? 0); // the whole trip's value
                    }
                }
                if ($b->is_return_leg) {
                    continue; // counted once, on the outbound
                }
                fputcsv($out, [
                    $b->meta['marketing']['gclid'],
                    'CET completed booking',
                    $b->created_at->copy()->timezone($tz)->format('Y-m-d H:i:s'),
                    number_format($value, 2, '.', ''),
                    'GBP',
                ]);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv']);
    }

    /**
     * New customers per month vs Google Ads spend — so the office can see how many
     * genuinely new customers each month brought and what the ads cost to win them.
     * Defaults to the last 12 months when no range is given.
     */
    /**
     * Bookings by source, week by week (directors, 12 Nov 2026): how each booking
     * came in (website / phone / WhatsApp / email / corporate portal) and how the
     * customer heard about us, with a marker at the week Google Ads were paused
     * (4 Nov 2026) — so the effect of stopping ads, and of social/SEO, is visible.
     * A return counts as one booking (the return leg is skipped); revenue is every
     * leg's fare. Cancelled and no-show bookings are left out.
     */
    public function sources(Request $request): View
    {
        $adsOff = Carbon::parse((string) config('cet.ads_paused_on', '2026-11-04'), config('app.timezone'));
        $start = ($request->date('start') ?? $adsOff->copy()->subWeeks(10))->startOfWeek();
        $end = ($request->date('end') ?? now())->endOfDay();

        $channelLabels = ['website' => 'Website', 'phone' => 'Phone', 'whatsapp' => 'WhatsApp', 'email' => 'Email',
            'portal' => 'Corporate portal', 'repeat' => 'Repeat / direct', 'other' => 'Other'];
        $channelOf = function (\App\Models\Booking $b): string {
            $told = $b->meta['enquiry_source'] ?? null;
            if (is_string($told) && $told !== '') {
                return $told;
            }

            return match ((string) $b->source) {
                'web' => 'website', 'portal' => 'portal', 'email' => 'email', 'whatsapp' => 'whatsapp',
                default => 'phone',
            };
        };

        $bookings = \App\Models\Booking::query()
            ->whereBetween('created_at', [$start, $end])
            ->whereNotIn('status', [\App\Enums\BookingStatus::Cancelled, \App\Enums\BookingStatus::NoShow])
            ->get(['id', 'source', 'meta', 'quoted_price', 'created_at', 'is_return_leg', 'status']);

        $weeks = [];
        for ($w = $start->copy(); $w->lte($end); $w->addWeek()) {
            $weeks[$w->toDateString()] = ['start' => $w->copy(), 'bookings' => 0, 'revenue' => 0.0,
                'channels' => array_fill_keys(array_keys($channelLabels), 0), 'ads_off' => $adsOff->between($w, $w->copy()->endOfWeek())];
        }
        $heard = [];
        $heardSince = [];
        foreach ($bookings as $b) {
            $k = $b->created_at->copy()->timezone(config('app.timezone'))->startOfWeek()->toDateString();
            if (! isset($weeks[$k])) {
                continue;
            }
            $weeks[$k]['revenue'] += (float) $b->quoted_price;
            if ($b->is_return_leg) {
                continue;
            }
            $weeks[$k]['bookings']++;
            $ch = $channelOf($b);
            $weeks[$k]['channels'][isset($channelLabels[$ch]) ? $ch : 'other']++;
            $label = \App\Models\Booking::heardAboutLabel($b->heardAboutKey());
            $heard[$label] = ($heard[$label] ?? 0) + 1;
            if ($b->created_at->gte($adsOff)) {
                $heardSince[$label] = ($heardSince[$label] ?? 0) + 1;
            }
        }
        arsort($heard);

        $before = array_filter($weeks, fn ($w) => $w['start']->copy()->endOfWeek()->lt($adsOff));
        $after = array_filter($weeks, fn ($w) => $w['start']->gte($adsOff->copy()->startOfWeek()->addWeek()));
        $avg = fn (array $ws, string $f) => $ws ? round(array_sum(array_column($ws, $f)) / count($ws), 1) : null;

        return view('reports.sources', [
            'start' => $start, 'end' => $end, 'adsOff' => $adsOff,
            'weeks' => array_reverse($weeks), 'channelLabels' => $channelLabels,
            'heard' => $heard, 'heardSince' => $heardSince,
            'summary' => [
                'before_bookings' => $avg($before, 'bookings'), 'after_bookings' => $avg($after, 'bookings'),
                'before_revenue' => $avg($before, 'revenue'), 'after_revenue' => $avg($after, 'revenue'),
                'before_weeks' => count($before), 'after_weeks' => count($after),
            ],
        ]);
    }

    public function customers(Request $request): View
    {
        $start = ($request->date('start') ?? now()->subMonths(11)->startOfMonth())->startOfMonth();
        $end = ($request->date('end') ?? now())->endOfMonth();

        $rows = $this->reports->newCustomersByMonth($start, $end);

        return view('reports.customers', [
            'start' => $start,
            'end' => $end,
            'rows' => $rows,
            'totals' => [
                'new_customers' => array_sum(array_column($rows, 'new_customers')),
                'web' => array_sum(array_column($rows, 'web')),
                'other' => array_sum(array_column($rows, 'other')),
                'ad_spend' => round(array_sum(array_column($rows, 'ad_spend')), 2),
                'ad_conversions' => array_sum(array_column($rows, 'ad_conversions')),
            ],
        ]);
    }

    /** @return array{0: Carbon, 1: Carbon} */
    /**
     * VAT report — every VAT invoice in the range with net / VAT / gross and
     * whether the VAT has been received, plus totals for the VAT return. ?csv=1
     * downloads it.
     */
    public function vat(Request $request): View|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        [$start, $end] = $this->range($request);
        // Everything that landed in the Ltd from 1 October 2026 (directors, 6 Dec 2026).
        if (! $request->filled('start')) {
            $start = \Illuminate\Support\Carbon::parse('2026-10-01')->startOfDay();
        }
        $data = $this->reports->vatInvoices($start, $end);

        if ($request->boolean('csv')) {
            $filename = 'VAT-report-'.$start->format('Y-m-d').'-to-'.$end->format('Y-m-d').'.csv';

            return response()->streamDownload(function () use ($data) {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['Booked', 'Reference', 'Customer', 'VAT invoice', 'How paid', 'Price £', 'Received into Ltd £', 'VAT to pay £', 'Status']);
                foreach ($data['rows'] as $r) {
                    fputcsv($out, [
                        $r['date']?->timezone(config('app.timezone'))->format('Y-m-d H:i'), $r['reference'], $r['company'], $r['vat_invoice'] ? 'Yes' : 'No', $r['how'].($r['by_hand'] ? ' (check)' : ''),
                        number_format($r['gross'], 2, '.', ''), number_format($r['received'], 2, '.', ''), number_format($r['vat_due'], 2, '.', ''),
                        ['paid' => 'Paid', 'paid_no_vat' => 'Paid without VAT', 'part' => 'Part paid', 'unpaid' => 'Not paid yet', 'no_vat_invoice' => 'VAT taken from payment'][$r['status']],
                    ]);
                }
                fputcsv($out, []);
                fputcsv($out, ['Totals', '', '', '', '', '', number_format($data['received'], 2, '.', ''), number_format($data['vat_received'], 2, '.', ''), '']);
                fputcsv($out, ['VAT to pay (inside money received)', '', '', '', '', '', '', number_format($data['vat_received'], 2, '.', ''), '']);
                fputcsv($out, ['VAT on money still to come', '', '', '', '', '', '', number_format($data['vat_outstanding'], 2, '.', ''), '']);
                fputcsv($out, ['Paid without VAT (short by)', '', '', '', '', '', number_format($data['absorbed'], 2, '.', ''), '', '']);
                fclose($out);
            }, $filename, ['Content-Type' => 'text/csv']);
        }

        return view('reports.vat', ['start' => $start, 'end' => $end, 'data' => $data]);
    }

    private function range(Request $request): array
    {
        $start = ($request->date('start') ?? now()->startOfMonth())->startOfDay();
        $end = ($request->date('end') ?? now())->endOfDay();

        return [$start, $end];
    }
}
