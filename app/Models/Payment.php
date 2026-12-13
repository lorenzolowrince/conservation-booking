<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One payment or refund on a booking. Amounts are positive; the type says
 * which way the money went. Mistakes are voided, never deleted.
 */
class Payment extends Model
{
    public const TYPE_PAYMENT = 'payment';
    public const TYPE_REFUND = 'refund';

    public const METHODS = [
        'cash' => 'Cash',
        'bank_transfer' => 'Bank transfer',
        'card' => 'Card',
        'online' => 'Online payment',
        'cheque' => 'Cheque',
        'other' => 'Other',
    ];

    protected $fillable = [
        'booking_id', 'conservation_area_id', 'type', 'amount', 'method', 'reference', 'paid_on', 'notes',
        'recorded_by', 'voided_at', 'voided_by', 'void_reason',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'paid_on' => 'date',
        'voided_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new \LogicException('Payment records cannot be deleted; void them instead.'));
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function scopeValid(Builder $query): Builder
    {
        return $query->whereNull('voided_at');
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    public function methodLabel(): ?string
    {
        return $this->method ? (self::METHODS[$this->method] ?? ucfirst(str_replace('_', ' ', $this->method))) : null;
    }
}
