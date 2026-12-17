<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A person to reach at a prospect, approached on LinkedIn BY HAND (directors,
 * 17 Dec 2026). The Command Centre finds them (Companies House), builds the
 * LinkedIn search and drafts the note + message; a person sends them.
 */
class ProspectContact extends Model
{
    public const STATUSES = [
        'to_find' => 'To find on LinkedIn',
        'found' => 'Profile found',
        'request_sent' => 'Connection request sent',
        'connected' => 'Connected',
        'messaged' => 'Message sent',
        'replied' => 'Replied',
        'not_found' => 'Not on LinkedIn',
        'do_not_contact' => 'Do not contact',
    ];

    protected $fillable = [
        'prospect_id', 'name', 'role', 'source', 'appointed_on', 'linkedin_url', 'status', 'last_action_at', 'notes',
    ];

    protected function casts(): array
    {
        return ['appointed_on' => 'date', 'last_action_at' => 'datetime'];
    }

    public function prospect(): BelongsTo
    {
        return $this->belongsTo(Prospect::class);
    }

    public function firstName(): string
    {
        return (string) \Illuminate\Support\Str::of($this->name)->trim()->before(' ');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
