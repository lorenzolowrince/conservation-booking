<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomisedItem extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'rate_card_id', 'conservation_area_id', 'section', 'category', 'name', 'unit', 'charge_basis', 'cost_type',
        'meal_code', 'basic_lodging', 'customised_visitor_type_id', 'is_public', 'settings_reviewed', 'sort_order', 'is_active',
    ];

    protected $casts = ['is_active' => 'boolean', 'basic_lodging' => 'boolean', 'is_public' => 'boolean', 'settings_reviewed' => 'boolean'];

    /** Compulsory fees and direct costs are never discounted. */
    public function isDiscountable(): bool
    {
        return $this->cost_type === 'STANDARD';
    }

    public function visitorType(): BelongsTo
    {
        return $this->belongsTo(CustomisedVisitorType::class, 'customised_visitor_type_id');
    }

    public function rateCard(): BelongsTo
    {
        return $this->belongsTo(RateCard::class);
    }

    public function rates(): HasMany
    {
        return $this->hasMany(CustomisedItemRate::class);
    }
}
