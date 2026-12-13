<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One "module.action" permission. See App\Support\Access\Catalogue. */
class Permission extends Model
{
    protected $fillable = ['key', 'module', 'action'];
}
