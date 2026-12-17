<?php

namespace App\Analytics\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Owner of websites. One for now; prepared for several (SaaS). */
class Organisation extends Model
{
    protected $table = 'analytics_organisations';

    protected $fillable = ['name', 'slug'];

    public function websites(): HasMany
    {
        return $this->hasMany(Website::class);
    }
}
