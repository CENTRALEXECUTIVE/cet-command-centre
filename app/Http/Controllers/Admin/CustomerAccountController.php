<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\CustomerBalanceEntry;
use App\Services\Accounts\CustomerAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Customer account balance: credit we hold, money they owe (2 Dec 2026). */
class CustomerAccountController extends Controller
{
    public function store(Request $request, Customer $customer, CustomerAccount $account): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate([
            'type' => ['required', 'in:credit,owes'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:100000'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $amt = (float) $data['amount'] * ($data['type'] === 'owes' ? -1 : 1);
        $account->add($customer, $amt, $data['reason'], null, $request->user());

        return back()->with('status', $data['type'] === 'owes'
            ? 'Recorded: '.$customer->name.' owes £'.number_format((float) $data['amount'], 2).'.'
            : 'Added £'.number_format((float) $data['amount'], 2).' credit to '.$customer->name.'\'s account.');
    }

    public function destroy(Request $request, Customer $customer, CustomerBalanceEntry $entry): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin() && $entry->customer_id === $customer->id, 403);
        $entry->delete();

        return back()->with('status', 'Account line removed.');
    }

    public function useCredit(Request $request, Booking $booking, CustomerAccount $account): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $used = $account->useCredit($booking->loadMissing('customer', 'payments'), $request->user());

        return back()->with($used > 0 ? 'status' : 'error', $used > 0
            ? '£'.number_format($used, 2).' of account credit used on '.$booking->reference.'.'
            : 'There\'s no credit to use, or nothing is due on this booking.');
    }

    public function chargeOwed(Request $request, Booking $booking, CustomerAccount $account): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $amt = $account->chargeOwedToBooking($booking->loadMissing('customer', 'payments'), $request->user());

        return back()->with($amt > 0 ? 'status' : 'error', $amt > 0
            ? '£'.number_format($amt, 2).' they owed has been added to this booking\'s bill. Send them the payment link.'
            : 'Nothing is owed on their account.');
    }
}
