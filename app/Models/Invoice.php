<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    protected $fillable = [
        'invoice_number', 'corporate_account_id', 'period_start', 'period_end',
        'subtotal', 'vat_amount', 'total', 'status', 'issued_at', 'due_at', 'paid_at', 'emailed_at', 'pdf_path', 'payment_link',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'issued_at' => 'date',
            'due_at' => 'date',
            'paid_at' => 'date',
            'emailed_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'vat_amount' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    /** Sent and not yet paid (issued or overdue). */
    public function scopeOutstanding(\Illuminate\Database\Eloquent\Builder $q): \Illuminate\Database\Eloquent\Builder
    {
        return $q->whereIn('status', ['issued', 'overdue']);
    }

    /** Outstanding and past its due date. */
    public function scopeOverdue(\Illuminate\Database\Eloquent\Builder $q): \Illuminate\Database\Eloquent\Builder
    {
        return $q->outstanding()->whereNotNull('due_at')->whereDate('due_at', '<', now()->toDateString());
    }

    public function isOutstanding(): bool
    {
        return in_array($this->status, ['issued', 'overdue'], true);
    }

    public function isOverdue(): bool
    {
        return $this->isOutstanding() && $this->due_at && $this->due_at->lt(today());
    }

    public function daysOverdue(): int
    {
        return $this->isOverdue() ? (int) $this->due_at->diffInDays(today()) : 0;
    }

    public function corporateAccount(): BelongsTo
    {
        return $this->belongsTo(CorporateAccount::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }
}
