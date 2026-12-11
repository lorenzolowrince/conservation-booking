<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PackageComponent extends Model
{
    public const BASES = ['FIXED', 'NIGHTS', 'DAYS', 'NIGHTS_MINUS_1'];

    public $timestamps = false;

    protected $fillable = ['rate_card_id', 'conservation_area_id', 'rate_item_id', 'qty_basis', 'qty_fixed', 'sort_order'];

    protected $casts = ['qty_fixed' => 'decimal:2'];

    public function rateCard(): BelongsTo
    {
        return $this->belongsTo(RateCard::class);
    }

    public function rateItem(): BelongsTo
    {
        return $this->belongsTo(RateItem::class);
    }

    /** Quantity per person for a stay of the given length. */
    public function quantityFor(int $nights, int $days): float
    {
        return match ($this->qty_basis) {
            'FIXED' => (float) $this->qty_fixed,
            'NIGHTS' => $nights,
            'DAYS' => $days,
            'NIGHTS_MINUS_1' => max($nights - 1, 0),
        };
    }
}
