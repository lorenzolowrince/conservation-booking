<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Quotation extends Model
{
    protected $fillable = [
        'quotation_no', 'rate_card_id', 'conservation_area_id', 'booking_id',
        'client_name', 'contact_name', 'contact_phone', 'contact_email',
        'arrival_date', 'departure_date', 'nights', 'visitor_type', 'visitor_category_id',
        'adults', 'children', 'intl_pax', 'ttx_rooms', 'guides', 'subtotal', 'discount_amount', 'discount_reference',
        'admin_charge_pct', 'admin_charge', 'total_before_sst', 'sst_pct', 'sst_amount',
        'ttx_amount', 'total', 'deposit', 'balance', 'notes', 'created_by',
    ];

    protected $casts = [
        'arrival_date' => 'date',
        'departure_date' => 'date',
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'admin_charge_pct' => 'decimal:2',
        'admin_charge' => 'decimal:2',
        'total_before_sst' => 'decimal:2',
        'sst_pct' => 'decimal:2',
        'sst_amount' => 'decimal:2',
        'ttx_amount' => 'decimal:2',
        'total' => 'decimal:2',
        'deposit' => 'decimal:2',
        'balance' => 'decimal:2',
    ];

    /** Next number in the yearly sequence, e.g. QT-2026-0007. Call inside a transaction. */
    public static function nextNumber(int $year): string
    {
        $prefix = "QT-{$year}-";
        $last = static::where('quotation_no', 'like', $prefix.'%')->lockForUpdate()->max('quotation_no');
        $seq = $last ? (int) substr($last, strlen($prefix)) + 1 : 1;

        return $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(QuotationLine::class)->orderBy('sort_order');
    }

    public function rateCard(): BelongsTo
    {
        return $this->belongsTo(RateCard::class);
    }

    public function conservationArea(): BelongsTo
    {
        return $this->belongsTo(ConservationArea::class);
    }

    public function visitorCategory(): BelongsTo
    {
        return $this->belongsTo(VisitorCategory::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
