<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of a booking's price, copied from the rates when the booking was made. */
class BookingPriceLine extends Model
{
    public const PACKAGE = 'PACKAGE';
    public const ADDON = 'ADDON';
    public const DAY_VISIT = 'DAY_VISIT';
    public const TO_CONFIRM = 'TO_CONFIRM';
    public const LEGACY = 'LEGACY';
    public const CUSTOMISED = 'CUSTOMISED'; // customised-tour item
    public const CHARGE = 'CHARGE';         // admin charge or discount (customised tours)

    protected $fillable = [
        'booking_id', 'rate_card_id', 'kind', 'description', 'market', 'rate_room_type_id', 'stay_duration_id',
        'occupancy', 'visitor_category_id', 'add_on_item_id', 'qty', 'unit_price', 'amount', 'included_tax', 'sort_order',
    ];

    protected $casts = ['unit_price' => 'decimal:2', 'amount' => 'decimal:2', 'included_tax' => 'decimal:2'];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function rateCard(): BelongsTo
    {
        return $this->belongsTo(RateCard::class);
    }

    public function isToConfirm(): bool
    {
        return $this->unit_price === null;
    }
}
