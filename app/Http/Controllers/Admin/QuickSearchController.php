<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\CorporateAccount;
use App\Models\Customer;
use App\Models\Prospect;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The top search box (directors, 16 Nov 2026: "type anything — any name or anything —
 * and it should pop up with info"). One query across bookings, customers, drivers,
 * vehicles, business accounts and outreach companies, grouped, a few of each, each
 * linking to its page. Admin only; read-only.
 */
class QuickSearchController extends Controller
{
    private const PER_GROUP = 6;

    /** A meta value as plain text, on MySQL (unquoted) and SQLite. */
    private static function metaText(string $path): string
    {
        $json = "'$.".$path."'";

        return \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'mysql'
            ? "JSON_UNQUOTE(JSON_EXTRACT(meta, {$json}))"
            : "json_extract(meta, {$json})";
    }

    public function search(Request $request): JsonResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['q' => $q, 'groups' => []]);
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
        $refLike = '%'.str_replace(['%', '_', '-', ' '], ['\\%', '\\_', '', ''], mb_strtolower($q)).'%';
        $digits = preg_replace('/\D+/', '', $q);
        $phoneLikes = strlen($digits) >= 5
            ? collect(\App\Support\Phone::variants($q))->push($digits)->map(fn ($v) => '%'.preg_replace('/\D+/', '', (string) $v).'%')->unique()->values()->all()
            : [];
        $tz = config('app.timezone', 'Europe/London');

        $groups = [];

        // Pages first ("vat", "payroll", "rotation" jump straight there).
        $pages = \App\Support\AdminNav::searchPages($request->user(), $q);
        if ($pages !== []) {
            $groups[] = ['label' => 'Pages', 'items' => $pages];
        }

        // Bookings: reference, ETO ref, customer, lead passenger, addresses, flight, driver.
        $bookings = Booking::with(['customer', 'driver'])
            ->where(function ($w) use ($like, $refLike, $phoneLikes) {
                $w->where('reference', 'like', $like)
                    ->orWhere('external_reference', 'like', $like)
                    // Any piece of a reference, with or without the dash ("65a7", "cet65a").
                    ->orWhereRaw("LOWER(REPLACE(reference, '-', '')) LIKE ?", [$refLike])
                    ->orWhereRaw("LOWER(REPLACE(COALESCE(external_reference, ''), '-', '')) LIKE ?", [$refLike])
                    // Names kept in meta: lead passenger, booker, cover operator. Compared in
                    // lower case: on MySQL a JSON value compares case-sensitively, so "Jwave"
                    // missed "JWave" (7 Dec 2026).
                    ->orWhere(function ($m) use ($like) {
                        foreach (['lead_name', 'booked_by', 'booker_name', 'cover_for.name'] as $key) {
                            $m->orWhereRaw('LOWER('.self::metaText($key).') LIKE ?', [mb_strtolower($like)]);
                        }
                    })
                    ->orWhere('pickup_address', 'like', $like)
                    ->orWhere('destination_address', 'like', $like)
                    ->orWhere('flight_number', 'like', $like)
                    ->orWhereHas('customer', function ($c) use ($like, $phoneLikes) {
                        $c->where('name', 'like', $like)->orWhere('email', 'like', $like);
                        foreach ($phoneLikes as $p) {
                            $c->orWhereRaw("replace(replace(replace(phone, ' ', ''), '+', ''), '-', '') like ?", [$p]);
                        }
                    })
                    ->orWhereHas('driver', fn ($d) => $d->where('name', 'like', $like)
                        ->orWhereHas('driverProfile', fn ($p) => $p->where('callsign', 'like', $like)));
            })
            // A reference match always comes first, so a few characters of a reference
            // aren't pushed off the list by addresses that happen to contain them.
            ->orderByRaw("CASE WHEN LOWER(REPLACE(reference, '-', '')) LIKE ? OR LOWER(REPLACE(COALESCE(external_reference, ''), '-', '')) LIKE ? THEN 0 ELSE 1 END", [$refLike, $refLike])
            ->orderByRaw('CASE WHEN pickup_at >= ? THEN 0 ELSE 1 END', [now()->startOfDay()])
            ->orderByDesc('pickup_at')
            ->limit(self::PER_GROUP)->get();
        if ($bookings->isNotEmpty()) {
            $groups[] = ['label' => 'Bookings', 'items' => $bookings->map(fn (Booking $b) => [
                'title' => ($b->displayName() ?: $b->customer?->name ?: 'Booking').' · '.($b->external_reference ?: $b->reference),
                'sub' => trim(($b->pickup_at?->copy()->timezone($tz)->format('D j M Y, H:i') ?? '').' · '
                    .\Illuminate\Support\Str::limit((string) $b->pickup_address, 28).' → '.\Illuminate\Support\Str::limit((string) $b->destination_address, 28)
                    .' · '.($b->status?->label() ?? '').($b->driver ? ' · '.$b->driver->name : '')),
                'url' => route('bookings.show', $b),
            ])->values()];
        }

        // Customers.
        $customers = Customer::query()
            ->where(function ($c) use ($like, $phoneLikes) {
                $c->where('name', 'like', $like)->orWhere('email', 'like', $like);
                foreach ($phoneLikes as $p) {
                    $c->orWhereRaw("replace(replace(replace(phone, ' ', ''), '+', ''), '-', '') like ?", [$p]);
                }
            })
            ->withCount('bookings')->orderByDesc('bookings_count')->limit(self::PER_GROUP)->get();
        if ($customers->isNotEmpty()) {
            $groups[] = ['label' => 'Customers', 'items' => $customers->map(fn (Customer $c) => [
                'title' => $c->name,
                'sub' => trim(implode(' · ', array_filter([\App\Support\Phone::display($c->phone), $c->email, $c->bookings_count.' booking'.($c->bookings_count === 1 ? '' : 's')]))),
                'url' => route('customers.show', $c),
            ])->values()];
        }

        // Drivers (and the directors who drive): name, phone, email, callsign, badge, and
        // the REG of their car (directors, 13 Dec 2026: "search for drivers and see what
        // jobs they have done… confirm by name, number, reg"). Each result shows the
        // number and reg so the office can confirm it's the right person, and opens
        // every job they've done (past and upcoming, extra cars included).
        $regKey = mb_strtolower(preg_replace('/\s+/', '', $q));
        $regLike = '%'.str_replace(['%', '_'], ['\%', '\_'], $regKey).'%';
        $regMatch = fn (string $col) => "LOWER(REPLACE(COALESCE({$col}, ''), ' ', '')) LIKE ?";
        $phoneMatch = function ($w, string $col = 'phone') use ($phoneLikes) {
            foreach ($phoneLikes as $p) {
                $w->orWhereRaw("replace(replace(replace({$col}, ' ', ''), '+', ''), '-', '') like ?", [$p]);
            }
        };

        $drivers = User::with(['driverProfile.defaultVehicle', 'coverDriver'])
            ->where(fn ($u) => $u->where('role', 'driver')->orWhereHas('driverProfile'))
            ->where(function ($u) use ($like, $regLike, $regMatch, $phoneMatch) {
                $u->where('name', 'like', $like)->orWhere('email', 'like', $like)
                    ->orWhereHas('driverProfile', fn ($p) => $p->where('callsign', 'like', $like)->orWhere('phv_badge_number', 'like', $like))
                    ->orWhereHas('driverProfile.defaultVehicle', fn ($v) => $v->whereRaw($regMatch('registration'), [$regLike]))
                    ->orWhereHas('coverDriver', fn ($c) => $c->whereRaw($regMatch('vehicle_reg'), [$regLike]));
                $phoneMatch($u);
            })
            ->orderBy('name')->limit(self::PER_GROUP)->get();

        $driverItems = $drivers->map(fn (User $d) => [
            'title' => $d->name.($d->driverProfile?->callsign ? ' ('.$d->driverProfile->callsign.')' : ''),
            'sub' => trim(implode(' · ', array_filter([
                \App\Support\Phone::display($d->phone ?: $d->coverDriver?->phone),
                self::driverReg($d),
                $d->is_active ? null : 'inactive',
                'See their jobs →',
            ]))),
            'url' => route('bookings.index', ['driver' => $d->name]),
        ]);
        $seen = $drivers->map(fn (User $d) => mb_strtolower($d->name))->all();

        // Drivers-directory entries with no login (cover drivers): name, number, reg.
        $directory = \App\Models\CoverDriver::query()->whereNull('user_id')
            ->where(function ($c) use ($like, $regLike, $regMatch, $phoneMatch) {
                $c->where('name', 'like', $like)->orWhereRaw($regMatch('vehicle_reg'), [$regLike]);
                $phoneMatch($c);
            })
            ->orderBy('name')->limit(self::PER_GROUP)->get();
        foreach ($directory as $c) {
            if (in_array(mb_strtolower((string) $c->name), $seen, true)) {
                continue;
            }
            $seen[] = mb_strtolower((string) $c->name);
            $driverItems->push([
                'title' => $c->name,
                'sub' => trim(implode(' · ', array_filter([
                    \App\Support\Phone::display($c->phone),
                    $c->vehicle_reg ? strtoupper((string) $c->vehicle_reg) : null,
                    'Drivers directory', 'See their jobs →',
                ]))),
                'url' => route('bookings.index', ['driver' => $c->name]),
            ]);
        }

        // A reg typed on a job (driver details or an extra car) that isn't on any
        // record: still find who drove it.
        if (mb_strlen($regKey) >= 3) {
            foreach (self::driversByJobReg($regKey) as $name => $info) {
                if (in_array(mb_strtolower($name), $seen, true) || $driverItems->count() >= self::PER_GROUP * 2) {
                    continue;
                }
                $seen[] = mb_strtolower($name);
                $driverItems->push([
                    'title' => $name,
                    'sub' => trim(implode(' · ', array_filter([\App\Support\Phone::display($info['phone']), $info['reg'], 'reg on their jobs', 'See their jobs →']))),
                    'url' => route('bookings.index', ['driver' => $name]),
                ]);
            }
        }
        if ($driverItems->isNotEmpty()) {
            $groups[] = ['label' => 'Drivers', 'items' => $driverItems->values()];
        }

        // Vehicles by registration / make / model — each shows who drives it and opens
        // that driver's jobs (it used to open the compliance page with no driver).
        $vehicles = Vehicle::query()
            ->where(fn ($v) => $v->where('registration', 'like', $like)
                ->orWhereRaw($regMatch('registration'), [$regLike])
                ->orWhere('make', 'like', $like)->orWhere('model', 'like', $like))
            ->limit(self::PER_GROUP)->get();
        if ($vehicles->isNotEmpty()) {
            $groups[] = ['label' => 'Vehicles', 'items' => $vehicles->map(function (Vehicle $v) {
                $who = self::vehicleDriverNames($v);
                $car = trim(implode(' ', array_filter([$v->colour, $v->make, $v->model])));

                return [
                    'title' => strtoupper((string) $v->registration),
                    'sub' => trim(implode(' · ', array_filter([
                        $car,
                        $who !== [] ? 'Driver: '.implode(', ', $who) : 'No driver linked',
                        $who !== [] ? 'See their jobs →' : null,
                    ]))),
                    'url' => $who !== [] ? route('bookings.index', ['driver' => $who[0]]) : route('compliance.index'),
                ];
            })->values()];
        }

        // Business accounts.
        $accounts = CorporateAccount::query()
            ->where(fn ($a) => $a->where('name', 'like', $like)->orWhere('account_code', 'like', $like)->orWhere('billing_email', 'like', $like))
            ->limit(self::PER_GROUP)->get();
        if ($accounts->isNotEmpty()) {
            $groups[] = ['label' => 'Business accounts', 'items' => $accounts->map(fn (CorporateAccount $a) => [
                'title' => $a->name,
                'sub' => trim(implode(' · ', array_filter([$a->account_code, $a->billing_email]))),
                'url' => route('reports.business', $a),
            ])->values()];
        }

        // Outreach companies.
        $prospects = Prospect::query()
            ->where(fn ($p) => $p->where('company', 'like', $like)->orWhere('contact_email', 'like', $like)->orWhere('contact_name', 'like', $like))
            ->limit(self::PER_GROUP)->get();
        if ($prospects->isNotEmpty()) {
            $groups[] = ['label' => 'Outreach', 'items' => $prospects->map(fn (Prospect $p) => [
                'title' => $p->company,
                'sub' => trim(implode(' · ', array_filter([$p->contact_email, $p->statusLabel()]))),
                'url' => route('outreach.show', $p),
            ])->values()];
        }

        return response()->json([
            'q' => $q,
            'groups' => $groups,
            'all_bookings_url' => route('bookings.index', ['q' => $q]),
        ]);
    }

    private static function normReg(?string $reg): string
    {
        return mb_strtolower(preg_replace('/\s+/', '', (string) $reg));
    }

    /** The reg a driver drives: Drivers directory first (kept up to date), then their vehicle. */
    private static function driverReg(User $d): ?string
    {
        $reg = trim((string) ($d->coverDriver?->vehicle_reg ?: $d->driverProfile?->defaultVehicle?->registration));

        return $reg !== '' ? strtoupper($reg) : null;
    }

    /** @return array<int, string> names of the drivers who use this vehicle */
    private static function vehicleDriverNames(Vehicle $v): array
    {
        $reg = self::normReg($v->registration);
        $names = User::whereHas('driverProfile', fn ($p) => $p->where('default_vehicle_id', $v->id))->orderBy('name')->pluck('name')->all();
        if ($reg !== '') {
            \App\Models\CoverDriver::query()->with('user')->whereNotNull('vehicle_reg')->get()
                ->filter(fn ($c) => self::normReg($c->vehicle_reg) === $reg)
                ->each(function ($c) use (&$names) {
                    $names[] = $c->user?->name ?: $c->name;
                });
        }

        return array_values(array_unique(array_filter($names)));
    }

    /**
     * Drivers whose JOBS carry this reg (typed in the driver details or on an extra
     * car), most recent first.
     *
     * @return array<string, array{phone: ?string, reg: string}>
     */
    private static function driversByJobReg(string $regKey): array
    {
        $found = [];
        Booking::query()->with('driver')
            ->whereRaw('LOWER(REPLACE('.(\Illuminate\Support\Facades\DB::connection()->getDriverName() === 'mysql' ? 'CAST(meta AS CHAR)' : 'meta').", ' ', '')) LIKE ?", ['%'.$regKey.'%'])
            ->orderByDesc('pickup_at')->limit(50)->get()
            ->each(function (Booking $b) use ($regKey, &$found) {
                $details = $b->meta['driver_details'] ?? [];
                if (str_contains(self::normReg($details['reg'] ?? ''), $regKey)) {
                    $name = $b->driver?->name ?: trim((string) ($details['name'] ?? ''));
                    $name = $name !== '' ? (Booking::resolveDriverFullName($name) ?? $name) : '';
                    if ($name !== '') {
                        $found[$name] ??= ['phone' => $b->driver?->phone ?: ($details['phone'] ?? null), 'reg' => strtoupper((string) $details['reg'])];
                    }
                }
                foreach ($b->extraDrivers() as $e) {
                    $name = trim((string) ($e['name'] ?? ''));
                    $name = $name !== '' ? (Booking::resolveDriverFullName($name) ?? $name) : '';
                    if ($name !== '' && str_contains(self::normReg($e['reg'] ?? ''), $regKey)) {
                        $found[$name] ??= ['phone' => $e['phone'] ?? null, 'reg' => strtoupper((string) $e['reg'])];
                    }
                }
            });

        return $found;
    }
}
