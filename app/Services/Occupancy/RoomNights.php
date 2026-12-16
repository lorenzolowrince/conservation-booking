<?php

namespace App\Services\Occupancy;

use App\Models\AccommodationType;
use App\Models\AvailabilityBlock;
use App\Models\Booking;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Room-nights per accommodation type and night: the base of every occupancy
 * figure (docs/occupancy-forecasting.md).
 *
 * - A booking occupies the nights from check-in up to, not including,
 *   check-out, and takes Booking::roomsTaken() rooms (the availability rule).
 * - Occupied = confirmed, checked in and completed bookings
 *   (Booking::OCCUPYING_STATUSES). Pending is counted separately; cancelled
 *   and no-show bookings free the room.
 * - A blocked date closes the whole accommodation type: its rooms are "under
 *   maintenance" when the reason mentions maintenance, otherwise "out of
 *   service". Operational rooms = rooms less closed rooms; only they count
 *   in occupancy.
 * - Occupied is capped at operational rooms; anything above is reported as
 *   overbooked rather than pushing occupancy past 100%.
 */
final class RoomNights
{
    /**
     * @param  Collection<int, AccommodationType>  $types
     * @param  Carbon  $from  first night
     * @param  Carbon  $to  first night not included
     * @return array<int, array<string, array{capacity:int, maintenance:int, out_of_service:int, operational:int,
     *     occupied:int, overbooked:int, pending:int, on_site:int, arrivals:int, departures:int}>>
     */
    public function grid(Collection $types, Carbon $from, Carbon $to): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->startOfDay();
        $ids = $types->pluck('id')->all() ?: [0];
        $nights = max(0, (int) $from->diffInDays($to));
        $keys = [];
        for ($i = 0; $i < $nights; $i++) {
            $keys[$i] = $from->copy()->addDays($i)->toDateString();
        }

        // Departures on the first night need bookings ending on it, hence >=.
        $bookings = Booking::whereIn('accommodation_type_id', $ids)
            ->whereIn('status', [...Booking::OCCUPYING_STATUSES, 'pending'])
            ->whereDate('check_in_date', '<', $to)
            ->whereDate('check_out_date', '>=', $from)
            ->get(['id', 'accommodation_type_id', 'status', 'check_in_date', 'check_out_date', 'num_adults', 'num_children', 'room_count'])
            ->groupBy('accommodation_type_id');

        $blocks = AvailabilityBlock::whereIn('accommodation_type_id', $ids)
            ->whereDate('start_date', '<', $to)
            ->whereDate('end_date', '>=', $from)
            ->get(['accommodation_type_id', 'start_date', 'end_date', 'reason'])
            ->groupBy('accommodation_type_id');

        $grid = [];
        foreach ($types as $type) {
            $capacity = max(0, (int) $type->total_units);
            $rows = array_fill(0, $nights, ['occupied' => 0, 'pending' => 0, 'on_site' => 0, 'arrivals' => 0, 'departures' => 0, 'closed' => null]);

            foreach ($blocks->get($type->id, collect()) as $block) {
                $kind = str_contains(strtolower((string) $block->reason), 'mainten') ? 'maintenance' : 'out_of_service';
                $start = max(0, (int) $from->diffInDays($block->start_date->copy()->startOfDay(), false));
                $end = min($nights - 1, (int) $from->diffInDays($block->end_date->copy()->startOfDay(), false)); // inclusive
                for ($i = $start; $i <= $end; $i++) {
                    $rows[$i]['closed'] ??= $kind;
                }
            }

            foreach ($bookings->get($type->id, collect()) as $b) {
                $rooms = Booking::roomsTaken($b, (int) $type->capacity);
                $in = (int) $from->diffInDays($b->check_in_date->copy()->startOfDay(), false);
                $out = (int) $from->diffInDays($b->check_out_date->copy()->startOfDay(), false); // first night not stayed
                $occupying = in_array($b->status, Booking::OCCUPYING_STATUSES, true);

                for ($i = max(0, $in); $i < min($nights, $out); $i++) {
                    if ($occupying) {
                        $rows[$i]['occupied'] += $rooms;
                        if ($b->status === 'checked_in') {
                            $rows[$i]['on_site'] += $rooms;
                        }
                    } else {
                        $rows[$i]['pending'] += $rooms;
                    }
                }
                if ($occupying && $in >= 0 && $in < $nights) {
                    $rows[$in]['arrivals']++;
                }
                if ($occupying && $out >= 0 && $out < $nights) {
                    $rows[$out]['departures']++;
                }
            }

            foreach ($rows as $i => $r) {
                $closed = $r['closed'] !== null;
                $operational = $closed ? 0 : $capacity;
                $grid[$type->id][$keys[$i]] = [
                    'capacity' => $capacity,
                    'maintenance' => $r['closed'] === 'maintenance' ? $capacity : 0,
                    'out_of_service' => $r['closed'] === 'out_of_service' ? $capacity : 0,
                    'operational' => $operational,
                    'occupied' => min($operational, $r['occupied']),
                    'overbooked' => max(0, $r['occupied'] - $operational),
                    'pending' => min(max(0, $operational - min($operational, $r['occupied'])), $r['pending']),
                    'on_site' => min($operational, $r['on_site']),
                    'arrivals' => $r['arrivals'],
                    'departures' => $r['departures'],
                ];
            }
        }

        return $grid;
    }

    /**
     * Adds up a grid over a set of types and nights.
     *
     * @param  array<int, array<string, array>>  $grid
     * @param  callable|null  $night  fn(string $date): bool, to keep some nights only
     * @return array{capacity:int, maintenance:int, out_of_service:int, operational:int, occupied:int, overbooked:int,
     *     pending:int, on_site:int, arrivals:int, departures:int, available:int, rate:?float}
     */
    public static function total(array $grid, ?callable $night = null, ?array $typeIds = null): array
    {
        $sum = array_fill_keys(['capacity', 'maintenance', 'out_of_service', 'operational', 'occupied', 'overbooked', 'pending', 'on_site', 'arrivals', 'departures'], 0);
        foreach ($grid as $typeId => $nights) {
            if ($typeIds !== null && ! in_array($typeId, $typeIds, true)) {
                continue;
            }
            foreach ($nights as $date => $cell) {
                if ($night && ! $night($date)) {
                    continue;
                }
                foreach ($sum as $k => $_) {
                    $sum[$k] += $cell[$k];
                }
            }
        }
        $sum['available'] = max(0, $sum['operational'] - $sum['occupied']);
        $sum['rate'] = self::rate($sum['occupied'], $sum['operational']);

        return $sum;
    }

    /** Occupancy % of operational rooms, or null when nothing was operational. */
    public static function rate(int|float $occupied, int|float $operational): ?float
    {
        return $operational > 0 ? round(min(100, $occupied / $operational * 100), 1) : null;
    }
}
