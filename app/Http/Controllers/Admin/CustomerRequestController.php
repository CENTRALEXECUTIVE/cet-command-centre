<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\CustomerRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The "Handled" button on a customer change/cancel request (stops the repeat alerts). */
class CustomerRequestController extends Controller
{
    public function handled(Request $request, Booking $booking, CustomerRequests $requests): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);
        $n = $requests->markHandled($booking, $request->user());

        return back()->with('status', $n ? 'Customer request marked handled. The alerts have stopped.' : 'Nothing open.');
    }
}
