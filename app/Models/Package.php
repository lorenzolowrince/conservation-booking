<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Package extends Model
{
    use HasFactory, \App\Models\Concerns\HasPhoto;

    protected $fillable = [
        'conservation_area_id', 'name', 'slug', 'description',
        'duration_days', 'min_pax', 'max_pax', 'daily_capacity',
        'price_per_person', 'price_per_person_foreigner',
        'inclusions', 'exclusions', 'itinerary', 'image',
        'is_active', 'sort_order',
    ];

    protected $casts = [
        'inclusions' => 'array',
        'exclusions' => 'array',
        'itinerary' => 'array',
        'is_active' => 'boolean',
        'price_per_person' => 'decimal:2',
        'price_per_person_foreigner' => 'decimal:2',
    ];

    /** Per-person "from" price shown on the website for Malaysians (Visitor Rates if the area has them). */
    public function getDisplayPriceAttribute(): ?float
    {
        return app(\App\Services\Rates\PackageDisplayPrices::class)->for($this)['local'];
    }

    /** As display_price, for non-Malaysians. */
    public function getDisplayPriceForeignerAttribute(): ?float
    {
        return app(\App\Services\Rates\PackageDisplayPrices::class)->for($this)['intl'];
    }

    /** True when the shown prices come from Visitor Rates (they then vary by room and stay). */
    public function getPricedFromRatesAttribute(): bool
    {
        return app(\App\Services\Rates\PackageDisplayPrices::class)->for($this)['from_rates'];
    }

    public function conservationArea(): BelongsTo
    {
        return $this->belongsTo(ConservationArea::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
