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
    public const ACTIVE_STATUSES = ['pending', 'confirmed', 'checked_in'];

    /** Every status, in the order a stay moves through them, with its label. */
    public const STATUSES = [
        'pending' => 'Pending',
        'confirmed' => 'Confirmed',
        'checked_in' => 'Checked in',
        'completed' => 'Completed',
        'no_show' => 'No-show',
        'cancelled' => 'Cancelled',
    ];

    /**
     * Statuses whose nights count as occupied in Occupancy & Forecasting:
     * confirmed stays, guests on site and finished stays. Pending is shown
     * separately; cancelled and no-show free the room.
     */
    public const OCCUPYING_STATUSES = ['confirmed', 'checked_in', 'completed'];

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
        'check_in_date', 'check_out_date', 'num_adults', 'num_children', 'room_count',
        'subtotal', 'tax', 'total_amount', 'status', 'payment_status',
        'payment_method', 'special_requests', 'admin_notes',
        'confirmed_at', 'checked_in_at', 'no_show_at', 'cancelled_at', 'cancellation_reason',
        'receipt_file', 'receipt_uploaded_at', 'receipt_checked_at',
        'visit_profile',
        'tour_config',
    ];

    protected $casts = [
        'check_in_date' => 'date',
        'check_out_date' => 'date',
        'confirmed_at' => 'datetime',
        'checked_in_at' => 'datetime',
        'no_show_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'room_count' => 'integer',
        'receipt_uploaded_at' => 'datetime',
        'receipt_checked_at' => 'datetime',
        'visit_profile' => 'array',
        'tour_config' => 'array',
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

        return self::roomsTaken($this, (int) ($this->accommodationType?->capacity ?? 1));
    }

    /**
     * Rooms a booking takes of its accommodation type: its room_count when
     * set (a package booking: one room per single adult, one per two twin-
     * sharing adults), otherwise guests divided by the room's capacity.
     * Every inventory and occupancy figure counts rooms through here.
     */
    public static function roomsTaken(Booking $booking, int $capacity): int
    {
        return $booking->room_count
            ?: \App\Services\AvailabilityService::unitsRequiredFor($booking->num_adults + $booking->num_children, max(1, $capacity));
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function guests(): HasMany
    {
        return $this->hasMany(BookingGuest::class)->orderBy('sort_order')->orderBy('id');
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

    /**
     * Label of the tax row: package prices already include SST and tourism
     * tax; a customised tour adds them on top (tourism tax for foreign groups).
     */
    public function taxLabel(): string
    {
        if (! $this->isRateCardPriced()) {
            return 'SST (6%)';
        }
        if ($this->booking_type === 'customised') {
            return $this->priceLines->contains('market', 'INTL') ? 'SST & tourism tax' : 'SST';
        }

        return 'SST & tourism tax (included)';
    }

    /**
     * Whether the guest may see the price line by line. A customised tour's
     * item rates are for the admin team only: guests see the tour price, SST,
     * tourism tax and total (publicPriceRows).
     */
    public function showsItemisedPrice(): bool
    {
        return $this->booking_type !== 'customised';
    }

    /**
     * The price as a guest sees a customised tour: [label, amount] rows before
     * the total. SST and tourism tax come from the quotation when it matches
     * the booking's tax.
     *
     * @return list<array{0: string, 1: float}>
     */
    public function publicPriceRows(): array
    {
        $tax = (float) $this->tax;
        $q = $this->quotation;
        $rows = [['Tour price', (float) $this->subtotal]];
        if ($q && \App\Support\Money::cents($q->sst_amount) + \App\Support\Money::cents($q->ttx_amount) === \App\Support\Money::cents($this->tax)) {
            $rows[] = ['SST ('.(float) $q->sst_pct.'%)', (float) $q->sst_amount];
            if ((float) $q->ttx_amount > 0) {
                $rows[] = ['Tourism tax (international guests)', (float) $q->ttx_amount];
            }
        } elseif ($tax > 0) {
            $rows[] = [$this->taxLabel(), $tax];
        }

        return $rows;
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
            'checked_in' => 'teal',
            'no_show' => 'gray',
            default     => 'gray',
        };
    }

    /**
     * The amount the guest pays for this booking. Every page, email, list,
     * total and export takes the amount from here (one row) or from
     * PAYABLE_COLUMN (sums in SQL), so the figures always agree. It is the
     * total worked out from the rates when the booking was made; nobody
     * types it in.
     */
    public const PAYABLE_COLUMN = 'total_amount';

    public function payableAmount(): float
    {
        return round((float) $this->{self::PAYABLE_COLUMN}, 2);
    }

    /** Sum of payableAmount() over a query, for totals. */
    public static function sumPayable(Builder $query): float
    {
        return round((float) (clone $query)->sum(self::PAYABLE_COLUMN), 2);
    }

    /** Still to be paid: pending or confirmed, an amount is set, and it is not paid yet. */
    public function awaitingPayment(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true)
            && $this->payableAmount() > 0 && $this->payment_status !== 'paid';
    }

    public function hasReceipt(): bool
    {
        return (bool) $this->receipt_file;
    }

    /**
     * Staff's to-do list: proof of payment uploaded and not yet checked, on a
     * booking that is still pending (or confirmed before it was paid).
     */
    public function scopeReceiptToCheck(Builder $query): Builder
    {
        return $query->whereNotNull('receipt_file')->whereNull('receipt_checked_at')
            ->whereIn('status', self::ACTIVE_STATUSES);
    }

    public function receiptToCheck(): bool
    {
        return $this->hasReceipt() && ! $this->receipt_checked_at && in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    /** "Jane T.": enough for the guest to recognise their booking on a public page. */
    public function maskedName(): string
    {
        $parts = preg_split('/\s+/', trim((string) $this->contact_name)) ?: [];
        $first = array_shift($parts) ?? '';

        return $parts ? $first . ' ' . mb_strtoupper(mb_substr(end($parts), 0, 1)) . '.' : $first;
    }

    /** What was booked, in a few words: package, accommodation or booking type. */
    public function itemLabel(): string
    {
        return $this->package?->name
            ?? $this->accommodationType?->name
            ?? ucfirst(str_replace('_', ' ', (string) $this->booking_type));
    }

    /**
     * New reference, e.g. DVCA20261214A1B2C3: the area code, the date and six
     * random hexadecimal characters. Random, so a reference cannot be guessed
     * from another one (guests use it on the public receipt upload page and
     * as the bank transfer description). booking_ref has a unique index;
     * a clash is simply drawn again.
     */
    public static function generateRef(string $areaCode): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $areaCode)) . now()->format('Ymd');
        do {
            $ref = $prefix . strtoupper(bin2hex(random_bytes(3)));
        } while (static::where('booking_ref', $ref)->exists());

        return $ref;
    }

    /** The quotation of a customised tour (made when the tour was built on the booking form). */
    public function quotation(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Quotation::class)->latestOfMany();
    }
}
