<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class Customer extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    protected $fillable = [
        'name', 'phone', 'email', 'corporate_account_id', 'preferred_pickup_address',
        'preferred_vehicle_type_id', 'marketing_consent', 'marketing_consent_at',
        'is_vip', 'notes',
    ];

    protected $hidden = [
        'password', 'password_reset_token',
    ];

    protected function casts(): array
    {
        return [
            'marketing_consent' => 'boolean',
            'marketing_consent_at' => 'datetime',
            'is_vip' => 'boolean',
            'password' => 'hashed',
            'password_reset_expires_at' => 'datetime',
        ];
    }

    // ----- Self-service password login (My Account widget only) -------------
    // Customers can OPTIONALLY set a password to sign into the "My Account"
    // widget. This never makes them a system user — it's a lightweight, isolated
    // login layered on the customer record, kept well away from staff auth.

    /** Is the password-login schema present? Cached so it's crash-safe pre-migration. */
    public static function passwordLoginAvailable(): bool
    {
        static $has = null;

        if ($has === null) {
            try {
                $has = Schema::hasColumn('customers', 'password');
            } catch (\Throwable) {
                $has = false;
            }
        }

        return $has;
    }

    /** Has this customer set a login password? */
    public function hasPassword(): bool
    {
        return self::passwordLoginAvailable() && filled($this->password);
    }

    /** Set (hash) a login password. */
    /**
     * Find-or-create the booker for a WEBSITE booking (24-25 Nov 2026). Same email =
     * same person. A phone match is only used when no email was typed. Nothing on an
     * existing customer is ever changed from an anonymous booking.
     */
    /**
     * A merged (retired) record points at the record that replaced it (its name ends
     * "(merged into #N)", CustomerMerger). Follow it so a signed-in customer or a phone
     * match always lands on the live record (Claire Green, 4 Dec 2026).
     */
    public function canonical(): self
    {
        $c = $this;
        for ($i = 0; $i < 3 && preg_match('/\(merged into #(\d+)\)/', (string) $c->name, $m); $i++) {
            $next = static::find((int) $m[1]);
            if (! $next || $next->id === $c->id) {
                break;
            }
            $c = $next;
        }

        return $c;
    }

    /**
     * The ONE record for this email when duplicates exist (directors, 2 Dec 2026: Claire
     * Green had two records, credit on one): money on account first, then most bookings,
     * then newest. Case-insensitive.
     */
    public static function bestByEmail(?string $email): ?self
    {
        $key = strtolower(trim((string) $email));
        if ($key === '') {
            return null;
        }
        $all = static::whereRaw('lower(email) = ?', [$key])->get();
        if ($all->count() <= 1) {
            return $all->first();
        }

        return $all->sortByDesc(fn (self $c) => [abs($c->accountBalance()) > 0.009 ? 1 : 0,
            \App\Models\Booking::where('customer_id', $c->id)->count(), $c->id])->first();
    }

    public static function matchForWebBooking(string $name, ?string $phone, ?string $email): self
    {
        $phone = trim((string) $phone) ?: null;
        $email = trim((string) $email) ?: null;
        $emailKey = strtolower((string) $email);

        if ($emailKey !== '' && $found = static::bestByEmail($emailKey)) {
            return $found;
        }
        // A phone match is reused ONLY when no email was typed. An anonymous booking must
        // never attach an email to an existing customer: that email could then reset the
        // account password and see their bookings (QA 25 Nov 2026). A typed email that
        // isn't on file always makes a separate customer record.
        if ($phone && $emailKey === '' && $found = (static::where('phone', $phone)->first()
            ?? static::whereIn('phone', \App\Support\Phone::variants($phone))->first())) { // any stored format
            return $found->canonical();
        }

        return static::create(['name' => $name, 'phone' => $phone, 'email' => $email]);
    }

    /**
     * The phone typed on a web booking when it ISN'T this customer's number on file
     * (a returning customer with a new mobile, a shared PA email). The booking keeps it
     * as its own contact so masking, driver details and reminders use what was typed;
     * the customer record itself is never changed by an anonymous booking (review 25 Nov 2026).
     */
    public function typedPhoneIfDifferent(?string $typed): ?string
    {
        $typed = trim((string) $typed);
        if ($typed === '') {
            return null;
        }
        $mine = \App\Support\Phone::variants($this->phone);

        return array_intersect(\App\Support\Phone::variants($typed), $mine) ? null : $typed;
    }

    public function setLoginPassword(string $plain): void
    {
        $this->forceFill([
            'password' => $plain,
            'password_reset_token' => null,
            'password_reset_expires_at' => null,
        ])->save();
    }

    /** Verify a plaintext password against the stored hash. */
    public function checkPassword(string $plain): bool
    {
        return $this->hasPassword() && Hash::check($plain, $this->password);
    }

    /**
     * Start a forgot-password flow: store a hashed, time-limited reset token and
     * return the RAW token to email. Returns null if password login isn't available.
     */
    public function startPasswordReset(int $ttlMinutes = 60): ?string
    {
        if (! self::passwordLoginAvailable()) {
            return null;
        }

        $raw = Str::random(48);
        $this->forceFill([
            'password_reset_token' => hash('sha256', $raw),
            'password_reset_expires_at' => now()->addMinutes($ttlMinutes),
        ])->save();

        return $raw;
    }

    /** Does this raw token match an unexpired reset request? */
    public function resetTokenValid(string $raw): bool
    {
        if (blank($this->password_reset_token) || ! $this->password_reset_expires_at) {
            return false;
        }
        if ($this->password_reset_expires_at instanceof Carbon && $this->password_reset_expires_at->isPast()) {
            return false;
        }

        return hash_equals($this->password_reset_token, hash('sha256', $raw));
    }

    /** True when the customer has set a password and can sign in at My account. */
    public function hasOnlineAccount(): bool
    {
        return self::passwordLoginAvailable() && filled($this->getAttribute('password'));
    }

    /**
     * At-a-glance facts for the OFFICE (admin pages only — never shown to the customer):
     * online account, how long they've been with us, trips, business account, contact
     * details on file, VIP. Each is [label, value, tone] where tone is
     * good | warn | muted.
     *
     * @return list<array{0:string,1:string,2:string}>
     */
    public function adminFacts(): array
    {
        $trips = $this->bookings()
            ->where('is_return_leg', false)
            ->whereNotIn('status', ['cancelled', 'no_show'])
            ->count();

        $facts = [];
        $facts[] = $this->hasOnlineAccount()
            ? ['Online account', 'Yes — can sign in', 'good']
            : ['Online account', 'No', 'muted'];
        $facts[] = ['Customer since', $this->created_at ? $this->created_at->timezone(config('app.timezone'))->format('j M Y') : '—', 'muted'];
        // Includes jobs they booked for someone else (filed under the passenger).
        $trips += $this->bookedForOthers()
            ->reject(fn (Booking $b) => $b->is_return_leg || in_array($b->status?->value ?? $b->status, ['cancelled', 'no_show'], true))
            ->count();
        $facts[] = $trips <= 1
            ? ['Trips', $trips === 1 ? 'First booking' : 'None yet', 'warn']
            : ['Trips', $trips.' — returning customer', 'good'];
        if ($this->corporate_account_id) {
            $facts[] = ['Business account', (string) ($this->corporateAccount?->name ?? 'Linked'), 'good'];
        }
        $facts[] = filled($this->email) ? ['Email', 'On file', 'good'] : ['Email', 'Missing', 'warn'];
        $facts[] = filled($this->phone) ? ['Phone', 'On file', 'good'] : ['Phone', 'Missing', 'warn'];
        if ($this->is_vip) {
            $facts[] = ['VIP', 'Yes', 'good'];
        }

        return $facts;
    }

    /**
     * Bookings this person MADE for someone else, filed under the passenger's own record
     * (11 Dec 2026: Claire Green at JELD-WEN showed 19 trips; she'd booked 36, most of
     * them for colleagues). Matched on the booker stored on the job (booker email, or
     * booked_by / booker_name / "Booked by X" in the calendar notes), never by guesswork.
     *
     * @return \Illuminate\Support\Collection<int, Booking>
     */
    public function bookedForOthers(int $limit = 300): \Illuminate\Support\Collection
    {
        if (! $this->exists) {
            return collect();
        }
        $name = Booking::normaliseName($this->name);
        $email = strtolower(trim((string) $this->email));
        $useName = mb_strlen($name) >= 5 && str_contains($name, ' ') && ! str_contains($name, '(merged into');
        if (! $useName && $email === '') {
            return collect();
        }

        return Booking::query()
            ->where(fn ($q) => $q->whereNull('customer_id')->orWhere('customer_id', '!=', $this->id))
            ->where(function ($q) use ($useName, $email) {
                if ($useName) {
                    $first = strtok($this->name, ' ');
                    $q->orWhere('meta', 'like', '%'.$first.'%');
                    $q->orWhereHas('calendarEvent', fn ($c) => $c->where('description', 'like', '%'.$first.'%'));
                }
                if ($email !== '') {
                    $q->orWhere('meta', 'like', '%'.$email.'%');
                }
            })
            ->with(['calendarEvent', 'vehicleType'])
            ->orderByDesc('pickup_at')
            ->limit($limit)
            ->get()
            ->filter(function (Booking $b) use ($name, $useName, $email) {
                foreach (['booker_email', 'customer_email'] as $key) {
                    if ($email !== '' && strtolower(trim((string) ($b->meta[$key] ?? ''))) === $email) {
                        return true;
                    }
                }
                if (! $useName) {
                    return false;
                }
                // ETO stores the booker as "JELD-WEN UK - Claire Green" (company first).
                $names = array_merge($b->knownBookerNames(), [Booking::normaliseName($b->meta['eto_customer'] ?? '')]);
                foreach ($names as $n) {
                    if ($n === $name || str_ends_with($n, ' - '.$name) || str_starts_with($n, $name.' - ')) {
                        return true;
                    }
                }

                return false;
            })
            ->values();
    }

    /**
     * Other records that look like this same person: same email, or same phone with the
     * same surname (5 Dec 2026, Geoffrey Bowen on 3 records). Retired records excluded.
     *
     * @return \Illuminate\Support\Collection<int, self>
     */
    public function lookalikes(): \Illuminate\Support\Collection
    {
        $digits = substr(preg_replace('/\D/', '', (string) $this->phone), -10);
        $surname = strtolower((string) collect(preg_split('/\s+/', trim((string) $this->name)))->last());
        if (blank($this->email) && strlen($digits) !== 10) {
            return collect();
        }

        return static::query()->whereKeyNot($this->id)->where('name', 'not like', '%(merged into #%')
            ->where(function ($q) use ($digits) {
                if (filled($this->email)) {
                    $q->orWhereRaw('lower(email) = ?', [strtolower(trim($this->email))]);
                }
                if (strlen($digits) === 10) {
                    $q->orWhere('phone', 'like', '%'.substr($digits, -9));
                }
            })->get()
            ->filter(fn (self $c) => (filled($this->email) && strcasecmp(trim((string) $c->email), trim($this->email)) === 0)
                || strtolower((string) collect(preg_split('/\s+/', trim((string) $c->name)))->last()) === $surname)
            ->values();
    }

    public function corporateAccount(): BelongsTo
    {
        return $this->belongsTo(CorporateAccount::class);
    }

    public function preferredVehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class, 'preferred_vehicle_type_id');
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /** Account lines: + credit we hold for them, − money they owe us (2 Dec 2026). */
    public function balanceEntries(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CustomerBalanceEntry::class)->latest('id');
    }

    /** £ balance: above 0 = credit we hold for them; below 0 = they owe us. Crash-safe pre-migration. */
    public function accountBalance(): float
    {
        try {
            return round((float) CustomerBalanceEntry::where('customer_id', $this->id)->sum('amount'), 2);
        } catch (\Throwable $e) {
            return 0.0;
        }
    }
}
