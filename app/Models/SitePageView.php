<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One page viewed during a website visit (docs/website-visits.md). */
class SitePageView extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['viewed_at' => 'datetime'];

    public function visit(): BelongsTo
    {
        return $this->belongsTo(SiteVisit::class, 'visit_id');
    }
}
