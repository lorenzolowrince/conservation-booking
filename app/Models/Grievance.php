<?php

namespace App\Models;

use App\Services\AccessControl;
use App\Services\SystemStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A complaint sent from the website's Grievance / Complaints form
 * (docs/grievances.md). Complaints are never deleted by the application:
 * "Closed" is the end of their handling, and the record is kept.
 */
class Grievance extends Model
{
    public const SUBMITTED = 'submitted';
    public const UNDER_REVIEW = 'under_review';
    public const IN_PROGRESS = 'in_progress';
    public const AWAITING_INFO = 'awaiting_information';
    public const RESOLVED = 'resolved';
    public const CLOSED = 'closed';

    public const STATUSES = [
        self::SUBMITTED => 'Submitted',
        self::UNDER_REVIEW => 'Under Review',
        self::IN_PROGRESS => 'In Progress',
        self::AWAITING_INFO => 'Awaiting Information',
        self::RESOLVED => 'Resolved',
        self::CLOSED => 'Closed',
    ];

    /** What the complainant is told each status means (status emails). */
    public const STATUS_MEANING = [
        self::SUBMITTED => 'Your complaint has been registered.',
        self::UNDER_REVIEW => 'Our team is reviewing your complaint.',
        self::IN_PROGRESS => 'Your complaint is being investigated or addressed.',
        self::AWAITING_INFO => 'We need more information from you to continue. Please reply to this email.',
        self::RESOLVED => 'A resolution has been provided.',
        self::CLOSED => 'The handling of your complaint has been completed.',
    ];

    /** Statuses anyone with grievances.edit may set; the rest need grievances.approve. */
    public const REVIEW_STATUSES = [self::UNDER_REVIEW, self::IN_PROGRESS, self::AWAITING_INFO];

    public const CATEGORIES = [
        'booking' => 'Booking and Reservation',
        'accommodation' => 'Accommodation and Facilities',
        'payment' => 'Payment and Refund',
        'packages' => 'Tour Packages and Activities',
        'service' => 'Customer Service and Staff Conduct',
        'transport' => 'Transportation and Accessibility',
        'safety' => 'Safety and Security',
        'operations' => 'Conservation Area Operations',
        'website' => 'Website / Online Booking Issues',
        'other' => 'Other Complaints',
    ];

    /** Admin badge colours per status. */
    public const STATUS_BADGES = [
        self::SUBMITTED => 'bg-amber-50 text-amber-800 ring-amber-200',
        self::UNDER_REVIEW => 'bg-sky-50 text-sky-800 ring-sky-200',
        self::IN_PROGRESS => 'bg-indigo-50 text-indigo-800 ring-indigo-200',
        self::AWAITING_INFO => 'bg-orange-50 text-orange-800 ring-orange-200',
        self::RESOLVED => 'bg-forest-50 text-forest-800 ring-forest-200',
        self::CLOSED => 'bg-gray-100 text-gray-600 ring-gray-200',
    ];

    public const PRIORITY_CLASSES = [
        'low' => 'text-gray-500',
        'normal' => 'text-gray-700',
        'high' => 'text-orange-700 font-semibold',
        'urgent' => 'text-red-700 font-semibold',
    ];

    public const PRIORITIES = [
        'low' => 'Low',
        'normal' => 'Normal',
        'high' => 'High',
        'urgent' => 'Urgent',
    ];

    public const REMARK_KINDS = [
        'investigation' => 'Investigation',
        'action' => 'Action taken',
        'finding' => 'Findings and recommendations',
        'proposal' => 'Proposed resolution',
        'note' => 'General note',
    ];

    protected $fillable = [
        'reference', 'user_id', 'name', 'email', 'phone', 'category', 'conservation_area_id',
        'booking_ref', 'booking_id', 'visit_date', 'subject', 'description', 'expected_resolution',
        'status', 'priority', 'assigned_to', 'assigned_department', 'assigned_by', 'assigned_at',
        'resolution_summary', 'action_taken', 'final_response', 'resolved_by', 'resolved_at', 'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'visit_date' => 'date',
            'assigned_at' => 'datetime',
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /** Complaints are kept: the application never deletes one. */
    public function delete(): ?bool
    {
        throw new \LogicException('Complaints cannot be deleted. Close them instead.');
    }

    public function conservationArea(): BelongsTo
    {
        return $this->belongsTo(ConservationArea::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function officer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(GrievanceAttachment::class);
    }

    public function updates(): HasMany
    {
        return $this->hasMany(GrievanceUpdate::class);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst(str_replace('_', ' ', $this->status));
    }

    public function getCategoryLabelAttribute(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst($this->category);
    }

    public function getPriorityLabelAttribute(): string
    {
        return self::PRIORITIES[$this->priority] ?? ucfirst($this->priority);
    }

    public function getAreaLabelAttribute(): string
    {
        return $this->conservationArea?->short_name ?? 'Not area-specific';
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [self::RESOLVED, self::CLOSED], true);
    }

    /**
     * The next free reference for this year, e.g. GRV-2026-000001. The unique
     * index is the final guard: GrievanceService retries if two complaints
     * take the same number at once.
     */
    public static function nextReference(): string
    {
        $prefix = 'GRV-'.now(SystemStatus::DISPLAY_TIMEZONE)->format('Y').'-';
        $last = static::where('reference', 'like', $prefix.'%')->orderByDesc('reference')->value('reference');
        $n = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $n, 6, '0', STR_PAD_LEFT);
    }

    // ---- access -----------------------------------------------------------

    /**
     * Complaints are area-scoped: a user sees those of the areas where they
     * hold the permission. Complaints with no area need "All areas" (or a
     * Super Admin).
     */
    public static function userMay(?User $user, string $permission, self $grievance): bool
    {
        $access = app(AccessControl::class);
        if ($grievance->conservation_area_id === null) {
            return $user !== null && ($user->role === User::ROLE_SUPER_ADMIN
                || ($user->all_areas && $access->allows($user, $permission)));
        }

        return $access->allows($user, $permission, $grievance);
    }

    /** Limit a query to the complaints the user may see with this permission. */
    public function scopeVisibleTo(Builder $query, ?User $user, string $permission = 'grievances.view'): Builder
    {
        $ids = app(AccessControl::class)->areaIds($user, $permission);
        if ($ids === null) {
            return $query; // Super Admin
        }

        $withoutArea = $user && $user->all_areas && app(AccessControl::class)->allows($user, $permission);

        return $query->where(fn ($q) => $q->whereIn('conservation_area_id', $ids ?: [0])
            ->when($withoutArea, fn ($q) => $q->orWhereNull('conservation_area_id')));
    }
}
