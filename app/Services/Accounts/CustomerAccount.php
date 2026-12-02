<?php

namespace App\Services\Accounts;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\CustomerBalanceEntry;
use App\Models\User;

/**
 * Customer account balance (directors, 2 Dec 2026). + is credit we hold for them
 * (a cancelled job kept as credit, money paid ahead), − is money they owe us (an
 * unpaid soiling charge). The office uses credit on a booking with one tap, or adds
 * money owed to a booking's bill. Nothing is ever sent to the customer from here.
 */
class CustomerAccount
{
    public function add(Customer $customer, float $amount, string $reason, ?Booking $booking = null, ?User $by = null): CustomerBalanceEntry
    {
        return CustomerBalanceEntry::create([
            'customer_id' => $customer->id,
            'amount' => round($amount, 2),
            'reason' => mb_substr(trim($reason), 0, 255),
            'booking_id' => $booking?->id,
            'user_id' => $by?->id,
        ]);
    }

    /** How much credit can go on this booking right now (never more than is due). */
    public function creditUsable(Booking $booking): float
    {
        $credit = $booking->customer ? $booking->customer->accountBalance() : 0.0;
        $due = (float) ($booking->transactionsAmountDue() ?? 0);

        return round(max(0.0, min($credit, $due)), 2);
    }

    /**
     * Use the customer's credit on this booking: a PAID "Account credit" line on the
     * booking's ledger and a matching line off their balance. On a CASH job it is also
     * recorded as a paid deposit, so the driver only collects what's left (the deposit
     * is what the driver's cash figure follows).
     */
    public function useCredit(Booking $booking, ?User $by = null): float
    {
        $amount = $this->creditUsable($booking);
        if ($amount <= 0.009 || ! $booking->customer) {
            return 0.0;
        }

        $booking->payments()->create([
            'method' => 'account', 'amount' => $amount, 'status' => 'paid', 'paid_at' => now(),
            'meta' => ['name' => 'Account credit', 'credit' => true, 'extra' => false],
        ]);
        if (($booking->payment_method?->value ?? null) === 'cash') {
            $meta = $booking->meta ?? [];
            $meta['deposit'] = ['amount' => round($booking->depositPaidAmount() + $amount, 2), 'paid' => true, 'from_credit' => true];
            $booking->forceFill(['meta' => $meta])->save();
        }
        $this->add($booking->customer, -$amount, 'Used on '.$booking->reference, $booking, $by);

        // The open card request for the fare is covered by the credit: shrink it, or
        // remove it when fully covered, so nobody is asked (or marked) twice.
        $left = $amount;
        foreach ($booking->payments()->where('method', 'card')->whereIn('status', ['pending', 'link_sent'])->orderByDesc('id')->get() as $open) {
            if ($left <= 0.009 || $open->isExtraCharge()) {
                continue;
            }
            $cut = min($left, (float) $open->amount);
            $rest = round((float) $open->amount - $cut, 2);
            $rest <= 0.009 ? $open->delete() : $open->forceFill(['amount' => $rest])->save();
            $left = round($left - $cut, 2);
        }

        $booking->load('payments');
        $booking->reconcilePaymentStatusFromTransactions();

        return $amount;
    }

    /**
     * Move money the customer owes onto this booking's bill as an extra charge, so it
     * is paid with the booking (e.g. an unpaid soiling charge). Clears it off their balance.
     */
    public function chargeOwedToBooking(Booking $booking, ?User $by = null): float
    {
        $owed = $booking->customer ? -min(0.0, $booking->customer->accountBalance()) : 0.0;
        if ($owed <= 0.009) {
            return 0.0;
        }
        $why = optional($booking->customer->balanceEntries()->where('amount', '<', 0)->first())->reason ?: 'previous balance';

        $booking->payments()->create([
            'method' => 'card', 'amount' => $owed, 'status' => 'pending',
            'meta' => ['name' => 'Outstanding: '.mb_substr($why, 0, 40), 'extra' => true, 'from_account' => true],
        ]);
        $this->add($booking->customer, $owed, 'Added to the bill on '.$booking->reference, $booking, $by);
        $booking->load('payments');
        $booking->reconcilePaymentStatusFromTransactions();

        return $owed;
    }

    /**
     * Cancelled with "keep as credit": what the customer paid for the cancelled legs
     * goes onto their balance instead of a refund. All legs cancelled → everything
     * taken on the trip; some legs → at most those legs' own fares.
     *
     * @param  iterable<Booking>  $cancelled
     */
    public function creditFromCancellation(Booking $booking, iterable $cancelled, ?User $by = null): float
    {
        if (! $booking->customer) {
            return 0.0;
        }
        // Every leg, cancelled or not, so a leg cancelled earlier still counts.
        $trip = $booking->invoiceGroupBookings()->push($booking)->unique('id')->values();
        $taken = $this->tripTaken($trip);
        // Never credit more than the whole trip costs (Claire: £402 on a £264 return).
        $tripPrice = round($trip->sum(fn (Booking $b) => (float) ($b->amountPayable() ?? 0)), 2);
        if ($tripPrice > 0) {
            $taken = min($taken, $tripPrice);
        }
        $cancelled = collect($cancelled);
        $stillLive = $trip->reject(fn (Booking $b) => $cancelled->contains('id', $b->id) || $b->status === BookingStatus::Cancelled);
        $credit = $stillLive->isEmpty()
            ? $taken
            : min($taken, round($cancelled->sum(fn (Booking $b) => (float) ($b->amountPayable() ?? 0)), 2));
        // Legs cancelled one at a time: never credit money already put on account
        // for an earlier leg of the same trip (Claire, 2 Dec 2026).
        $already = $this->tripCredit($trip);
        $credit = round(min($credit, $taken - $already), 2);
        if ($credit <= 0.009) {
            return 0.0;
        }
        $this->add($booking->customer, $credit, 'Credit from cancelled '.$cancelled->pluck('reference')->implode(' and ').' (no refund)', $booking, $by);
        foreach ($cancelled as $i => $leg) {
            // The amount sits on one leg only, so the email never counts it twice.
            $leg->forceFill(['meta' => array_merge($leg->meta ?? [], [
                'kept_as_credit' => true,
                'credit_amount' => $i === 0 ? $credit : 0,
            ])])->save();
        }

        return $credit;
    }

    /**
     * What the customer actually paid for the trip, each payment counted ONCE.
     * A return's single payment sits on one leg, and the other leg is often just
     * flagged "paid" or carries a copy of the same payment. Adding the legs up
     * credited Claire £402 for a £264 trip (2 Dec 2026).
     */
    public function tripTaken(\Illuminate\Support\Collection $trip): float
    {
        $byPayment = [];
        foreach ($trip as $b) {
            if ($b->payments->isNotEmpty()) {
                foreach ($b->payments->where('status', 'paid') as $row) {
                    $key = filled($row->tide_reference) ? 'pay:'.$row->tide_reference : 'row:'.$row->id;
                    $byPayment[$key] = max($byPayment[$key] ?? 0, (float) $row->amount);
                }
            } elseif ($b->onlinePaidTotal() > 0) {
                $history = (array) ($b->meta['square_payment']['history'] ?? []);
                if ($history === []) {
                    $history = [['id' => $b->meta['square_payment']['id'] ?? null, 'amount' => $b->onlinePaidTotal()]];
                }
                foreach ($history as $i => $h) {
                    $key = filled($h['id'] ?? null) ? 'pay:'.$h['id'] : 'leg:'.$b->id.':'.$i;
                    $byPayment[$key] = max($byPayment[$key] ?? 0, (float) ($h['amount'] ?? 0));
                }
            }
        }
        // Only when NO leg has a real payment on record does a bare "paid" flag count.
        if ($byPayment === []) {
            foreach ($trip as $b) {
                if ($b->fareIsPaid()) {
                    $byPayment['fare:'.$b->id] = (float) ($b->amountPayable() ?? 0);
                }
            }
        }

        return round(max(0.0, array_sum($byPayment) - $trip->sum(fn (Booking $b) => $b->liveRefundsTotal())), 2);
    }

    /** Credit already put on account for this trip's cancellations (corrections included). */
    public function tripCredit(\Illuminate\Support\Collection $trip): float
    {
        return round((float) CustomerBalanceEntry::whereIn('booking_id', $trip->pluck('id'))
            ->where('reason', 'like', 'Credit from cancelled%')->sum('amount'), 2);
    }

    /**
     * A fully cancelled trip credited more than was paid: take the extra back off
     * with a visible correction line. Returns the amount taken off (0 when fine).
     */
    public function correctOverCredit(Booking $booking): float
    {
        $trip = $booking->invoiceGroupBookings()->push($booking)->unique('id')->values();
        if (! $booking->customer || $trip->contains(fn (Booking $b) => $b->status !== BookingStatus::Cancelled)) {
            return 0.0;
        }
        $extra = round($this->tripCredit($trip) - $this->tripTaken($trip), 2);
        if ($extra <= 0.009) {
            return 0.0;
        }
        $this->add($booking->customer, -$extra, 'Credit from cancelled '.$trip->pluck('reference')->implode(' and ').': correction, payment was counted twice', $booking);
        foreach ($trip as $i => $leg) {
            $leg->forceFill(['meta' => array_merge($leg->meta ?? [], ['credit_amount' => $i === 0 ? $this->tripCredit($trip) : 0])])->save();
        }

        return $extra;
    }

    /**
     * Website booking by a customer holding credit (directors, 2 Dec 2026): the credit
     * comes off automatically, outbound first, then the return. Never blocks a booking.
     *
     * @param  iterable<Booking>  $legs
     */
    public function autoUseOnWebBooking(iterable $legs): float
    {
        $used = 0.0;
        foreach ($legs as $leg) {
            try {
                $leg = $leg->fresh(['payments', 'customer']);
                if (! $leg || ! $leg->customer || ! empty($leg->meta['quote_request']) || $leg->customer->accountBalance() <= 0.009) {
                    continue;
                }
                $amount = $this->useCredit($leg);
                if ($amount > 0) {
                    $leg->forceFill(['meta' => array_merge($leg->fresh()->meta ?? [], ['credit_used_auto' => $amount])])->save();
                    $used += $amount;
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[credit] auto-use failed: '.$e->getMessage());
            }
        }

        return round($used, 2);
    }

    /** Account credit paid onto this booking (gross). */
    public static function creditOn(Booking $booking): float
    {
        return round((float) $booking->payments->where('status', 'paid')
            ->filter(fn ($p) => ! empty($p->meta['credit']))->sum('amount'), 2);
    }

    /**
     * Cancelled WITHOUT "keep as credit": any account credit used on these journeys
     * goes back on the customer's account (it was never card money to refund).
     *
     * @param  iterable<Booking>  $legs
     */
    public function returnCreditFromCancelled(iterable $legs, ?User $by = null): float
    {
        $back = 0.0;
        foreach ($legs as $leg) {
            $leg->loadMissing('payments');
            $c = self::creditOn($leg);
            if ($c <= 0.009 || ! $leg->customer || ! empty($leg->meta['credit_returned'])) {
                continue;
            }
            $this->add($leg->customer, $c, 'Credit from cancelled '.$leg->reference.' (credit returned)', $leg, $by);
            $leg->forceFill(['meta' => array_merge($leg->meta ?? [], [
                'credit_returned' => $c, 'kept_as_credit' => true, 'credit_amount' => $c,
            ])])->save();
            $back += $c;
        }

        return round($back, 2);
    }
}
