<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomisedItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['rate_card_id', 'conservation_area_id', 'section', 'name', 'unit', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function rateCard(): BelongsTo
    {
        return $this->belongsTo(RateCard::class);
    }

    public function rates(): HasMany
    {
        return $this->hasMany(CustomisedItemRate::class);
    }
}
