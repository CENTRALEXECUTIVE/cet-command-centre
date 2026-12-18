<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CorporateAccount extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name', 'company_number', 'slug', 'account_code', 'billing_email', 'phone', 'billing_address',
        'vat_number', 'cost_code_required', 'payment_terms_days', 'is_active', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'cost_code_required' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // The Review page caches a name→account lookup; bust it when a business
        // is added/renamed/removed so grouping picks the change up at once.
        $forget = fn () => \Illuminate\Support\Facades\Cache::forget('corporate_name_map');
        static::saved($forget);
        static::deleted($forget);
    }

    /**
     * A professional account number: "ACC" followed by a random 5-digit number (e.g.
     * "ACC40318"). Directors, 18 Dec 2026: ACC so it can't be mistaken for a booking
     * (CET-01949A) or an invoice (CET-2026-0001); random so it never reveals how many
     * accounts we have. Existing accounts keep their numbers. Unique across all accounts.
     */
    public static function generateAccountCode(): string
    {
        do {
            $code = 'ACC'.random_int(10000, 99999);
        } while (static::withTrashed()->where('account_code', $code)->exists());

        return $code;
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(CorporateContact::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot('can_view_all_account_bookings')
            ->withTimestamps();
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
