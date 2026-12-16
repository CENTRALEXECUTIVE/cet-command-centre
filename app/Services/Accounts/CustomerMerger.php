<?php

namespace App\Services\Accounts;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\CustomerBalanceEntry;
use Illuminate\Support\Facades\DB;

/**
 * Join duplicate customer records that share one email into ONE (directors, 2 Dec 2026:
 * Claire Green was split in two because passengers' phone numbers were stored as hers,
 * and her account credit sat on the "wrong" one).
 *
 * Bookings and account-balance lines move to the kept record. Every booking keeps the
 * number it was using (pinned as its own contact), so no driver or reminder changes.
 * With $clearPhone the kept record's phone is removed when it was a passenger's number.
 */
class CustomerMerger
{
    /** @return array{kept: ?int, merged: int, bookings: int} */
    public function mergeByEmail(string $email, bool $clearPhone = false): array
    {
        $keep = Customer::bestByEmail($email);
        if (! $keep) {
            return ['kept' => null, 'merged' => 0, 'bookings' => 0];
        }
        $others = Customer::whereRaw('lower(email) = ?', [strtolower(trim($email))])->whereKeyNot($keep->id)->get();

        return $this->mergeInto($keep, $others, $clearPhone);
    }

    /**
     * Records that look like the SAME person (5 Dec 2026: Geoffrey Bowen showed "First
     * booking" while two older records held his trips): the same email, or the same phone
     * number with the same surname. Never a retired "(merged into #N)" record.
     *
     * @return list<\Illuminate\Support\Collection<int, Customer>> groups of 2+, best record first
     */
    public function duplicateGroups(?Customer $only = null): array
    {
        $all = Customer::query()->where('name', 'not like', '%(merged into #%')
            ->get(['id', 'name', 'email', 'phone', 'created_at', 'password']);
        $digits = fn ($p) => substr(preg_replace('/\D/', '', (string) $p), -10);
        $surname = fn ($n) => strtolower((string) collect(preg_split('/\s+/', trim((string) $n)))->last());
        // Union-find over email and phone+surname.
        $parent = [];
        $find = function ($x) use (&$parent, &$find) { return ($parent[$x] ?? $x) === $x ? $x : ($parent[$x] = $find($parent[$x])); };
        $union = function ($a, $b) use (&$parent, $find) { $parent[$find($a)] = $find($b); };
        $byKey = [];
        foreach ($all as $c) {
            $parent[$c->id] = $c->id;
            if (filled($c->email)) {
                $byKey['e:'.strtolower(trim($c->email))][] = $c->id;
            }
            if (strlen($d = $digits($c->phone)) === 10 && $surname($c->name) !== '') {
                $byKey['p:'.$d.':'.$surname($c->name)][] = $c->id;
            }
        }
        foreach ($byKey as $ids) {
            for ($i = 1; $i < count($ids); $i++) {
                $union($ids[0], $ids[$i]);
            }
        }
        $groups = [];
        foreach ($all as $c) {
            $groups[$find($c->id)][] = $c;
        }
        $counts = \App\Models\Booking::query()->selectRaw('customer_id, count(*) n')->whereNotNull('customer_id')
            ->groupBy('customer_id')->pluck('n', 'customer_id');
        $out = [];
        foreach ($groups as $g) {
            if (count($g) < 2 || ($only && ! collect($g)->contains('id', $only->id))) {
                continue;
            }
            $out[] = collect($g)->each(fn ($c) => $c->setAttribute('bookings_count', (int) ($counts[$c->id] ?? 0)))
                // Keep: the one with a login, then most bookings, then an email, then the oldest.
                ->sortBy(fn ($c) => [filled($c->getRawOriginal('password')) ? 0 : 1, -$c->bookings_count, filled($c->email) ? 0 : 1, $c->id])
                ->values();
        }

        return $out;
    }

    /**
     * Merge $others into $keep: bookings, account balance, login and business account move
     * across; the kept record fills a missing email/phone from them; the others are retired
     * (renamed "(merged into #N)", email and phone cleared), never deleted.
     *
     * @param  iterable<Customer>  $others
     * @return array{kept: int, merged: int, bookings: int}
     */
    public function mergeInto(Customer $keep, iterable $others, bool $clearPhone = false): array
    {
        $others = collect($others)->reject(fn ($o) => $o->id === $keep->id)->values();
        foreach ($others as $o) {
            if (blank($keep->email) && filled($o->email)) {
                $keep->email = $o->email;
            }
            if (blank($keep->phone) && filled($o->phone)) {
                $keep->phone = $o->phone;
            }
            // "Customer since" = their first record, not the newest.
            if ($o->created_at && (! $keep->created_at || $o->created_at->lt($keep->created_at))) {
                $keep->created_at = $o->created_at;
            }
        }

        return DB::transaction(function () use ($keep, $others, $clearPhone) {
            $moved = 0;
            $pin = function (Booking $b, ?string $phone) {
                if (filled($phone) && empty($b->meta['contact_override'])) {
                    $b->forceFill(['meta' => array_merge($b->meta ?? [], ['contact_override' => $phone])])->save();
                }
            };
            foreach ($others as $o) {
                foreach (Booking::where('customer_id', $o->id)->get() as $b) {
                    $pin($b, $b->calendarField('Contact No') ?: $o->phone);
                    $b->forceFill(['customer_id' => $keep->id])->save();
                    $moved++;
                }
                CustomerBalanceEntry::where('customer_id', $o->id)->update(['customer_id' => $keep->id]);
                if (! $keep->corporate_account_id && $o->corporate_account_id) {
                    $keep->corporate_account_id = $o->corporate_account_id;
                }
                // Their website login moves to the kept record (it'd be lost with the email).
                if (\App\Models\Customer::passwordLoginAvailable() && filled($o->getRawOriginal('password')) && blank($keep->getRawOriginal('password'))) {
                    \Illuminate\Support\Facades\DB::table('customers')->where('id', $keep->id)->update(['password' => $o->getRawOriginal('password')]);
                }
                // Kept (never deleted) but retired, so nothing matches it again.
                $o->forceFill(['email' => null, 'phone' => null, 'name' => mb_substr($o->name.' (merged into #'.$keep->id.')', 0, 120)])->save();
            }
            if ($clearPhone && filled($keep->phone)) {
                foreach (Booking::where('customer_id', $keep->id)->get() as $b) {
                    $pin($b, $b->calendarField('Contact No') ?: $keep->phone);
                }
                $keep->phone = null;
            }
            $keep->save();

            return ['kept' => $keep->id, 'merged' => $others->count(), 'bookings' => $moved];
        });
    }
}
