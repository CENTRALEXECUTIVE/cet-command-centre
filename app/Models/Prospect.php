<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A B2B outreach prospect (Outreach page, /outreach). Emails are drafted here
 * but SENT BY A DIRECTOR from their own mailbox via a mailto: link — the server
 * never sends anything to a prospect.
 *
 * Do-not-contact is permanent: once set it can't be changed back from the app,
 * the email buttons disappear, and a CSV re-import never re-opens it.
 */
class Prospect extends Model
{
    public const STATUSES = [
        'new' => 'New',
        'emailed' => 'Emailed',
        'follow_up_1' => 'Follow-up 1 sent',
        'follow_up_2' => 'Follow-up 2 sent',
        'replied' => 'Replied',
        'meeting' => 'Meeting booked',
        'proposal' => 'Proposal sent',
        'account_opened' => 'Account opened',
        'not_interested' => 'Not interested',
        'do_not_contact' => 'Do not contact',
    ];

    /** Finished — never in the follow-ups-due list. */
    public const CLOSED = ['account_opened', 'not_interested', 'do_not_contact'];

    /** Counted as "they replied" for the reply rate. */
    public const REPLIED = ['replied', 'meeting', 'proposal', 'account_opened'];

    /**
     * The send sequence: current status => [status after this send, days until
     * the next action]. First email → day-4 follow-up → day-10 follow-up → after
     * 8 more quiet days the prospect is flagged to close as "no reply".
     */
    public const SEQUENCE = [
        'new' => ['emailed', 4],
        'emailed' => ['follow_up_1', 6],
        'follow_up_1' => ['follow_up_2', 8],
    ];

    protected $fillable = [
        'company', 'segment', 'town', 'website', 'why_they_need_us', 'contact_role',
        'contact_name', 'contact_email', 'cc_email', 'cc_name', 'contact_phone', 'linkedin_url', 'fit_score',
        'companies_house_number',
        'angle', 'source_url', 'email_subject', 'email_body', 'status', 'owner_id',
        'next_action_at', 'last_contacted_at', 'replied_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'fit_score' => 'integer',
            'next_action_at' => 'date',
            'last_contacted_at' => 'datetime',
            'replied_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Prospect $p) {
            $p->dedupe_key = static::dedupeKey((string) $p->company, $p->town);
        });
    }

    /** lower(company) | lower(town), whitespace-collapsed — the uniqueness key. */
    public static function dedupeKey(string $company, ?string $town): string
    {
        $norm = fn (?string $s) => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $s)));

        return mb_substr($norm($company).'|'.$norm($town), 0, 255);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** People to reach here on LinkedIn (Companies House officers + office-added roles). */
    public function contacts(): HasMany
    {
        return $this->hasMany(ProspectContact::class)->orderBy('id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(ProspectActivity::class)->latest('id');
    }

    public function log(string $type, ?string $body = null, ?int $userId = null): ProspectActivity
    {
        return $this->activities()->create([
            'type' => $type,
            'body' => $body,
            'user_id' => $userId ?? auth()->id(),
        ]);
    }

    /**
     * Follow-ups never fall on a weekend (directors, Nov 2026): a Saturday or
     * Sunday date moves to the following Monday, because nobody reads business
     * email then.
     */
    public static function workingDay(Carbon $date): Carbon
    {
        $d = $date->copy();
        if ($d->isSaturday()) {
            $d->addDays(2);
        } elseif ($d->isSunday()) {
            $d->addDay();
        }

        return $d;
    }

    /** next_action_at on or before today, and not closed. */
    /** Segment words that mark a PARTNER (another operator / agency), not a business client. */
    public const PARTNER_WORDS = ['chauffeur', 'transfer', 'ground transport', 'taxi', 'cab ', 'cab booking', 'partner',
        'travel management', 'tmc', 'dmc', 'marketplace', 'coach', 'managed transport', 'event travel',
        'car company', 'limousine', 'tour operator'];

    /** Partner prospects (chauffeur/transfer firms, TMCs, DMCs, marketplaces). */
    public function scopePartners(Builder $q): Builder
    {
        return $q->where(function (Builder $w) {
            foreach (self::PARTNER_WORDS as $word) {
                $w->orWhereRaw('lower(coalesce(segment, \'\')) like ?', ['%'.$word.'%']);
            }
        });
    }

    /** Business clients — everything that isn't a partner. */
    public function scopeBusinesses(Builder $q): Builder
    {
        return $q->where(function (Builder $w) {
            foreach (self::PARTNER_WORDS as $word) {
                $w->whereRaw('lower(coalesce(segment, \'\')) not like ?', ['%'.$word.'%']);
            }
        });
    }

    public function isPartner(): bool
    {
        $seg = strtolower((string) $this->segment);
        foreach (self::PARTNER_WORDS as $word) {
            if (str_contains($seg, $word)) {
                return true;
            }
        }

        return false;
    }

    public function scopeFollowUpsDue(Builder $q): Builder
    {
        return $q->whereNotNull('next_action_at')
            ->whereDate('next_action_at', '<=', Carbon::today()->toDateString())
            ->whereNotIn('status', self::CLOSED);
    }

    public function isDoNotContact(): bool
    {
        return $this->status === 'do_not_contact';
    }

    public function isClosed(): bool
    {
        return in_array($this->status, self::CLOSED, true);
    }

    /** Email buttons are shown only with an address and never for do-not-contact. */
    public function canEmail(): bool
    {
        return ! $this->isDoNotContact() && filled($this->contact_email);
    }

    /** [next status, days] for "Mark emailed", or null when the sequence is done. */
    public function nextSend(): ?array
    {
        return self::SEQUENCE[$this->status] ?? null;
    }

    /** Label for the "Mark emailed" button at this stage. */
    public function markEmailedLabel(): ?string
    {
        return match ($this->status) {
            'new' => 'Mark emailed',
            'emailed' => 'Mark day-4 follow-up sent',
            'follow_up_1' => 'Mark day-10 follow-up sent',
            default => null,
        };
    }

    /** Both follow-ups sent, quiet for 8 days → suggest closing as no reply. */
    public function suggestCloseNoReply(): bool
    {
        // Partner firms stop after ONE follow-up (directors, 18 Dec 2026).
        return ($this->status === 'follow_up_2' || ($this->status === 'follow_up_1' && $this->isPartner()))
            && $this->next_action_at
            && $this->next_action_at->lte(Carbon::today());
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst(str_replace('_', ' ', (string) $this->status));
    }

    /** "Prof Ben Morgan (CEO …)" → "Ben"; blank when unknown. */
    public function firstName(): string
    {
        $name = trim((string) preg_replace('/\(.*?\)/', '', (string) $this->contact_name));
        $parts = preg_split('/\s+/', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        while ($parts && preg_match('/^(mr|mrs|ms|miss|dr|prof|sir|dame)\.?$/i', $parts[0])) {
            array_shift($parts);
        }

        return $parts[0] ?? '';
    }

    /**
     * The first name to greet in an email — only when the email address really
     * reaches that person. A shared inbox (enquiries@, sales@, info@…) or an
     * address for someone else (charles@ when the contact is Garry) greets the
     * company team instead, so a stranger never opens "Dear Ben,". Empty = team.
     */
    public function greetingName(): string
    {
        $first = $this->firstName();
        $local = strtolower((string) strstr((string) $this->contact_email, '@', true));
        if ($first === '' || $local === '') {
            return $first;
        }

        $token = preg_split('/[._\-+0-9]/', $local, -1, PREG_SPLIT_NO_EMPTY)[0] ?? $local;
        if (in_array($local, self::SHARED_INBOXES, true) || in_array($token, self::SHARED_INBOXES, true)) {
            return '';
        }

        // A personal address starts with the person's name or initial
        // (ben@, ben.morgan@, bmorgan@, b.morgan@). Anything else is someone else's.
        return str_starts_with($token, mb_strtolower(mb_substr($first, 0, 1))) ? $first : '';
    }

    /** Local parts that are shared inboxes, never one named person. */
    /**
     * Not our market (directors, 3 Dec 2026): councils and public-sector passenger
     * transport (school / SEND runs, supplier frameworks) and care companies.
     * Never picked for outreach.
     */
    public const NOT_TARGET_WORDS = ['council', 'passenger transport', 'dps', 'dynamic purchasing', 'send transport', 'school transport',
        // Care companies (3 Dec 2026: Cygnet, Voyage Care): residents' transport isn't executive work.
        'care', 'social care', 'care home', 'care centre', 'nursing', 'residential home', 'supported living', 'cygnet', 'voyage care'];

    public const NOT_TARGET_EMAIL_PREFIXES = ['procurement@', 'taxitransport@', 'passengertransport@', 'schooltransport@', 'referrals@', 'sc.referrals@'];

    public function isNotTarget(): bool
    {
        $name = ' '.mb_strtolower((string) $this->company).' ';
        $email = mb_strtolower((string) $this->contact_email);

        // A private hospital or a case-management firm isn't a care company, even with
        // "care" in its name (Park Hill Hospital / Ramsay Health Care, CCMS).
        if (preg_match('/\b(hospital|case management)\b/u', $name)) {
            return collect(self::NOT_TARGET_EMAIL_PREFIXES)->contains(fn ($pre) => str_starts_with($email, $pre));
        }
        // Whole words only, so "Carey" (a chauffeur partner) never reads as "care".
        return collect(self::NOT_TARGET_WORDS)->contains(fn ($w) => preg_match('/\b'.preg_quote($w, '/').'\b/u', $name) === 1)
            || collect(self::NOT_TARGET_EMAIL_PREFIXES)->contains(fn ($pre) => str_starts_with($email, $pre));
    }

    public const SHARED_INBOXES = [
        'info', 'enquiries', 'enquiry', 'enquire', 'sales', 'hello', 'hi', 'contact', 'contactus', 'admin', 'office',
        'reception', 'bookings', 'booking', 'events', 'corpevents', 'event', 'support', 'team', 'mail', 'general',
        'customercare', 'customerservice', 'customerservices', 'supplier', 'suppliers', 'procurement', 'purchasing',
        'travel', 'res', 'reservations', 'hr', 'accounts', 'marketing', 'partners', 'partnerships', 'partner',
        'operations', 'ops', 'help', 'service', 'services', 'newbusiness', 'business', 'press', 'media', 'careers',
    ];
}
