<?php

namespace App\Analytics\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One visit: page views and events with no gap longer than the session timeout. */
class Session extends Model
{
    public const SOURCES = [
        'direct' => 'Direct',
        'organic' => 'Organic Search',
        'paid' => 'Paid Search',
        'social' => 'Social Media',
        'referral' => 'Referral',
        'email' => 'Email',
    ];

    protected $table = 'analytics_sessions';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $attributes = [
        'duration_seconds' => 0,
        'page_views' => 0,
        'events_count' => 0,
        'is_new' => true,
        'is_bounce' => true,
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'is_new' => 'boolean',
            'is_bounce' => 'boolean',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function visitor(): BelongsTo
    {
        return $this->belongsTo(Visitor::class);
    }

    public function pageViews(): HasMany
    {
        return $this->hasMany(PageView::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }
}
