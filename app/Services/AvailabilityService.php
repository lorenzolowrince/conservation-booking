<?php

namespace App\Services;

use App\Models\AccommodationType;
use App\Models\AvailabilityBlock;
use App\Models\Booking;
use App\Models\Package;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Single source of truth for "can this booking be accepted?" Used by both
 * the public booking form (pre-check + live endpoint) and, inside a DB
 * transaction, the authoritative recheck immediately before a booking row
 * is created.
 */
class AvailabilityService
{
    /**
     * Read-only check. No locking — safe to call outside a transaction for
     * UX purposes (pre-check, live availability endpoint). NOT authoritative
     * on its own; see checkAvailabilityForUpdate().
     */
    public function checkAvailability(array $params): AvailabilityResult
    {
        return $this->evaluate($params);
    }

    /**
     * Authoritative check. MUST be called inside an open DB::transaction().
     * Locks the parent package/accommodation-type row(s) first so that two
     * concurrent transactions competing for the same resource are forced to
     * serialize — the second one only proceeds after the first commits, and
     * then sees accurate, committed booking counts.
     */
    public function checkAvailabilityForUpdate(array $params): AvailabilityResult
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('checkAvailabilityForUpdate() must be called inside an open DB::transaction().');
        }

        $this->lockResources($params['package_id'] ?? null, $params['accommodation_type_id'] ?? null);

        return $this->evaluate($params);
    }

    /**
     * Acquire a mutex on the parent resource row(s) via a no-op UPDATE. This
     * is a real row-level exclusive lock on Postgres, and forces SQLite to
     * take its write-lock immediately instead of deferring to commit — one
     * mutex primitive that works the same way on both engines. Package is
     * always locked before accommodation type (fixed order) to avoid
     * deadlocking against a transaction that needs both in the same booking.
     */
    private function lockResources(?int $packageId, ?int $accommodationTypeId): void
    {
        if ($packageId) {
            DB::statement('UPDATE packages SET id = id WHERE id = ?', [$packageId]);
        }

        if ($accommodationTypeId) {
            DB::statement('UPDATE accommodation_types SET id = id WHERE id = ?', [$accommodationTypeId]);
        }
    }

    private function evaluate(array $params): AvailabilityResult
    {
        $packageId = $params['package_id'] ?? null;
        $accommodationTypeId = $params['accommodation_type_id'] ?? null;
        $checkIn = $params['check_in_date'];
        $checkOut = $params['check_out_date'];
        $requestedPax = (int) ($params['num_adults'] ?? 0) + (int) ($params['num_children'] ?? 0);
        $excludeBookingId = $params['exclude_booking_id'] ?? null;

        if ($this->isBlocked($packageId, $accommodationTypeId, $checkIn, $checkOut)) {
            return new AvailabilityResult(
                available: false,
                message: 'These dates are not available for booking.',
                blocked: true,
            );
        }

        $packageBreakdown = null;
        $accommodationBreakdown = null;

        if ($packageId) {
            $packageBreakdown = $this->packageCapacity($packageId, $checkIn, $checkOut, $requestedPax, $excludeBookingId);
        }

        if ($accommodationTypeId) {
            $accommodationBreakdown = $this->accommodationCapacity($accommodationTypeId, $checkIn, $checkOut, $requestedPax, $excludeBookingId, $params);
        }

        $available = ($packageBreakdown === null || $packageBreakdown['available'])
            && ($accommodationBreakdown === null || $accommodationBreakdown['available']);

        $message = null;
        if (! $available) {
            $message = match (true) {
                $packageBreakdown !== null && ! $packageBreakdown['available']
                    => 'This package is not available for the selected date — only ' . $packageBreakdown['remaining'] . ' place(s) remaining.',
                $accommodationBreakdown !== null && ! $accommodationBreakdown['available']
                    => 'This accommodation is not available for the selected dates — only ' . $accommodationBreakdown['remaining_units'] . ' unit(s) remaining.',
                default => 'This booking is not available for the selected dates.',
            };
        }

        return new AvailabilityResult(
            available: $available,
            message: $message,
            package: $packageBreakdown,
            accommodation: $accommodationBreakdown,
        );
    }

    private function isBlocked(?int $packageId, ?int $accommodationTypeId, $checkIn, $checkOut): bool
    {
        if (! $packageId && ! $accommodationTypeId) {
            return false;
        }

        return AvailabilityBlock::query()
            ->where(function ($query) use ($packageId, $accommodationTypeId) {
                if ($packageId) {
                    $query->orWhere('package_id', $packageId);
                }
                if ($accommodationTypeId) {
                    $query->orWhere('accommodation_type_id', $accommodationTypeId);
                }
            })
            // block dates are inclusive; booking dates are half-open [check_in, check_out).
            // whereDate(), not where() -- see the comment on Booking::scopeActiveOverlap().
            ->whereDate('start_date', '<', $checkOut)
            ->whereDate('end_date', '>=', $checkIn)
            ->exists();
    }

    private function packageCapacity(int $packageId, $checkIn, $checkOut, int $requestedPax, ?int $excludeBookingId = null): array
    {
        $package = Package::findOrFail($packageId);

        if ($package->daily_capacity === null) {
            return ['capacity' => null, 'used' => 0, 'remaining' => null, 'available' => true];
        }

        // The busiest night of the stay, not every booking that touches the stay added up.
        $used = self::peakNightlyUse(
            Booking::query()->activeOverlap($checkIn, $checkOut, $excludeBookingId)->where('package_id', $packageId)
                ->get(['check_in_date', 'check_out_date', 'num_adults', 'num_children', 'room_count']),
            $checkIn, $checkOut,
            fn (Booking $b) => $b->num_adults + $b->num_children,
        );

        $remaining = max(0, $package->daily_capacity - $used);

        return [
            'capacity' => $package->daily_capacity,
            'used' => $used,
            'remaining' => $remaining,
            'available' => ($used + $requestedPax) <= $package->daily_capacity,
        ];
    }

    private function accommodationCapacity(int $accommodationTypeId, $checkIn, $checkOut, int $requestedPax, ?int $excludeBookingId = null, array $params = []): array
    {
        $accommodationType = AccommodationType::findOrFail($accommodationTypeId);
        $perUnitCapacity = max(1, $accommodationType->capacity);

        // A package booking says how many rooms it takes (one per single adult, one per two twin-sharing).
        $unitsRequired = (int) ($params['room_count'] ?? 0) ?: self::unitsRequiredFor($requestedPax, $perUnitCapacity);

        $usedUnits = self::peakNightlyUse(
            Booking::query()->activeOverlap($checkIn, $checkOut, $excludeBookingId)->where('accommodation_type_id', $accommodationTypeId)
                ->get(['check_in_date', 'check_out_date', 'num_adults', 'num_children', 'room_count']),
            $checkIn, $checkOut,
            fn (Booking $b) => Booking::roomsTaken($b, $perUnitCapacity),
        );

        $remainingUnits = max(0, $accommodationType->total_units - $usedUnits);

        return [
            'total_units' => $accommodationType->total_units,
            'used_units' => $usedUnits,
            'units_required' => $unitsRequired,
            'remaining_units' => $remainingUnits,
            'available' => ($usedUnits + $unitsRequired) <= $accommodationType->total_units,
        ];
    }

    /**
     * One-night availability for every day in [$from, $to), for a party of
     * $requestedPax. Gives the same answer as calling checkAvailability() for
     * each night (see AvailabilityServiceDailyTest), but in a fixed number of
     * queries instead of several per day — used by the public booking calendar.
     *
     * @return array<string, AvailabilityResult>  keyed by Y-m-d
     */
    public function dailyAvailability(?int $packageId, ?int $accommodationTypeId, Carbon $from, Carbon $to, int $requestedPax): array
    {
        $package = $packageId ? Package::findOrFail($packageId) : null;
        $accommodationType = $accommodationTypeId ? AccommodationType::findOrFail($accommodationTypeId) : null;

        $blocks = ($package || $accommodationType)
            ? AvailabilityBlock::query()
                ->where(function ($query) use ($packageId, $accommodationTypeId) {
                    if ($packageId) {
                        $query->orWhere('package_id', $packageId);
                    }
                    if ($accommodationTypeId) {
                        $query->orWhere('accommodation_type_id', $accommodationTypeId);
                    }
                })
                ->whereDate('start_date', '<', $to)
                ->whereDate('end_date', '>=', $from)
                ->get(['start_date', 'end_date'])
            : collect();

        $bookingsFor = fn (string $column, int $id) => Booking::query()
            ->activeOverlap($from->toDateString(), $to->toDateString())
            ->where($column, $id)
            ->get(['check_in_date', 'check_out_date', 'num_adults', 'num_children', 'room_count']);

        $packageBookings = $package && $package->daily_capacity !== null ? $bookingsFor('package_id', $package->id) : collect();
        $accommodationBookings = $accommodationType ? $bookingsFor('accommodation_type_id', $accommodationType->id) : collect();

        $days = [];
        for ($day = $from->copy()->startOfDay(); $day->lt($to); $day->addDay()) {
            $onNight = fn (Booking $b) => $b->check_in_date->lte($day) && $b->check_out_date->gt($day);

            if ($blocks->contains(fn ($b) => $b->start_date->lte($day) && $b->end_date->gte($day))) {
                $days[$day->toDateString()] = new AvailabilityResult(
                    available: false,
                    message: 'These dates are not available for booking.',
                    blocked: true,
                );
                continue;
            }

            $packageBreakdown = null;
            if ($package) {
                if ($package->daily_capacity === null) {
                    $packageBreakdown = ['capacity' => null, 'used' => 0, 'remaining' => null, 'available' => true];
                } else {
                    $used = (int) $packageBookings->filter($onNight)->sum(fn (Booking $b) => $b->num_adults + $b->num_children);
                    $packageBreakdown = [
                        'capacity' => $package->daily_capacity,
                        'used' => $used,
                        'remaining' => max(0, $package->daily_capacity - $used),
                        'available' => ($used + $requestedPax) <= $package->daily_capacity,
                    ];
                }
            }

            $accommodationBreakdown = null;
            if ($accommodationType) {
                $perUnitCapacity = max(1, $accommodationType->capacity);
                $usedUnits = $accommodationBookings->filter($onNight)
                    ->sum(fn (Booking $b) => Booking::roomsTaken($b, $perUnitCapacity));
                $unitsRequired = self::unitsRequiredFor($requestedPax, $perUnitCapacity);
                $accommodationBreakdown = [
                    'total_units' => $accommodationType->total_units,
                    'used_units' => $usedUnits,
                    'units_required' => $unitsRequired,
                    'remaining_units' => max(0, $accommodationType->total_units - $usedUnits),
                    'available' => ($usedUnits + $unitsRequired) <= $accommodationType->total_units,
                ];
            }

            $days[$day->toDateString()] = new AvailabilityResult(
                available: ($packageBreakdown === null || $packageBreakdown['available'])
                    && ($accommodationBreakdown === null || $accommodationBreakdown['available']),
                message: null,
                package: $packageBreakdown,
                accommodation: $accommodationBreakdown,
            );
        }

        return $days;
    }

    /**
     * How many physical units a party of $pax needs, given each unit holds
     * $perUnitCapacity people. Shared with the Availability Calendar so the
     * ceil-division rule lives in exactly one place.
     */
    /**
     * The most a resource is used on any one night of [$checkIn, $checkOut):
     * the sum over the bookings covering that night ($units each), at its
     * highest. A booking covers the nights from its check-in up to, not
     * including, its check-out. A same-day request ($checkOut = $checkIn)
     * looks at that one day. Bookings that never meet on the same night are
     * never added together, so a stay is refused only if some night is full.
     */
    public static function peakNightlyUse(\Illuminate\Support\Collection $bookings, $checkIn, $checkOut, callable $units): int
    {
        $from = Carbon::parse($checkIn)->startOfDay();
        $to = Carbon::parse($checkOut)->startOfDay();
        if ($to->lte($from)) {
            $to = $from->copy()->addDay();
        }

        $peak = 0;
        for ($night = $from->copy(); $night->lt($to); $night->addDay()) {
            $peak = max($peak, (int) $bookings
                ->filter(fn ($b) => $b->check_in_date->lte($night) && $b->check_out_date->gt($night))
                ->sum($units));
        }

        return $peak;
    }

    public static function unitsRequiredFor(int $pax, int $perUnitCapacity): int
    {
        return (int) ceil($pax / max(1, $perUnitCapacity));
    }
}
