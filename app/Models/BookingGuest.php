<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A guest on a customised tour (docs/customised-tours.md). The MyKad /
 * passport number is stored encrypted; the copy of the document is on the
 * private disk (GuestDocuments) and opens only for staff who can see the booking.
 */
class BookingGuest extends Model
{
    protected $fillable = [
        'booking_id', 'full_name', 'origin', 'id_type', 'ic_passport',
        'nationality', 'date_of_birth', 'gender', 'age', 'type',
        'visitor_category_id', 'customised_visitor_type_id', 'document_file', 'sort_order', 'accommodation',
    ];

    protected $casts = [
        'date_of_birth' => 'date',
        'ic_passport' => 'encrypted',
    ];

    protected $hidden = ['ic_passport'];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function visitorCategory(): BelongsTo
    {
        return $this->belongsTo(VisitorCategory::class);
    }

    public function visitorType(): BelongsTo
    {
        return $this->belongsTo(CustomisedVisitorType::class, 'customised_visitor_type_id');
    }
}
