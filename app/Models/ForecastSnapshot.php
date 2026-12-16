<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What the occupancy forecast said on snapshot_date for one room type and night (occupancy:snapshot). */
class ForecastSnapshot extends Model
{
    protected $fillable = ['snapshot_date', 'stay_date', 'conservation_area_id', 'accommodation_type_id',
        'lead_days', 'capacity', 'on_books', 'forecast', 'method'];

    protected $casts = ['snapshot_date' => 'date', 'stay_date' => 'date', 'forecast' => 'float'];
}
