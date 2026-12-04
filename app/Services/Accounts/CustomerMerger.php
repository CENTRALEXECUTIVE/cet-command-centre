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
