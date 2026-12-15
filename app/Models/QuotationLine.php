<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['quotation_id', 'customised_item_id', 'visitor_category_id', 'section', 'description', 'unit', 'qty', 'rate', 'amount', 'sort_order'];

    protected $casts = ['qty' => 'decimal:2', 'rate' => 'decimal:2', 'amount' => 'decimal:2'];

    /** The category this line is priced at (null: the quotation's category). */
    public function visitorCategory(): BelongsTo
    {
        return $this->belongsTo(VisitorCategory::class);
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }
}
