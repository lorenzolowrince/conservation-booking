<?php

namespace App\Analytics\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An anonymous visitor ID (a hash; never an IP address or a person's details). */
class Visitor extends Model
{
    protected $table = 'analytics_visitors';

    public $timestamps = false;

    protected $fillable = ['website_id', 'visitor_hash', 'is_persistent', 'first_seen_at', 'last_seen_at', 'sessions_count'];

    protected function casts(): array
    {
        return [
            'is_persistent' => 'boolean',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(Session::class);
    }
}
