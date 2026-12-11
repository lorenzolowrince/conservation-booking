<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PackagePrice extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'rate_card_id', 'conservation_area_id', 'market', 'rate_room_type_id', 'stay_duration_id', 'occupancy',
        'compulsory_fee', 'experience_amount', 'room_amount', 'subtotal', 'subtotal_rounded',
        'sst_amount', 'ttx_amount', 'final_total', 'manual_override_total', 'override_reason', 'generated_at',
    ];

    protected $casts = [
        'compulsory_fee' => 'decimal:2',
        'experience_amount' => 'decimal:2',
        'room_amount' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'subtotal_rounded' => 'decimal:2',
        'sst_amount' => 'decimal:2',
        'ttx_amount' => 'decimal:2',
        'final_total' => 'decimal:2',
        'manual_override_total' => 'decimal:2',
        'generated_at' => 'datetime',
    ];

    /** The per-person price guests pay: the override if set, else the generated total. */
    public function payable(): string
    {
        return $this->manual_override_total ?? $this->final_total;
    }

    public function rateCard(): BelongsTo
    {
        return $this->belongsTo(RateCard::class);
    }

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RateRoomType::class, 'rate_room_type_id');
    }

    public function stayDuration(): BelongsTo
    {
        return $this->belongsTo(StayDuration::class);
    }
}
