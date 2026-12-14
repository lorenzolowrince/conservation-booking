<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One event in a complaint's history: a status change, an assignment, a
 * priority change, an internal remark, a response sent to the complainant or
 * the resolution. internal = false marks text that was sent to the
 * complainant; everything else is for staff only.
 */
class GrievanceUpdate extends Model
{
    public const UPDATED_AT = null;

    public const STATUS = 'status';
    public const ASSIGNMENT = 'assignment';
    public const PRIORITY = 'priority';
    public const AREA = 'area';
    public const REMARK = 'remark';
    public const RESPONSE = 'response';
    public const RESOLUTION = 'resolution';

    protected $fillable = ['grievance_id', 'user_id', 'type', 'kind', 'from_value', 'to_value', 'body', 'internal'];

    protected function casts(): array
    {
        return ['internal' => 'boolean'];
    }

    public function grievance(): BelongsTo
    {
        return $this->belongsTo(Grievance::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
