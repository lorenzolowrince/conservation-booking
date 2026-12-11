<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class BookingType extends Model
{
    public const PACKAGE = 'PACKAGE';
    public const DAY_VISIT = 'DAY_VISIT';
    public const CUSTOMISED = 'CUSTOMISED';

    public $timestamps = false;

    protected $fillable = ['code', 'name'];

    public function conservationAreas(): BelongsToMany
    {
        return $this->belongsToMany(ConservationArea::class, 'area_booking_types')->withPivot('is_active');
    }
}
