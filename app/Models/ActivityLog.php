<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ActivityLog extends Model
{
    public const ACTION_BOOKING_CREATED = 'booking.created';
    public const ACTION_BOOKING_STATUS_CHANGED = 'booking.status_changed';
    public const ACTION_BOOKING_RESCHEDULED = 'booking.rescheduled';
    public const ACTION_BOOKING_OVERRIDE = 'booking.override';
    public const ACTION_BOOKING_ASSIGNED = 'booking.assigned';
    public const ACTION_PAYMENT_UPDATED = 'payment.updated';
    public const ACTION_AVAILABILITY_BLOCKED = 'availability.blocked';
    public const ACTION_AVAILABILITY_UNBLOCKED = 'availability.unblocked';
    public const ACTION_BOOKING_UPDATED = 'booking.updated';
    public const ACTION_BOOKING_IMPORTED = 'booking.imported';
    public const ACTION_SYSTEM_UPDATE_STARTED = 'system.update_started';
    public const ACTION_SYSTEM_UPDATE_COMPLETED = 'system.update_completed';
    public const ACTION_SYSTEM_UPDATE_FAILED = 'system.update_failed';
    public const ACTION_SYSTEM_MAINTENANCE_STARTED = 'system.maintenance_started';
    public const ACTION_SYSTEM_MAINTENANCE_ENDED = 'system.maintenance_ended';
    public const ACTION_SYSTEM_RESTORED = 'system.restored';
    public const ACTION_PRELAUNCH_ON = 'system.prelaunch_on';
    public const ACTION_PRELAUNCH_OFF = 'system.prelaunch_off';
    public const ACTION_PRELAUNCH_UPDATED = 'system.prelaunch_updated';
    public const ACTION_AUTH_LOGIN = 'auth.login';
    public const ACTION_AUTH_LOGOUT = 'auth.logout';
    public const ACTION_AUTH_FAILED = 'auth.failed';
    public const ACTION_AUTH_BLOCKED = 'auth.blocked';
    public const ACTION_ACCESS_DENIED = 'access.denied';
    public const ACTION_USER_CREATED = 'user.created';
    public const ACTION_USER_UPDATED = 'user.updated';
    public const ACTION_USER_DELETED = 'user.deleted';
    public const ACTION_USER_ROLE_CHANGED = 'user.role_changed';
    public const ACTION_USER_AREAS_CHANGED = 'user.areas_changed';
    public const ACTION_USER_PERMISSIONS_CHANGED = 'user.permissions_changed';
    public const ACTION_USER_ACTIVATED = 'user.activated';
    public const ACTION_USER_DEACTIVATED = 'user.deactivated';
    public const ACTION_ROLE_PERMISSIONS_CHANGED = 'role.permissions_changed';
    public const ACTION_RECORD_CREATED = 'record.created';
    public const ACTION_RECORD_UPDATED = 'record.updated';
    public const ACTION_RECORD_DELETED = 'record.deleted';
    public const ACTION_ROOMS_ASSIGNED = 'booking.rooms_assigned';
    public const ACTION_PAYMENT_RECORDED = 'payment.recorded';
    public const ACTION_PAYMENT_VOIDED = 'payment.voided';
    public const ACTION_EMAIL_SENT = 'email.sent';
    public const ACTION_EMAIL_FAILED = 'email.failed';
    public const ACTION_ENQUIRY_RECEIVED = 'enquiry.received';
    public const ACTION_ENQUIRY_UPDATED = 'enquiry.updated';
    public const ACTION_ENQUIRY_DELETED = 'enquiry.deleted';
    public const ACTION_RECEIPT_UPLOADED = 'payment.receipt_uploaded';
    public const ACTION_RECEIPT_REMOVED = 'payment.receipt_removed';
    public const ACTION_PAYMENT_CONFIRMED = 'payment.confirmed';
    public const ACTION_BULK_CONFIRMED = 'booking.bulk_confirmed';
    public const ACTION_CHANGELOG_CREATED = 'changelog.created';
    public const ACTION_CHANGELOG_UPDATED = 'changelog.updated';
    public const ACTION_CHANGELOG_DELETED = 'changelog.deleted';
    public const ACTION_CHANGELOG_DOWNLOADED = 'changelog.downloaded';
    public const ACTION_GRIEVANCE_RECEIVED = 'grievance.received';
    public const ACTION_GRIEVANCE_UPDATED = 'grievance.updated';
    public const ACTION_GRIEVANCE_ASSIGNED = 'grievance.assigned';
    public const ACTION_GRIEVANCE_RESOLVED = 'grievance.resolved';
    public const ACTION_GRIEVANCE_ATTACHMENT_OPENED = 'grievance.attachment_opened';

    public const ACTIONS = [
        self::ACTION_EMAIL_SENT,
        self::ACTION_EMAIL_FAILED,
        self::ACTION_BOOKING_CREATED,
        self::ACTION_BOOKING_STATUS_CHANGED,
        self::ACTION_BOOKING_RESCHEDULED,
        self::ACTION_BOOKING_OVERRIDE,
        self::ACTION_BOOKING_ASSIGNED,
        self::ACTION_PAYMENT_UPDATED,
        self::ACTION_AVAILABILITY_BLOCKED,
        self::ACTION_AVAILABILITY_UNBLOCKED,
        self::ACTION_BOOKING_UPDATED,
        self::ACTION_BOOKING_IMPORTED,
        self::ACTION_SYSTEM_UPDATE_STARTED,
        self::ACTION_SYSTEM_UPDATE_COMPLETED,
        self::ACTION_SYSTEM_UPDATE_FAILED,
        self::ACTION_SYSTEM_MAINTENANCE_STARTED,
        self::ACTION_SYSTEM_MAINTENANCE_ENDED,
        self::ACTION_SYSTEM_RESTORED,
        self::ACTION_PRELAUNCH_ON,
        self::ACTION_PRELAUNCH_OFF,
        self::ACTION_PRELAUNCH_UPDATED,
        self::ACTION_AUTH_LOGIN,
        self::ACTION_AUTH_LOGOUT,
        self::ACTION_AUTH_FAILED,
        self::ACTION_AUTH_BLOCKED,
        self::ACTION_ACCESS_DENIED,
        self::ACTION_USER_CREATED,
        self::ACTION_USER_UPDATED,
        self::ACTION_USER_DELETED,
        self::ACTION_USER_ROLE_CHANGED,
        self::ACTION_USER_AREAS_CHANGED,
        self::ACTION_USER_PERMISSIONS_CHANGED,
        self::ACTION_USER_ACTIVATED,
        self::ACTION_USER_DEACTIVATED,
        self::ACTION_ROLE_PERMISSIONS_CHANGED,
        self::ACTION_RECORD_CREATED,
        self::ACTION_RECORD_UPDATED,
        self::ACTION_RECORD_DELETED,
        self::ACTION_ROOMS_ASSIGNED,
        self::ACTION_PAYMENT_RECORDED,
        self::ACTION_PAYMENT_VOIDED,
        self::ACTION_ENQUIRY_RECEIVED,
        self::ACTION_ENQUIRY_UPDATED,
        self::ACTION_ENQUIRY_DELETED,
        self::ACTION_RECEIPT_UPLOADED,
        self::ACTION_RECEIPT_REMOVED,
        self::ACTION_PAYMENT_CONFIRMED,
        self::ACTION_BULK_CONFIRMED,
        self::ACTION_CHANGELOG_CREATED,
        self::ACTION_CHANGELOG_UPDATED,
        self::ACTION_CHANGELOG_DELETED,
        self::ACTION_CHANGELOG_DOWNLOADED,
        self::ACTION_GRIEVANCE_RECEIVED,
        self::ACTION_GRIEVANCE_UPDATED,
        self::ACTION_GRIEVANCE_ASSIGNED,
        self::ACTION_GRIEVANCE_RESOLVED,
        self::ACTION_GRIEVANCE_ATTACHMENT_OPENED,
    ];

    public $timestamps = false;

    protected $fillable = [
        'user_id', 'action', 'subject_type', 'subject_id', 'conservation_area_id', 'description', 'changes', 'reason', 'ip_address', 'created_at',
    ];

    /**
     * The audit trail cannot be changed or deleted through the application.
     */
    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Audit log entries cannot be changed.'));
        static::deleting(fn () => throw new \LogicException('Audit log entries cannot be deleted.'));
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(ConservationArea::class, 'conservation_area_id');
    }

    protected $casts = [
        'changes' => 'array',
        'created_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Record an audit trail entry. $subject is the affected model (e.g. the
     * Booking that changed); pass null for actions with no single subject.
     * The acting user is taken from the current auth context automatically
     * -- pass null there (system actions, e.g. the expiry scheduler).
     */
    public static function record(
        string $action,
        ?Model $subject,
        string $description,
        ?array $changes = null,
        ?string $reason = null,
        ?int $areaId = null,
        ?Model $actor = null,
    ): self {
        return static::create([
            'user_id' => $actor?->getKey() ?? auth()->id(),
            'action' => $action,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'conservation_area_id' => $areaId ?? app(\App\Services\AccessControl::class)->areaIdOf($subject),
            'description' => mb_substr($description, 0, 255),
            'changes' => $changes,
            'reason' => $reason,
            'ip_address' => app()->runningInConsole() ? null : request()->ip(),
            'created_at' => now(),
        ]);
    }
}
