<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Models\CorporateAccount;
use App\Models\Customer;
use App\Services\CustomerSummaryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Customer CRM (admin): a searchable directory and a per-customer profile with
 * their whole history, saved addresses, lifetime value and quick re-book.
 */
class CustomerController extends Controller
{
    private const REVENUE = 'COALESCE(final_price, quoted_price, 0)';

    public function index(Request $request): View
    {
        $term = trim((string) $request->query('q', ''));

        $customers = Customer::query()
            ->when($term !== '', function ($q) use ($term) {
                $q->where(fn ($w) => $w
                    ->where('name', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%"));
            })
            ->withCount('bookings')
            ->withMax('bookings', 'pickup_at')
            ->orderByDesc('is_vip')
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        // Companies aren't "customers" — they're business accounts. Surface any that
        // match so a search like "MEPS" points the office to the right place.
        $accounts = $term === '' ? collect() : CorporateAccount::query()
            ->where(fn ($w) => $w
                ->where('name', 'like', "%{$term}%")
                ->orWhere('account_code', 'like', "%{$term}%"))
            ->orderBy('name')
            ->limit(5)
            ->get();

        return view('customers.index', ['customers' => $customers, 'term' => $term, 'accounts' => $accounts]);
    }

    /**
     * Live JSON lookup for the New Booking form: find existing customers by name,
     * phone or email so the office can pick a returning client and prefill their
     * details instead of retyping. Admin only.
     */
    public function search(Request $request): \Illuminate\Http\JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['results' => []]);
        }

        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';

        $results = Customer::query()
            ->where(fn ($w) => $w
                ->where('name', 'like', $like)
                ->orWhere('phone', 'like', $like)
                ->orWhere('email', 'like', $like))
            ->withCount('bookings')
            ->orderByDesc('is_vip')
            ->orderByDesc('bookings_count')
            ->limit(8)
            ->get()
            ->map(fn (Customer $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'phone' => $c->phone,
                'email' => $c->email,
                'vip' => (bool) $c->is_vip,
                'bookings' => (int) $c->bookings_count,
            ]);

        return response()->json(['results' => $results]);
    }

    public function show(Customer $customer, CustomerSummaryService $summaries): View
    {
        $customer->load(['addresses', 'preferredVehicleType', 'corporateAccount']);

        $bookings = $customer->bookings()
            ->with(['vehicleType', 'driver'])
            ->orderByDesc('pickup_at')
            ->limit(100)
            ->get()
            // One trip history: their own jobs and the ones they booked for others.
            ->concat($forOthers = $customer->bookedForOthers())
            ->sortByDesc(fn ($b) => $b->pickup_at?->getTimestamp() ?? 0)
            ->values();

        $lifetimeValue = (float) $customer->bookings()
            ->whereNotIn('status', [BookingStatus::Cancelled->value, BookingStatus::NoShow->value])
            ->sum(DB::raw(self::REVENUE));

        // Copy-ready summary + confirmation email for this customer's jobs.
        $toConfirm = $summaries->bookingsToConfirm($customer);

        return view('customers.show', [
            'customer' => $customer,
            'bookings' => $bookings,
            'lifetimeValue' => $lifetimeValue,
            'tripCount' => $bookings->count(),
            'forOtherIds' => $forOthers->pluck('id')->all(),
            'confirmCount' => $toConfirm->count(),
            'jobSummary' => $summaries->summary($customer, $toConfirm),
            'emailSubject' => $summaries->emailSubject($customer, $toConfirm),
            'emailBody' => $summaries->emailBody($customer, $toConfirm),
        ]);
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:160'],
            'is_vip' => ['nullable', 'boolean'],
            'marketing_consent' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $oldName = (string) $customer->name;

        $customer->fill([
            'name' => $data['name'],
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'is_vip' => (bool) ($data['is_vip'] ?? false),
            'notes' => $data['notes'] ?? null,
        ]);

        // Stamp the consent time when marketing consent is first turned on.
        $consent = (bool) ($data['marketing_consent'] ?? false);
        if ($consent && ! $customer->marketing_consent) {
            $customer->marketing_consent_at = now();
        }
        $customer->marketing_consent = $consent;
        $customer->save();

        // Carry a rename onto this customer's UPCOMING bookings, so invoices and
        // driver sheets stop showing the old name (Matt Shaw, Nov 2026: renamed from
        // "Jane Shaw" but the invoice still said Jane). Finished jobs keep their
        // history, and a different passenger/booker name is never touched.
        if (strcasecmp(trim($oldName), trim($customer->name)) !== 0) {
            $customer->bookings()
                ->whereNotIn('status', [
                    \App\Enums\BookingStatus::Complete->value,
                    \App\Enums\BookingStatus::Cancelled->value,
                    \App\Enums\BookingStatus::NoShow->value,
                ])
                ->get()
                ->each(fn ($b) => $b->replaceStoredName($oldName, $customer->name) && $b->save());
        }

        return redirect()->route('customers.show', $customer)->with('status', 'Customer updated.');
    }

    /** Save a labelled address (home / work / …) to the customer. */
    public function storeAddress(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:40'],
            'address' => ['required', 'string', 'max:500'],
            'postcode' => ['nullable', 'string', 'max:16'],
        ]);

        $customer->addresses()->create($data);

        return back()->with('status', 'Address saved.');
    }

    public function destroyAddress(Customer $customer, \App\Models\CustomerAddress $address): RedirectResponse
    {
        abort_unless($address->customer_id === $customer->id, 404);
        $address->delete();

        return back()->with('status', 'Address removed.');
    }

    /**
     * Soft-delete a customer (import junk, test entries, non-people). Reversible —
     * the record and its bookings are kept, just hidden from the directory.
     */
    public function destroy(Customer $customer): RedirectResponse
    {
        $customer->delete();

        return redirect()->route('customers.index')
            ->with('status', 'Customer removed from the directory. Their bookings are kept.');
    }
}
