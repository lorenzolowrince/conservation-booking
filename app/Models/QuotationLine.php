<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['quotation_id', 'customised_item_id', 'section', 'description', 'unit', 'qty', 'rate', 'amount', 'sort_order'];

    protected $casts = ['qty' => 'decimal:2', 'rate' => 'decimal:2', 'amount' => 'decimal:2'];

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }
}
