<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RateItem extends Model
{
    public const COMPULSORY = 'COMPULSORY';
    public const EXPERIENCE = 'EXPERIENCE';
    public const ROOM = 'ROOM';

    public $timestamps = false;

    protected $fillable = ['code', 'name', 'item_group', 'unit', 'price_bucket', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
