<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A file sent with a complaint, kept on the private disk (GrievanceService::DIR). */
class GrievanceAttachment extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['grievance_id', 'original_name', 'stored_name', 'mime', 'size'];

    public function grievance(): BelongsTo
    {
        return $this->belongsTo(Grievance::class);
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }

    public function getSizeLabelAttribute(): string
    {
        return $this->size >= 1048576 ? number_format($this->size / 1048576, 1).' MB' : max(1, (int) round($this->size / 1024)).' KB';
    }
}
