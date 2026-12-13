<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A deployment (run by deploy/hostinger.sh) or a maintenance period (started
 * by a super admin). See App\Services\SystemStatus.
 */
class SystemUpdate extends Model
{
    public const KIND_DEPLOYMENT = 'deployment';
    public const KIND_MAINTENANCE = 'maintenance';

    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'kind', 'status', 'reason', 'started_by_id', 'started_by_label', 'started_at', 'expected_end_at',
        'finished_at', 'finished_by_id', 'outcome', 'resolved_at', 'resolved_by_id', 'resolution_note',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'expected_end_at' => 'datetime',
        'finished_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    /** In progress, or failed and not yet verified by an admin. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->where('status', self::STATUS_IN_PROGRESS)
            ->orWhere(fn (Builder $q) => $q->where('status', self::STATUS_FAILED)->whereNull('resolved_at')));
    }

    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by_id');
    }

    public function finishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finished_by_id');
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_id');
    }

    public function isDeployment(): bool
    {
        return $this->kind === self::KIND_DEPLOYMENT;
    }

    public function kindLabel(): string
    {
        return $this->isDeployment() ? 'System update' : 'Maintenance';
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_IN_PROGRESS => 'In progress',
            self::STATUS_COMPLETED => 'Completed',
            self::STATUS_FAILED => $this->resolved_at ? 'Failed (resolved)' : 'Failed',
            default => ucfirst($this->status),
        };
    }

    public function durationLabel(): ?string
    {
        $end = $this->finished_at ?? ($this->status === self::STATUS_IN_PROGRESS ? now() : null);

        return $end ? $this->started_at->diffForHumans($end, ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2]) : null;
    }
}
