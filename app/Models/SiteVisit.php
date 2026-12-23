<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One visit to the public website (docs/website-visits.md). */
class SiteVisit extends Model
{
    public $timestamps = false;

    public const CHANNELS = [
        'direct' => 'Direct',
        'organic' => 'Search',
        'social' => 'Social',
        'referral' => 'Referral',
        'email' => 'Email',
        'paid' => 'Paid',
    ];

    protected $guarded = ['id'];

    protected $casts = [
        'started_at' => 'datetime',
        'last_activity_at' => 'datetime',
        'is_bounce' => 'boolean',
    ];

    public function pageViews(): HasMany
    {
        return $this->hasMany(SitePageView::class, 'visit_id');
    }
}
