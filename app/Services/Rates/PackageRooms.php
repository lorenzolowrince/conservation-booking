<?php

namespace App\Services\Rates;

use App\Models\AccommodationType;
use App\Models\RateRoomType;

/**
 * Package bookings take real rooms. A rate-card room type (e.g. Danum's
 * Superior Deluxe) is linked to the accommodation type that holds its room
 * count (Admin > Accommodation, "Package room type"). A package booking in a
 * linked room type then takes that accommodation type's rooms: one per single
 * adult and one per two twin-sharing adults (children share). Room types that
 * are not linked take no rooms, as before.
 */
final class PackageRooms
{
    /**
     * $data with accommodation_type_id and room_count set for a package booking
     * whose room type is linked; other bookings are returned unchanged.
     */
    public static function apply(array $data): array
    {
        if (($data['booking_type'] ?? null) !== 'package' || empty($data['rate_room_type_id'])) {
            return $data;
        }

        $room = RateRoomType::find($data['rate_room_type_id']);
        $type = $room?->accommodation_type_id
            ? AccommodationType::where('is_active', true)->find($room->accommodation_type_id)
            : null;
        if (! $type) {
            return $data;
        }

        $data['accommodation_type_id'] = $type->id;
        $data['room_count'] = self::count($data);

        return $data;
    }

    /** Rooms for a package party: single adults, plus twin-sharing adults in pairs. */
    public static function count(array $data): int
    {
        $single = max(0, (int) ($data['pax_single'] ?? 0));
        $twin = max(0, (int) ($data['pax_twin'] ?? 0));

        return max(1, $single + intdiv($twin + 1, 2));
    }
}
