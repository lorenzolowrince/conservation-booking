<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChildRoomRule extends Model
{
    public const BASES = ['MATTRESS', 'KID_SHARED', 'KID_OWN'];

    public $timestamps = false;

    protected $fillable = ['rate_card_id', 'conservation_area_id', 'market', 'rate_room_type_id', 'basis'];

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RateRoomType::class, 'rate_room_type_id');
    }
}
