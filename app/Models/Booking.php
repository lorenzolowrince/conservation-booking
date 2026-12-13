<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Booking extends Model
{
    use HasFactory;

    /** Statuses that consume package/accommodation inventory. */
    public const ACTIVE_STATUSES = ['pending', 'confirmed'];

    /** Where the booking came from. */
    public const SOURCE_PUBLIC = 'public';
    public const SOURCE_ADMIN = 'admin';
    public const SOURCE_IMPORT = 'import';

    public const SOURCES = [
        self::SOURCE_PUBLIC => 'Public website',
        self::SOURCE_ADMIN => 'Admin (manual)',
        self::SOURCE_IMPORT => 'Admin (import)',
    ];

    /** How a manual (admin) booking reached us. */
    public const CHANNELS = [
        'walk_in' => 'Walk-in',
        'phone' => 'Telephone',
        'email' => 'Email',
        'other' => 'Other',
    ];

    protected $fillable = [
        'booking_ref', 'user_id', 'assigned_to', 'created_by', 'source', 'channel', 'conservation_area_id', 'package_id',
        'accommodation_type_id', 'contact_name', 'contact_email',
        'contact_phone', 'contact_nationality', 'booking_type',
        'check_in_date', 'check_out_date', 'num_adults', 'num_children',
        'subtotal', 'tax', 'total_amount', 'status', 'payment_status',
        'payment_method', 'special_requests', 'admin_notes',
        'confirmed_at', 'cancelled_at', 'cancellation_reason',
    ];

    protected $casts = [
        'check_in_date' => 'date',
        'check_out_date' => 'date',
        'confirmed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'subtotal' => 'decimal:2',
        'tax' => 'decimal:2',
        'total_amount' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function sourceLabel(): string
    {
        return self::SOURCES[$this->source] ?? ucfirst((string) $this->source);
    }

    public function channelLabel(): ?string
    {
        return $this->channel ? (self::CHANNELS[$this->channel] ?? ucfirst($this->channel)) : null;
    }

    public function conservationArea(): BelongsTo
    {
        return $this->belongsTo(ConservationArea::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function accommodationType(): BelongsTo
    {
        return $this->belongsTo(AccommodationType::class);
    }

    /** Named rooms given to this booking. */
    public function rooms(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(AccommodationUnit::class, 'booking_rooms')
            ->withPivot('assigned_by')->withTimestamps()->orderBy('sort_order')->orderBy('name');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('paid_on')->orderBy('id');
    }

    /** Rooms this booking needs, by the same rule the availability check uses. */
    public function roomsRequired(): int
    {
        if (! $this->accommodation_type_id) {
            return 0;
        }

        return \App\Services\AvailabilityService::unitsRequiredFor(
            $this->num_adults + $this->num_children,
            max(1, (int) ($this->accommodationType?->capacity ?? 1)),
        );
    }

    public function guests(): HasMany
    {
        return $this->hasMany(BookingGuest::class);
    }

    /** Price breakdown copied when the booking was made (Visitor Rates). */
    public function priceLines(): HasMany
    {
        return $this->hasMany(BookingPriceLine::class)->orderBy('sort_order')->orderBy('id');
    }

    /** True when the price came from a rate card (taxes are inside the line amounts). */
    public function isRateCardPriced(): bool
    {
        return $this->priceLines->contains(fn ($l) => $l->rate_card_id !== null);
    }

    /** Guests whose price staff still have to confirm (children 0–6 on a package). */
    public function priceToConfirmCount(): int
    {
        return (int) $this->priceLines->filter->isToConfirm()->sum('qty');
    }

    /**
     * Bookings whose stay overlaps [$checkIn, $checkOut) and whose status
     * still consumes inventory. Half-open interval: a checkout on the same
     * day as another booking's check-in does NOT count as a conflict.
     *
     * $excludeId excludes a specific booking from the count -- needed when
     * rescheduling or reactivating a booking, so it doesn't count against
     * its own current reservation.
     */
    public function scopeActiveOverlap(Builder $query, $checkIn, $checkOut, ?int $excludeId = null): Builder
    {
        // whereDate() (not where()) because check_in_date/check_out_date are
        // stored as full datetimes ("2026-08-15 00:00:00") even though the
        // 'date' cast is used -- a plain string comparison against a bare
        // "2026-08-15" would treat the stored value as later in the day and
        // break the back-to-back-dates boundary case.
        return $query->whereIn('status', self::ACTIVE_STATUSES)
            ->whereDate('check_in_date', '<', $checkOut)
            ->whereDate('check_out_date', '>', $checkIn)
            ->when($excludeId, fn (Builder $q) => $q->where('id', '!=', $excludeId));
    }

    public function getStatusBadgeColorAttribute(): string
    {
        return match($this->status) {
            'confirmed' => 'green',
            'pending'   => 'yellow',
            'cancelled' => 'red',
            'completed' => 'blue',
            default     => 'gray',
        };
    }

    /**
     * Next reference for the area and day, e.g. DVCA-20260401-0003: one more
     * than the highest already used with that prefix (not a count, so a
     * deleted booking can never cause a repeat). Callers creating bookings
     * concurrently hold a lock on the area row (BookingCreationService).
     */
    public static function generateRef(string $areaCode): string
    {
        $prefix = strtoupper($areaCode) . '-' . now()->format('Ymd') . '-';
        $last = static::where('booking_ref', 'like', $prefix . '%')->pluck('booking_ref')
            ->map(fn (string $ref) => (int) substr($ref, strlen($prefix)))->max() ?? 0;

        return $prefix . str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }
}
