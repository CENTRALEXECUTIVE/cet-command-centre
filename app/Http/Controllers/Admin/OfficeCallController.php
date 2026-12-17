<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\ProxyEvent;
use App\Services\Telephony\OfficeDialler;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** "📞 Call from office line": rings your mobile, then the customer sees the landline. */
class OfficeCallController extends Controller
{
    public function booking(Request $request, Booking $booking, OfficeDialler $dialler): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        // Booked for someone else: the office can ring the PASSENGER (the number the
        // driver's masked line connects to) or the BOOKER (directors, 17 Dec 2026).
        $toPassenger = $request->input('who') === 'passenger' && $booking->leadPhone();
        $number = $toPassenger ? $booking->currentCustomerContactNumber() : $booking->customerContactNumber();
        $result = $dialler->call($request->user()->phone, $number);
        if ($result['ok']) {
            // Logged on the booking (who rang, never the numbers).
            ProxyEvent::create(['booking_id' => $booking->id, 'event_type' => 'office_call',
                'payload' => ['caller' => 'Office', 'callee' => $toPassenger ? 'Passenger' : 'Customer', 'by' => $request->user()->name], 'occurred_at' => now()]);
        }

        return back()->with($result['ok'] ? 'status' : 'error', $result['message']);
    }

    public function customer(Request $request, Customer $customer, OfficeDialler $dialler): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $result = $dialler->call($request->user()->phone, $customer->phone);

        return back()->with($result['ok'] ? 'status' : 'error', $result['message']);
    }
}
