<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StayDuration extends Model
{
    public $timestamps = false;

    protected $fillable = ['code', 'days', 'nights', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
