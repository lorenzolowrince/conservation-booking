<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DayVisitRate extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'rate_card_id', 'conservation_area_id', 'visitor_category_id',
        'item_name', 'malaysian_rate', 'non_malaysian_rate', 'unit',
    ];

    protected $casts = ['malaysian_rate' => 'decimal:2', 'non_malaysian_rate' => 'decimal:2'];

    public function rateCard(): BelongsTo
    {
        return $this->belongsTo(RateCard::class);
    }

    public function conservationArea(): BelongsTo
    {
        return $this->belongsTo(ConservationArea::class);
    }

    public function visitorCategory(): BelongsTo
    {
        return $this->belongsTo(VisitorCategory::class);
    }

    public function isFree(): bool
    {
        return (float) $this->malaysian_rate === 0.0 && (float) $this->non_malaysian_rate === 0.0;
    }
}
