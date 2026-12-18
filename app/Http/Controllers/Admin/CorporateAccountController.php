<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\CorporateAccount;
use App\Models\CorporateContact;
use App\Models\Customer;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Business (corporate) accounts admin: the monthly-invoice accounts like MEPS,
 * JELD-WEN, LB Foster. Separate from the Customers directory — companies aren't
 * people — so this is where the office finds an account by name or account number,
 * sees its authorised contacts, and reviews its bookings.
 */
class CorporateAccountController extends Controller
{
    private const REVENUE = 'COALESCE(final_price, quoted_price, 0)';

    public function index(Request $request): View
    {
        $term = trim((string) $request->query('q', ''));

        $accounts = CorporateAccount::query()
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$term}%")
                ->orWhere('account_code', 'like', "%{$term}%")
                ->orWhere('vat_number', 'like', "%{$term}%")))
            ->withCount(['contacts', 'bookings'])
            ->orderBy('name')
            ->paginate(30)
            ->withQueryString();

        return view('admin.accounts.index', ['accounts' => $accounts, 'term' => $term]);
    }

    public function show(CorporateAccount $account): View
    {
        $account->load('contacts');

        $bookings = $account->bookings()
            ->with(['vehicleType', 'driver', 'customer'])
            ->orderByDesc('pickup_at')
            ->limit(100)
            ->get();

        $lifetimeValue = (float) $account->bookings()
            ->whereNotIn('status', [BookingStatus::Cancelled->value, BookingStatus::NoShow->value])
            ->sum(DB::raw(self::REVENUE));

        return view('admin.accounts.show', [
            'account' => $account,
            'bookings' => $bookings,
            'lifetimeValue' => $lifetimeValue,
            'owed' => (float) $account->invoices()->outstanding()->sum('total'),
            'overdue' => (float) $account->invoices()->overdue()->sum('total'),
        ]);
    }

    /**
     * Approve a business account (27 Nov 2026 — there was no way to switch a self-
     * registered account on). Turns on "Book on account" for its contacts and emails the
     * main contact once to say so. Admin-only, a deliberate office action.
     */
    public function approve(Request $request, CorporateAccount $account): \Illuminate\Http\RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $wasActive = (bool) $account->is_active;
        $account->forceFill(['is_active' => true])->save();

        $emailed = null;
        if (! $wasActive) {
            $contact = $account->contacts()->orderByDesc('is_primary')->first();
            $to = $contact?->email ?: $account->billing_email;
            if (filled($to)) {
                try {
                    \Illuminate\Support\Facades\Mail::to($to)->send(new \App\Mail\AccountWelcomeMail($account, $contact?->name));
                    $emailed = $to;
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('[accounts] approval email failed: '.$e->getMessage());
                }
            }
        }

        return back()->with('status', $account->name.' approved — "Book on account" is on.'.($emailed ? ' Approval emailed to '.$emailed.'.' : ''));
    }

    /**
     * "📧 Send welcome email" (directors, 18 Dec 2026): the full welcome (account number,
     * how to book on account, billing, My account, terms) to the main contact. Office button
     * only; can be re-sent.
     */
    public function sendWelcome(Request $request, CorporateAccount $account): \Illuminate\Http\RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        if (! $account->is_active) {
            return back()->with('status', 'Approve the account first: until then they can\'t book on account.');
        }
        $contact = $account->contacts()->orderByDesc('is_primary')->first();
        $to = $contact?->email ?: $account->billing_email;
        if (blank($to)) {
            return back()->with('status', 'No email on this account: add a booker first.');
        }
        try {
            \Illuminate\Support\Facades\Mail::to($to)->send(new \App\Mail\AccountWelcomeMail($account, $contact?->name));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[accounts] welcome email failed: '.$e->getMessage());

            return back()->with('status', 'The welcome email couldn\'t be sent ('.$e->getMessage().').');
        }
        $account->forceFill(['notes' => trim(($account->notes ? $account->notes."\n" : '')
            .'Welcome email sent to '.$to.' by '.$request->user()->name.' '.now()->format('D d M Y, H:i'))])->save();

        return back()->with('status', 'Welcome email sent to '.$to.'.');
    }

    /**
     * "👁 Preview email": the welcome email exactly as it would be sent, without sending.
     * From the New account form (its current boxes) or an existing account.
     */
    public function previewWelcome(Request $request, ?CorporateAccount $account = null): \Illuminate\Http\Response
    {
        abort_unless($request->user()->isAdmin(), 403);
        if ($account?->exists) {
            $name = $account->contacts()->orderByDesc('is_primary')->value('name');
        } else {
            $account = new CorporateAccount([
                'name' => (string) $request->query('name', '') ?: 'Your company',
                'account_code' => self::usableCode($request->query('account_code')) ?? 'ACC·····',
                'billing_email' => (string) ($request->query('billing_email') ?: $request->query('contact_email', '')),
                'payment_terms_days' => (int) ($request->query('payment_terms_days') ?: 30),
            ]);
            $name = (string) $request->query('contact_name', '');
        }

        return response((new \App\Mail\AccountWelcomeMail($account, $name))->render())
            ->header('X-Robots-Tag', 'noindex');
    }

    /** Suspend a business account: "Book on account" switches off. Nobody is emailed. */
    public function suspend(Request $request, CorporateAccount $account): \Illuminate\Http\RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $account->forceFill(['is_active' => false])->save();

        return back()->with('status', $account->name.' suspended — "Book on account" is off. Existing bookings are unchanged.');
    }

    /* ---- Office-made accounts (directors, 18 Dec 2026: "add a button so office can create business accounts") ---- */

    public function create(Request $request): View
    {
        abort_unless($request->user()->isAdmin(), 403);

        // "Make this into an account" from a customer's page: everything we already
        // know is filled in, so the office only checks it and presses Create.
        $customer = $request->filled('customer') ? Customer::find($request->integer('customer')) : null;
        $prefill = null;
        $contact = [];
        if ($customer) {
            $vat = \App\Support\LastVatDetails::forEmail($customer->email);
            $guess = self::companyFromBookings($customer);
            $prefill = new CorporateAccount([
                'name' => $vat['name'] ?? $guess['name'] ?? '',
                'billing_address' => $vat['address'] ?? $guess['address'] ?? '',
                'vat_number' => $vat['vat_number'] ?? null,
                'billing_email' => $customer->email,
                // Directors, 18 Dec 2026: payment within 7 days of the monthly invoice.
                'payment_terms_days' => 7,
            ]);
            $contact = ['name' => $customer->name, 'email' => $customer->email, 'phone' => $customer->phone];
        }

        // The number is chosen now and carried to Create, so "Preview email" shows the
        // exact number the customer will get (18 Dec 2026).
        $code = old('account_code') ?: CorporateAccount::generateAccountCode();

        return view('admin.accounts.create', ['account' => $prefill, 'contact' => $contact, 'fromCustomer' => $customer, 'code' => $code]);
    }

    /**
     * A company name + address from the customer's own bookings: the most recent pickup or
     * drop-off that names a company ("Accent Wire Ltd, Sheffield Road, Oxspring…").
     *
     * @return array{name?: string, address?: string}
     */
    private static function companyFromBookings(Customer $customer): array
    {
        $bookings = \App\Models\Booking::where('customer_id', $customer->id)->latest('pickup_at')->limit(20)
            ->get(['pickup_address', 'destination_address']);
        foreach ($bookings as $b) {
            foreach ([$b->destination_address, $b->pickup_address] as $addr) {
                $parts = array_map('trim', explode(',', (string) $addr));
                if (isset($parts[0]) && preg_match('/\b(ltd|limited|plc|llp|group|inc)\b\.?$/i', $parts[0])) {
                    return ['name' => $parts[0], 'address' => implode("\n", array_slice($parts, 1))];
                }
            }
        }

        return [];
    }

    /**
     * Create a business account from the office. Same record the website's "Open an
     * account" form makes, plus the main contact. "Approve now" switches Book on account
     * on straight away; the contact is emailed ONLY when the office ticks the box.
     */
    public function store(Request $request): \Illuminate\Http\RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate(self::accountRules() + [
            'contact_name' => ['required', 'string', 'max:120'],
            'contact_email' => ['required', 'email', 'max:160'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'contact_job_title' => ['nullable', 'string', 'max:120'],
            'approve_now' => ['nullable', 'boolean'],
            'email_contact' => ['nullable', 'boolean'],
        ]);

        $account = DB::transaction(function () use ($data, $request) {
            $base = Str::slug($data['name']) ?: 'account';
            $slug = $base;
            for ($n = 2; CorporateAccount::withTrashed()->where('slug', $slug)->exists(); $n++) {
                $slug = $base.'-'.$n;
            }
            $account = CorporateAccount::create(self::accountFields($data) + [
                'slug' => $slug,
                'account_code' => self::usableCode($request->input('account_code')) ?? CorporateAccount::generateAccountCode(),
                'billing_email' => ($data['billing_email'] ?? null) ?: strtolower(trim($data['contact_email'])),
                'is_active' => false,
                'notes' => trim('Created by '.$request->user()->name.' (office) '.now()->format('D d M Y, H:i')
                    .(filled($data['notes'] ?? null) ? "\n".$data['notes'] : '')),
            ]);
            $this->addContactTo($account, $data['contact_name'], $data['contact_email'],
                $data['contact_phone'] ?? null, $data['contact_job_title'] ?? null, true);

            return $account;
        });

        if ($request->boolean('approve_now')) {
            if ($request->boolean('email_contact')) {
                return $this->approve($request, $account)->with('status', $account->name.' created and approved (account no. '
                    .$account->account_code.'). Book on account is on; approval emailed to '.$data['contact_email'].'.');
            }
            $account->forceFill(['is_active' => true])->save();

            return redirect()->route('accounts.show', $account)->with('status', $account->name.' created and approved (account no. '
                .$account->account_code.'). Book on account is on. Nobody was emailed.');
        }

        return redirect()->route('accounts.show', $account)->with('status', $account->name.' created (account no. '
            .$account->account_code.'), pending. Tap Approve when you\'re ready to switch Book on account on.');
    }

    /** Edit an account's details (terms, VAT, billing email…). Never emails anyone. */
    public function update(Request $request, CorporateAccount $account): \Illuminate\Http\RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate(self::accountRules());
        $account->fill(self::accountFields($data) + ['billing_email' => ($data['billing_email'] ?? null) ?: $account->billing_email]);
        if (array_key_exists('notes', $data)) {
            $account->notes = $data['notes'];
        }
        $account->save();

        return back()->with('status', $account->name.' updated.');
    }

    /** Add a booker to the account: their email then unlocks "Account" when they book online. */
    public function addContact(Request $request, CorporateAccount $account): \Illuminate\Http\RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:32'],
            'job_title' => ['nullable', 'string', 'max:120'],
        ]);
        $exists = $account->contacts()->whereRaw('LOWER(email) = ?', [strtolower(trim($data['email']))])->exists();
        if (! $exists) {
            $this->addContactTo($account, $data['name'], $data['email'], $data['phone'] ?? null, $data['job_title'] ?? null,
                ! $account->contacts()->exists());
        }

        return back()->with('status', $exists ? $data['email'].' is already on this account.' : $data['name'].' added to '.$account->name.'.');
    }

    public function removeContact(Request $request, CorporateAccount $account, CorporateContact $contact): \Illuminate\Http\RedirectResponse
    {
        abort_unless($request->user()->isAdmin() && $contact->corporate_account_id === $account->id, 403);
        $contact->delete();
        // Unlink their customer record so they can no longer book on this account.
        if (filled($contact->email) && ! $account->contacts()->whereRaw('LOWER(email) = ?', [strtolower($contact->email)])->exists()) {
            Customer::whereRaw('LOWER(email) = ?', [strtolower(trim($contact->email))])
                ->where('corporate_account_id', $account->id)->update(['corporate_account_id' => null]);
        }

        return back()->with('status', $contact->name.' removed from '.$account->name.'.');
    }

    /** The number reserved on the form, if it's a well-formed ACC number nobody has taken. */
    private static function usableCode(mixed $code): ?string
    {
        $code = strtoupper(trim((string) $code));

        return preg_match('/^ACC\d{5}$/', $code) && ! CorporateAccount::withTrashed()->where('account_code', $code)->exists() ? $code : null;
    }

    /** "Accent wire ltd" → "Accent wire Ltd": the legal suffix always written properly. */
    public static function tidyCompanyName(string $name): string
    {
        $name = preg_replace('/\s+/', ' ', trim($name));

        return preg_replace_callback('/\b(ltd|limited|plc|llp)\b\.?$/i', fn ($m) => match (strtolower($m[1])) {
            'ltd' => 'Ltd', 'limited' => 'Limited', 'plc' => 'PLC', 'llp' => 'LLP',
        }, $name);
    }

    private static function accountRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'company_number' => ['nullable', 'string', 'max:32'],
            'vat_number' => ['nullable', 'string', 'max:32'],
            'billing_email' => ['nullable', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:32'],
            'billing_address' => ['required', 'string', 'max:500'],
            'payment_terms_days' => ['required', 'integer', 'min:0', 'max:120'],
            'cost_code_required' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    private static function accountFields(array $d): array
    {
        return [
            'name' => self::tidyCompanyName($d['name']),
            'company_number' => $d['company_number'] ?? null,
            'vat_number' => $d['vat_number'] ?? null,
            'phone' => $d['phone'] ?? null,
            'billing_address' => $d['billing_address'],
            'payment_terms_days' => (int) $d['payment_terms_days'],
            'cost_code_required' => (bool) ($d['cost_code_required'] ?? false),
        ];
    }

    /** The contact, plus their customer record linked to the account (no password: they use "Forgot password"). */
    private function addContactTo(CorporateAccount $account, string $name, string $email, ?string $phone, ?string $title, bool $primary): void
    {
        $email = strtolower(trim($email));
        CorporateContact::create([
            'corporate_account_id' => $account->id, 'name' => $name, 'email' => $email,
            'phone' => $phone, 'job_title' => $title, 'is_primary' => $primary,
        ]);
        $customer = Customer::whereRaw('LOWER(email) = ?', [$email])->first();
        if ($customer) {
            $customer->forceFill(['corporate_account_id' => $account->id])->save();
        } else {
            Customer::create(array_filter(['name' => $name, 'email' => $email, 'phone' => $phone,
                'corporate_account_id' => $account->id], fn ($v) => $v !== null && $v !== ''));
        }
    }
}
