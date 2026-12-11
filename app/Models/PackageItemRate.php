<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PackageItemRate extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'rate_card_id', 'conservation_area_id', 'market', 'rate_item_id',
        'rate_room_type_id', 'stay_duration_id', 'adult_rate', 'child_rate',
    ];

    protected $casts = ['adult_rate' => 'decimal:2', 'child_rate' => 'decimal:2'];

    public function rateCard(): BelongsTo
    {
        return $this->belongsTo(RateCard::class);
    }

    public function rateItem(): BelongsTo
    {
        return $this->belongsTo(RateItem::class);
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
