<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

/**
 * The office (admin) menu, defined ONCE (directors, 15 Dec 2026: "a lot of
 * unnecessary sections, they could be combined"). Pages that do the same job are
 * one menu item; the item's pages show as tabs across the top of each page. No
 * page or URL was removed, so old links and bookmarks still work.
 *
 * The sidebar, the page tabs, the 🔍 search ("Pages") and the phone's bottom bar
 * all read from here, so they can never disagree.
 *
 * Per-user choices (pinned pages, the phone bottom bar) are stored in the settings
 * table under "nav_prefs.{user id}" — no migration needed.
 */
class AdminNav
{
    /** The phone bottom bar when a director hasn't chosen their own. */
    public const DEFAULT_BAR = ['dashboard', 'dispatch', 'bookings', 'livemap'];

    public const MAX_PINS = 6;

    /**
     * Sections in order of how often the office uses them. `fold` = false means
     * always open. Each item: key, icon, label, short (phone bar), badge (optional
     * counter key), words (extra search words), tabs (label, route, active).
     *
     * @return array<int, array{key: string, label: string, fold: bool, items: array<int, array<string, mixed>>}>
     */
    public static function sections(): array
    {
        return [
            ['key' => 'today', 'label' => 'Today', 'fold' => false, 'items' => [
                self::item('dashboard', '🏠', 'Dashboard', 'Home', [['Dashboard', 'dashboard', ['dashboard']]], words: 'home alerts'),
                self::item('bookings', '📋', 'Bookings', 'Bookings', [['Bookings', 'bookings.index', ['bookings.index', 'bookings.show', 'bookings.edit']]], words: 'jobs trips'),
                self::item('dispatch', '🚦', 'Dispatch board', 'Dispatch', [['Dispatch board', 'despatch.board', ['despatch.*']]], badge: 'unallocated', words: 'despatch allocate unallocated'),
                self::item('calendar', '📅', 'Calendar', 'Calendar', [['Calendar', 'calendar.index', ['calendar.*']]]),
                self::item('livemap', '🗺', 'Live map', 'Fleet', [['Live map', 'fleet.map', ['fleet.*']]], words: 'gps tracking fleet'),
                self::item('newbooking', '➕', 'New booking', 'New', [['New booking', 'bookings.create', ['bookings.create']]], words: 'add book'),
                self::item('paste', '📥', 'Paste a booking', 'Paste', [['Paste a booking', 'intake.index', ['intake.*']]], words: 'intake message'),
                self::item('assistant', '🧑‍💼', 'My assistant', 'Assistant', [['My assistant', 'assistant.index', ['assistant.*']]], words: 'pa to do'),
                self::item('calls', '☎', 'AI phone calls', 'Calls', [['AI phone calls', 'phone-calls.index', ['phone-calls.*']]], words: 'sophie phone'),
                self::item('myjobs', '🚘', 'My jobs', 'My jobs', [['My jobs', 'driver.jobs', ['driver.jobs', 'driver.job', 'driver.earnings']]], words: 'driver'),
            ]],
            ['key' => 'money', 'label' => 'Money', 'fold' => true, 'items' => [
                self::item('payroll', '💷', 'Payroll', 'Payroll', [
                    ['Payroll', 'payroll.index', ['payroll.index']],
                    ['Cash & pay (day)', 'payroll.daily', ['payroll.daily']],
                ], words: 'driver pay wages cash'),
                self::item('invoices', '🧾', 'Invoices & payments', 'Invoices', [
                    ['Invoices', 'invoices.index', ['invoices.*']],
                    ['Cover invoices', 'cover-invoices.index', ['cover-invoices.*']],
                    ['Payments', 'payments.index', ['payments.*']],
                ], badge: 'unpaid_invoices', words: 'bill square stripe card'),
                self::item('reports', '📊', 'Reports', 'Reports', [
                    ['Review', 'review.index', ['review.*', 'reports.business']],
                    ['Profit', 'reports.profit', ['reports.profit']],
                    ['Money owed', 'reports.owed', ['reports.owed']],
                    ['Revenue', 'reports.revenue', ['reports.revenue']],
                    ['VAT', 'reports.vat', ['reports.vat']],
                    ['New customers', 'reports.customers', ['reports.customers']],
                    ['Bookings by source', 'reports.sources', ['reports.sources']],
                ], words: 'takings income debtors owed'),
            ]],
            ['key' => 'customers', 'label' => 'Customers', 'fold' => true, 'items' => [
                self::item('customers', '👥', 'Customers', 'Customers', [
                    ['Customers', 'customers.index', ['customers.*']],
                    ['Business accounts', 'accounts.index', ['accounts.*']],
                ], words: 'corporate clients credit'),
                self::item('enquiries', '✉️', 'Enquiries', 'Enquiries', [
                    ['Enquiries', 'enquiries.index', ['enquiries.*']],
                    ['Waiting list', 'waiting-list.index', ['waiting-list.*']],
                ], badge: 'new_enquiries', words: 'quotes email inbox'),
                self::item('outreach', '📣', 'Outreach & leads', 'Outreach', [
                    ['Outreach', 'outreach.index', ['outreach.*']],
                    ['Business leads', 'business-leads.index', ['business-leads.*']],
                ], words: 'prospects sales'),
            ]],
            ['key' => 'fleet', 'label' => 'Drivers & fleet', 'fold' => true, 'items' => [
                self::item('drivers', '🧑‍✈️', 'Drivers', 'Drivers', [
                    ['Drivers directory', 'cover-drivers.index', ['cover-drivers.*']],
                    ['Driver rotation', 'rotation.index', ['rotation.*', 'route-order.*']],
                ], words: 'cover rotation'),
                self::item('documents', '📄', 'Documents & compliance', 'Docs', [
                    ['Compliance', 'compliance.index', ['compliance.*']],
                    ['Driver documents', 'driver-documents.index', ['driver-documents.*']],
                    ['My documents', 'driver.documents', ['driver.documents*']],
                ], badge: 'docs', words: 'badge mot insurance licence plate expiry'),
                self::item('vehicles', '🚙', 'Vehicles', 'Vehicles', [
                    ['Vehicles', 'vehicles.index', ['vehicles.*']],
                    ['Vehicle photos', 'fleet-photos.index', ['fleet-photos.*']],
                ], words: 'cars reg fleet'),
            ]],
            ['key' => 'growth', 'label' => 'Growth', 'fold' => true, 'items' => [
                self::item('growthdash', '📈', 'Growth dashboard', 'Growth', [['Growth dashboard', 'marketing.growth', ['marketing.growth*']]], words: 'marketing'),
                self::item('social', '📱', 'Social media', 'Social', [
                    ['Social media', 'social.index', ['social.*']],
                    ['Marketing Studio', 'marketing.studio', ['marketing.studio*']],
                ], words: 'instagram tiktok facebook posts'),
                self::item('google', '🔎', 'Google & SEO', 'SEO', [
                    ['SEO', 'marketing.seo', ['marketing.seo*']],
                    ['Keywords', 'marketing.keywords', ['marketing.keywords*']],
                    ['Google Ads', 'marketing.ads', ['marketing.ads']],
                ], words: 'search ads'),
            ]],
            ['key' => 'admin', 'label' => 'Admin', 'fold' => true, 'items' => [
                self::item('imports', '⬆️', 'Imports & audit', 'Imports', [
                    ['Imports', 'imports.index', ['imports.*']],
                    ['ETO audit', 'audit.index', ['audit.*']],
                ], words: 'eto csv upload'),
                self::item('bookinglog', '🗂', 'Booking log', 'Log', [['Booking log', 'booking-log.index', ['booking-log.*']]], words: 'attempts website'),
                self::item('users', '👤', 'Users', 'Users', [['Users', 'users.index', ['users.*']]], words: 'logins accounts staff'),
                self::item('settings', '⚙️', 'Settings', 'Settings', [
                    ['Settings', 'settings.hub', ['settings.*', 'free-roam.*', 'extras.*']],
                    ['Pricing', 'pricing.index', ['pricing.*']],
                    ['Web widgets', 'web-widgets.index', ['web-widgets.*']],
                    ['Notifications', 'notifications.index', ['notifications.*'], true],
                    ['GDPR', 'gdpr.erasure', ['gdpr.*']],
                ], words: 'config prices'),
                self::item('bookingpage', '🌐', 'Online booking page ↗', 'Book page', [['Online booking page', 'widget.book', []]], external: true, words: 'website widget'),
            ]],
        ];
    }

    /** @return array<string, mixed> */
    private static function item(string $key, string $icon, string $label, string $short, array $tabs,
        ?string $badge = null, string $words = '', bool $external = false): array
    {
        return [
            'key' => $key, 'icon' => $icon, 'label' => $label, 'short' => $short,
            'badge' => $badge, 'words' => $words, 'external' => $external,
            'tabs' => array_map(fn ($t) => [
                'label' => $t[0], 'route' => $t[1], 'active' => $t[2], 'super' => $t[3] ?? false,
            ], $tabs),
        ];
    }

    /**
     * The menu as THIS user sees it: tabs the user can't open (super-admin only,
     * or a route that doesn't exist) are dropped, and empty items with them.
     */
    public static function forUser(User $u): array
    {
        $out = [];
        foreach (self::sections() as $s) {
            $items = [];
            foreach ($s['items'] as $it) {
                $it['tabs'] = array_values(array_filter($it['tabs'],
                    fn ($t) => Route::has($t['route']) && (! $t['super'] || $u->isSuperAdmin())));
                if ($it['tabs'] === []) {
                    continue;
                }
                $it['url'] = route($it['tabs'][0]['route']);
                $items[] = $it;
            }
            if ($items !== []) {
                $s['items'] = $items;
                $out[] = $s;
            }
        }

        return $out;
    }

    /** Flat key → item map for this user. */
    public static function itemsFor(User $u): array
    {
        $all = [];
        foreach (self::forUser($u) as $s) {
            foreach ($s['items'] as $it) {
                $all[$it['key']] = $it + ['section' => $s['key']];
            }
        }

        return $all;
    }

    public static function tabIsActive(array $tab): bool
    {
        return $tab['active'] !== [] && request()->routeIs(...$tab['active']);
    }

    public static function itemIsActive(array $item): bool
    {
        foreach ($item['tabs'] as $t) {
            if (self::tabIsActive($t)) {
                return true;
            }
        }

        return false;
    }

    /** The menu item the current page belongs to (for the page tabs), if any. */
    public static function current(User $u): ?array
    {
        foreach (self::itemsFor($u) as $it) {
            if (self::itemIsActive($it)) {
                return $it;
            }
        }

        return null;
    }

    /* ---- Per-user choices -------------------------------------------------- */

    /** @return array{pins: array<int, string>, bar: array<int, string>} */
    public static function prefs(User $u): array
    {
        try {
            $p = (array) (Setting::get('nav_prefs.'.$u->id) ?? []);
        } catch (\Throwable) {
            $p = [];
        }
        $valid = array_keys(self::itemsFor($u));
        $pins = array_values(array_intersect((array) ($p['pins'] ?? []), $valid));
        $bar = array_values(array_unique(array_intersect((array) ($p['bar'] ?? []), $valid)));
        if (count($bar) !== 4) {
            $bar = array_values(array_intersect(self::DEFAULT_BAR, $valid));
        }

        return ['pins' => array_slice($pins, 0, self::MAX_PINS), 'bar' => $bar];
    }

    public static function savePrefs(User $u, array $pins, array $bar): void
    {
        $valid = array_keys(self::itemsFor($u));
        $pins = array_slice(array_values(array_unique(array_intersect($pins, $valid))), 0, self::MAX_PINS);
        $bar = array_values(array_unique(array_intersect($bar, $valid)));
        Setting::set('nav_prefs.'.$u->id, [
            'pins' => $pins,
            'bar' => count($bar) === 4 ? $bar : self::DEFAULT_BAR,
        ], 'json', 'nav');
    }

    /* ---- Badges: "what needs you" counts ----------------------------------- */

    /**
     * Counts shown next to menu items. Cached for a minute (shared by both
     * directors) and each one is crash-safe: a failing count just shows nothing.
     *
     * @return array<string, int>
     */
    public static function badges(): array
    {
        return Cache::remember('admin_nav_badges', 60, function () {
            $count = function (callable $fn): int {
                try {
                    return (int) $fn();
                } catch (\Throwable) {
                    return 0;
                }
            };

            return [
                // Jobs in the next 48h with no driver yet.
                'unallocated' => $count(fn () => \App\Models\Booking::query()
                    ->where('status', \App\Enums\BookingStatus::Pending)
                    ->whereBetween('pickup_at', [now()->subHours(2), now()->addHours(48)])
                    ->count()),
                'new_enquiries' => $count(fn () => \App\Models\EmailEnquiry::where('status', 'new')->count()),
                'unpaid_invoices' => $count(fn () => \App\Models\Invoice::whereIn('status', ['issued', 'overdue'])->count()),
                // Documents waiting for review + compliance dates expired or due in 30 days.
                'docs' => $count(fn () => \App\Models\DriverDocument::where('status', 'pending')->count())
                    + $count(fn () => \App\Models\ComplianceItem::whereDate('due_on', '<=',
                        now()->addDays((int) config('cet.compliance_warn_days', 30)))->count()),
            ];
        });
    }

    /** Hover text for a badge. */
    public static function badgeTitle(string $key, int $n): string
    {
        return match ($key) {
            'unallocated' => "$n job(s) in the next 48 hours with no driver",
            'new_enquiries' => "$n new enquiry(ies) to answer",
            'unpaid_invoices' => "$n invoice(s) not paid yet",
            'docs' => "$n document(s) to review, expired or expiring soon",
            default => (string) $n,
        };
    }

    /* ---- Search ------------------------------------------------------------ */

    /**
     * Pages matching a search ("vat", "payroll", "rotation"…) for the 🔍 box.
     *
     * @return array<int, array{title: string, sub: string, url: string}>
     */
    public static function searchPages(User $u, string $q): array
    {
        $q = mb_strtolower(trim($q));
        if (mb_strlen($q) < 2) {
            return [];
        }
        $hits = [];
        foreach (self::itemsFor($u) as $it) {
            foreach ($it['tabs'] as $t) {
                $hay = mb_strtolower($t['label'].' '.$it['label'].' '.$it['words']);
                if (str_contains($hay, $q)) {
                    $hits[$t['route']] ??= [
                        'title' => $it['icon'].' '.$t['label'],
                        'sub' => $t['label'] === $it['label'] ? 'Open page' : 'In '.$it['label'],
                        'url' => route($t['route']),
                        // Exact page-name matches first.
                        'rank' => str_contains(mb_strtolower($t['label']), $q) ? 0 : 1,
                    ];
                }
            }
        }
        usort($hits, fn ($a, $b) => $a['rank'] <=> $b['rank']);

        return array_map(fn ($h) => ['title' => $h['title'], 'sub' => $h['sub'], 'url' => $h['url']],
            array_slice(array_values($hits), 0, 6));
    }
}
