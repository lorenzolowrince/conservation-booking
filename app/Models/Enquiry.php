<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An enquiry sent from the website's enquiry form (see EnquiryController). */
class Enquiry extends Model
{
    public const STATUS_NEW = 'new';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_CLOSED = 'closed';

    public const STATUSES = [
        self::STATUS_NEW => 'New',
        self::STATUS_IN_PROGRESS => 'In progress',
        self::STATUS_CLOSED => 'Closed',
    ];

    protected $fillable = [
        'reference', 'name', 'email', 'phone', 'nationality', 'destination',
        'travel_date', 'visitors', 'type', 'message', 'status', 'staff_note',
        'handled_by', 'handled_at',
    ];

    protected function casts(): array
    {
        return [
            'travel_date' => 'date',
            'handled_at' => 'datetime',
            'visitors' => 'integer',
        ];
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    /** The enquiry type's label, e.g. "Transportation arrangement". */
    public function getTypeLabelAttribute(): string
    {
        return config('site.enquiry_types.'.$this->type, ucfirst(str_replace('_', ' ', $this->type)));
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    /** Next reference for today, e.g. ENQ-20261214-0003. */
    public static function nextReference(): string
    {
        $prefix = 'ENQ-'.now(\App\Services\SystemStatus::DISPLAY_TIMEZONE)->format('Ymd').'-';
        $last = static::where('reference', 'like', $prefix.'%')->orderByDesc('reference')->value('reference');
        $n = $last ? ((int) substr($last, -4)) + 1 : 1;

        return $prefix.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }
}
