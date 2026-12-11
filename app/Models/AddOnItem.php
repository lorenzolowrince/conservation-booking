<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AddOnItem extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'rate_card_id', 'conservation_area_id', 'code', 'name', 'malaysian_rate', 'non_malaysian_rate',
        'unit', 'min_pax', 'max_pax', 'min_days', 'is_active',
    ];

    protected $casts = ['malaysian_rate' => 'decimal:2', 'non_malaysian_rate' => 'decimal:2', 'is_active' => 'boolean'];

    public function rateCard(): BelongsTo
    {
        return $this->belongsTo(RateCard::class);
    }
}
