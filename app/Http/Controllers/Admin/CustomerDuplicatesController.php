<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\Accounts\CustomerMerger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Customers > Possible duplicates: the same person split over several records (5 Dec 2026). */
class CustomerDuplicatesController extends Controller
{
    public function index(Request $request, CustomerMerger $merger): View
    {
        abort_unless($request->user()->isAdmin(), 403);

        return view('customers.duplicates', ['groups' => $merger->duplicateGroups()]);
    }

    /** Merge the chosen records into the kept one (bookings, credit, login move across). */
    public function merge(Request $request, CustomerMerger $merger): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate([
            'keep' => ['required', 'integer', 'exists:customers,id'],
            'others' => ['required', 'array', 'min:1'],
            'others.*' => ['integer', 'exists:customers,id'],
        ]);
        $keep = Customer::findOrFail($data['keep']);
        $result = $merger->mergeInto($keep, Customer::whereIn('id', $data['others'])->whereKeyNot($keep->id)->get());

        return back()->with('status', 'Merged '.$result['merged'].' record(s) into '.$keep->name.' (#'.$keep->id.'): '
            .$result['bookings'].' booking(s) moved.');
    }
}
