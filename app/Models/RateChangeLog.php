<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RateChangeLog extends Model
{
    protected $table = 'rate_change_log';

    public $timestamps = false;

    protected $fillable = ['rate_card_id', 'table_name', 'record_id', 'field_name', 'old_value', 'new_value', 'changed_by', 'changed_at'];

    protected $casts = ['changed_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
