<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class VisitorCategory extends Model
{
    public const DAY_VISIT = 'DAY_VISIT';
    public const CUSTOMISED = 'CUSTOMISED';

    public $timestamps = false;

    protected $fillable = ['code', 'name', 'age_min', 'age_max', 'usage_type', 'market', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function scopeForUsage(Builder $query, string $usage): Builder
    {
        return $query->where('usage_type', $usage)->where('is_active', true)->orderBy('sort_order');
    }
}
