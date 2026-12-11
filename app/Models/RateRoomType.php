<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RateRoomType extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'conservation_area_id', 'accommodation_type_id', 'code', 'name',
        'allow_single', 'allow_twin', 'sort_order', 'is_active',
    ];

    protected $casts = ['allow_single' => 'boolean', 'allow_twin' => 'boolean', 'is_active' => 'boolean'];

    public function conservationArea(): BelongsTo
    {
        return $this->belongsTo(ConservationArea::class);
    }

    /** Optional link to the inventory row the availability engine checks. */
    public function accommodationType(): BelongsTo
    {
        return $this->belongsTo(AccommodationType::class);
    }
}
