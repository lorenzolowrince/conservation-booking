<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RateCard extends Model
{
    public const DRAFT = 'DRAFT';
    public const ACTIVE = 'ACTIVE';
    public const ARCHIVED = 'ARCHIVED';

    protected $fillable = [
        'name', 'year', 'valid_from', 'valid_to', 'status',
        'admin_charge_pct', 'sst_pct', 'ttx_per_night_intl', 'round_up_to',
        'transfer_schedule_note', 'cloned_from_id', 'notes', 'approved_by', 'approved_at',
    ];

    protected $casts = [
        'valid_from' => 'date',
        'valid_to' => 'date',
        'approved_at' => 'datetime',
        'admin_charge_pct' => 'decimal:2',
        'sst_pct' => 'decimal:2',
        'ttx_per_night_intl' => 'decimal:2',
        'round_up_to' => 'decimal:2',
    ];

    /** The ACTIVE card whose validity period covers the given (visit) date. */
    public static function activeOn($date): ?self
    {
        $day = \Illuminate\Support\Carbon::parse($date)->toDateString();

        return static::where('status', self::ACTIVE)
            ->whereDate('valid_from', '<=', $day)
            ->whereDate('valid_to', '>=', $day)
            ->orderByDesc('valid_from')
            ->first();
    }

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }

    public function clonedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'cloned_from_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function dayVisitRates(): HasMany
    {
        return $this->hasMany(DayVisitRate::class);
    }

    public function packageItemRates(): HasMany
    {
        return $this->hasMany(PackageItemRate::class);
    }

    public function packageComponents(): HasMany
    {
        return $this->hasMany(PackageComponent::class);
    }

    public function childRoomRules(): HasMany
    {
        return $this->hasMany(ChildRoomRule::class);
    }

    public function packagePrices(): HasMany
    {
        return $this->hasMany(PackagePrice::class);
    }

    public function addOnItems(): HasMany
    {
        return $this->hasMany(AddOnItem::class);
    }

    public function customisedItems(): HasMany
    {
        return $this->hasMany(CustomisedItem::class);
    }

    public function changeLog(): HasMany
    {
        return $this->hasMany(RateChangeLog::class);
    }
}
