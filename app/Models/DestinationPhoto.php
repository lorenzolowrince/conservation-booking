<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The uploaded photo of a destination that is not a conservation area
 * (Admin > Destination Photos). `image_key` is a ResponsiveImage key;
 * `credit` is an optional line such as "Photo: Hello Sabah".
 */
class DestinationPhoto extends Model
{
    protected $fillable = ['destination', 'image_key', 'credit', 'updated_by'];
}
