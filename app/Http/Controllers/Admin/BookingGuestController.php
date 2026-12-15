<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingGuest;
use App\Services\GuestDocuments;

/**
 * The copy of a guest's MyKad / passport on a customised tour, for staff who
 * can see the booking (docs/customised-tours.md). Never public.
 */
class BookingGuestController extends Controller
{
    public function document(Booking $booking, BookingGuest $guest, GuestDocuments $documents)
    {
        $path = $documents->path($guest);
        abort_unless($path, 404, 'This guest has no document file.');

        return response()->file($path, [
            'Content-Type' => (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="' . basename($path) . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
