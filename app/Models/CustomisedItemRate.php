<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomisedItemRate extends Model
{
    public $timestamps = false;

    protected $fillable = ['customised_item_id', 'visitor_category_id', 'rate'];

    protected $casts = ['rate' => 'decimal:2'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(CustomisedItem::class, 'customised_item_id');
    }

    public function visitorCategory(): BelongsTo
    {
        return $this->belongsTo(VisitorCategory::class);
    }
}
