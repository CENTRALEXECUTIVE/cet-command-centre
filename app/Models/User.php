<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'is_super_admin',
        'phone',
        'is_active',
        'last_login_at',
        'notification_preferences',
        'must_change_password',
        'alerts_busy_until',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'is_super_admin' => 'boolean',
            'must_change_password' => 'boolean',
            'role' => UserRole::class,
            'notification_preferences' => 'array',
            'alerts_busy_until' => 'datetime',
        ];
    }

    // ----- Availability for emergency alert routing -----------------------

    /** On an active CET job right now (en route / at pickup / passenger on board). */
    public function onActiveJob(): bool
    {
        return \App\Models\Booking::where('driver_id', $this->id)
            ->whereIn('status', [
                \App\Enums\BookingStatus::EnRoute->value,
                \App\Enums\BookingStatus::Arrived->value,
                \App\Enums\BookingStatus::Collected->value,
            ])->exists();
    }

    /**
     * Should emergency alerts (the loud call) SKIP this director? True when they've
     * flagged themselves busy (still in date) or are on an active CET job — so the
     * call routes to whoever's free and never blares next to a passenger.
     */
    public function busyForAlerts(): bool
    {
        if ($this->alerts_busy_until && $this->alerts_busy_until->isFuture()) {
            return true;
        }

        return $this->onActiveJob();
    }

    /** Manually held their alerts (the toggle), still in date. */
    public function alertsHeld(): bool
    {
        return $this->alerts_busy_until && $this->alerts_busy_until->isFuture();
    }

    public function holdAlertsFor(int $minutes): void
    {
        $this->forceFill(['alerts_busy_until' => now()->addMinutes(max(1, $minutes))])->save();
    }

    public function releaseAlerts(): void
    {
        $this->forceFill(['alerts_busy_until' => null])->save();
    }

    // ----- Admin alert preferences ----------------------------------------

    /** The admin-alert event types a preference toggle exists for. */
    public const ALERT_TYPES = [
        'at_risk' => 'Driver not set off — job at risk',
        'unacted' => 'Driver ignoring nudges',
        'unallocated' => 'Job unallocated near pickup',
        'driver_checked_in' => 'Driver checked in (getting ready)',
        'driver_set_off' => 'Driver has set off',
        'driver_arrived' => 'Driver arrived at pickup',
        'driver_on_board' => 'Passenger picked up',
        'driver_complete' => 'Job completed',
        'reminder_due' => 'Pickup reminder due to send',
        'no_show_cancel' => 'No-show / cancellation',
        'calendar_import' => 'New booking from the calendar',
        'flight_update' => 'Flight delay / cancellation / early landing',
        'child_seats' => 'Child seat not confirmed collected',
        'web_booking' => 'New booking request from the website',
        'masked_message' => 'Message on the masked line (directors only)',
        'masked_call' => 'Call on the masked line (directors only)',
        'outreach_reply' => 'A company replied to our outreach email',
        'customer_balance' => 'A customer who owes money (or has credit) books',
        'claude_action' => 'Claude made a booking or used credit on your instruction',
        'location_blocked' => 'Driver blocked from a status (wrong place / no location)',
        'ai_call' => 'AI phone agent: booking request, message or transfer',
        'awaiting_payment' => 'Website booking still awaiting payment',
        'payment_received' => 'Card payment received',
        'web_rejected' => 'Website refused a booking (customer needs help)',
        'price_watch' => 'Website prices wrong (24/7 price watch)',
        'price_on_request' => 'A website customer is seeing "On request" (live)',
        'account_request' => 'New account sign-up (business or personal)',
        'invoice_overdue' => 'A business account invoice is overdue',
    ];

    /** Preference defaults: every alert on, critical-only off, chime/alarm off. */
    public function alertPreferences(): array
    {
        return array_merge(
            array_fill_keys(array_keys(self::ALERT_TYPES), true),
            ['critical_only' => false, 'chime' => false, 'alarm' => false],
            $this->notification_preferences ?? [],
        );
    }

    /** Should this admin receive a push for this event type at this severity? */
    public function wantsAlert(string $type, string $severity = 'info'): bool
    {
        if (! $this->is_active || ! $this->isAdmin()) {
            return false;
        }

        $prefs = $this->alertPreferences();

        if (($prefs['critical_only'] ?? false) && $severity !== 'critical') {
            return false;
        }

        return (bool) ($prefs[$type] ?? true);
    }

    // ----- Relationships -------------------------------------------------

    public function driverProfile(): HasOne
    {
        return $this->hasOne(DriverProfile::class);
    }

    /**
     * This driver's entry in the Drivers directory (`cover_drivers`), linked by
     * user_id — the office's up-to-date record of their phone + vehicle reg. It's
     * the source of truth for contacting them, so a stale account field can't send
     * a job to the wrong person.
     */
    public function coverDriver(): HasOne
    {
        return $this->hasOne(CoverDriver::class);
    }

    /**
     * The driver's "known as" nickname — how the OFFICE refers to them (e.g.
     * "Hamza E Class"), or null. NEVER used in customer-facing messages.
     */
    public function nickname(): ?string
    {
        $nick = trim((string) ($this->driverProfile?->nickname ?? ''));

        return $nick !== '' ? $nick : null;
    }

    /**
     * The internal label for the office — the nickname when set, else the real
     * name. Use this on Command Centre screens so staff recognise who it is;
     * reminders and anything sent to a customer must use ->name (the real name).
     */
    public function knownAs(): string
    {
        return $this->nickname() ?? $this->name;
    }

    /**
     * Real name with the nickname in brackets when they differ — for admin
     * screens where showing both is clearest, e.g. "Hamza Ali (E Class)".
     */
    public function nameWithNickname(): string
    {
        $nick = $this->nickname();

        return ($nick !== null && strcasecmp($nick, $this->name) !== 0)
            ? $this->name.' ('.$nick.')'
            : $this->name;
    }

    public function driverDocuments(): HasMany
    {
        return $this->hasMany(DriverDocument::class);
    }

    /** Devices this user has enabled push notifications on. */
    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    public function corporateAccounts(): BelongsToMany
    {
        return $this->belongsToMany(CorporateAccount::class)
            ->withPivot('can_view_all_account_bookings')
            ->withTimestamps();
    }

    /** Jobs assigned to this user as the driver. */
    public function driverBookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'driver_id');
    }

    public function createdBookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'created_by');
    }

    // ----- Role helpers --------------------------------------------------

    public function hasRole(UserRole $role): bool
    {
        return $this->role === $role;
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    /** A super admin can manage all users, including other admins. */
    public function isSuperAdmin(): bool
    {
        return (bool) $this->is_super_admin && $this->role === UserRole::Admin;
    }

    /**
     * Does this user have a real email login? A driver added without an email
     * carries a non-routable "@no-login.cet" placeholder so the account can exist
     * without a login — they're dispatched and messaged on their phone instead.
     */
    public function hasAppLogin(): bool
    {
        return filled($this->email) && ! str_ends_with((string) $this->email, '@no-login.cet');
    }

    /** The email to SHOW — null for a placeholder login, so the UI shows "—". */
    public function displayEmail(): ?string
    {
        return $this->hasAppLogin() ? $this->email : null;
    }

    public function isDriver(): bool
    {
        return $this->role === UserRole::Driver;
    }

    public function isCorporateClient(): bool
    {
        return $this->role === UserRole::CorporateClient;
    }
}
