<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A per-user exception to the role's permissions: allow or deny one
 * permission, in one area (conservation_area_id) or in all of the user's
 * areas (NULL).
 */
class PermissionOverride extends Model
{
    protected $table = 'permission_user';

    protected $fillable = ['user_id', 'permission_id', 'conservation_area_id', 'allowed'];

    protected $casts = ['allowed' => 'boolean'];

    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(ConservationArea::class, 'conservation_area_id');
    }
}
