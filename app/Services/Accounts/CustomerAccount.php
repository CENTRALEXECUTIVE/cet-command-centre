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
        $taken = round($trip->sum(fn (Booking $b) => max(0.0, $b->grossTakenForLeg() - $b->liveRefundsTotal())), 2);
        $cancelled = collect($cancelled);
        $stillLive = $trip->reject(fn (Booking $b) => $cancelled->contains('id', $b->id) || $b->status === BookingStatus::Cancelled);
        $credit = $stillLive->isEmpty()
            ? $taken
            : min($taken, round($cancelled->sum(fn (Booking $b) => (float) ($b->amountPayable() ?? 0)), 2));
        // Legs cancelled one at a time: never credit money already put on account
        // for an earlier leg of the same trip (Claire, 2 Dec 2026).
        $already = (float) CustomerBalanceEntry::whereIn('booking_id', $trip->pluck('id'))
            ->where('amount', '>', 0)->where('reason', 'like', 'Credit from cancelled%')->sum('amount');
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
}
