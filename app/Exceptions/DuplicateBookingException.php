<?php

namespace App\Exceptions;

use App\Models\Booking;

/**
 * An active booking already exists for the same guest (email), area, type
 * and dates. Extends AvailabilityException so existing callers that catch
 * that still refuse the booking.
 */
class DuplicateBookingException extends AvailabilityException
{
    public function __construct(public readonly Booking $existing)
    {
        parent::__construct('You already have a booking for these dates. Please check your email for the booking reference, or use Track Booking.');
    }

    /** For staff: names the existing booking. */
    public function adminMessage(): string
    {
        return "Booking {$this->existing->booking_ref} ({$this->existing->contact_name}, {$this->existing->status}) already exists for this guest, area and dates. Tick \"Override\" to create another one anyway.";
    }
}
