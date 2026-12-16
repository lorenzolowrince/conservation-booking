<?php

namespace App\Services\Occupancy;

use App\Models\AccommodationType;
use App\Models\Booking;
use App\Models\ForecastSnapshot;
use App\Services\SystemStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Occupancy forecast by booking pickup (docs/occupancy-forecasting.md).
 *
 * For every past room-type night h and lead time L, "pickup" is the rooms
 * finally occupied on h less the rooms already confirmed L days before h
 * (cancellations make it negative), as a share of the operational rooms.
 * A future night d, L days away, is forecast as
 *
 *     rooms confirmed now + pickup share x operational rooms x season factor
 *
 * using the mean of the pickup shares at that lead time (Expected), their
 * 25th and 75th percentiles (Conservative / Optimistic) and 10th-90th as the
 * uncertainty band, always kept between 0 and the operational rooms. The
 * season factor compares the month's past occupancy with the average.
 *
 * Without enough history (config occupancy.forecast) the forecast is the
 * confirmed rooms only, marked as such: nothing is estimated from guesses.
 * Pending bookings are never counted in the forecast; they are shown apart.
 */
final class Forecaster
{
    /** Lead-time buckets: [from day, to day (exclusive), representative lead used for history]. */
    public const BUCKETS = [[0, 7, 3], [7, 14, 10], [14, 30, 21], [30, 60, 45], [60, 90, 75], [90, 180, 135], [180, 10000, 240]];

    public function __construct(private RoomNights $roomNights) {}

    /**
     * How much booking history there is, and whether it is enough.
     *
     * @param  list<int>  $typeIds
     * @return array{ready: bool, bookings: int, min_bookings: int, history_days: int, min_history_days: int, first: ?string}
     */
    public function readiness(array $typeIds, Carbon $today): array
    {
        $past = Booking::whereIn('accommodation_type_id', $typeIds ?: [0])
            ->whereIn('status', Booking::OCCUPYING_STATUSES)
            ->whereDate('check_in_date', '<', $today);
        $first = (clone $past)->min('check_in_date');
        $last = (clone $past)->max('check_out_date');
        $days = $first ? (int) Carbon::parse($first)->diffInDays(min(Carbon::parse($last), $today)) : 0;
        $count = (clone $past)->count();
        $cfg = config('occupancy.forecast');

        return [
            'ready' => $count >= $cfg['min_bookings'] && $days >= $cfg['min_history_days'],
            'bookings' => $count,
            'min_bookings' => (int) $cfg['min_bookings'],
            'history_days' => $days,
            'min_history_days' => (int) $cfg['min_history_days'],
            'first' => $first ? Carbon::parse($first)->toDateString() : null,
        ];
    }

    /**
     * Forecast for each night of [today, today + $days).
     *
     * @param  Collection<int, AccommodationType>  $types
     * @return array{nights: array<string, array>, types: array<int, array<string, array>>, readiness: array, method: string}
     */
    public function forecast(Collection $types, Carbon $today, int $days): array
    {
        $today = $today->copy()->startOfDay();
        $end = $today->copy()->addDays($days);
        $ids = $types->pluck('id')->all();
        $readiness = $this->readiness($ids, $today);
        $future = $this->roomNights->grid($types, $today, $end);

        $shares = $readiness['ready'] ? $this->pickup($types, $today)['shares'] : null;
        $season = $readiness['ready'] ? $this->seasonFactors($types, $today) : [];
        $minSamples = (int) config('occupancy.forecast.min_samples');

        $byType = [];
        $nights = [];
        foreach ($future as $typeId => $cells) {
            foreach ($cells as $date => $c) {
                $lead = (int) $today->diffInDays(Carbon::parse($date));
                $bucket = self::bucket($lead);
                $samples = $shares[$bucket] ?? [];
                $estimated = count($samples) >= $minSamples;
                $op = $c['operational'];
                $confirmed = $c['occupied'];
                $f = ['confirmed' => $confirmed, 'pending' => $c['pending'], 'operational' => $op, 'estimated' => $estimated];

                if ($estimated && $op > 0) {
                    $factor = $season[(int) substr($date, 5, 2)] ?? 1.0;
                    $at = fn (float $share) => max(0.0, min($op, $confirmed + $share * $op * ($share > 0 ? $factor : 1)));
                    $f += [
                        'expected' => $at(array_sum($samples) / count($samples)),
                        'conservative' => $at(self::percentile($samples, 25)),
                        'optimistic' => $at(self::percentile($samples, 75)),
                        'low' => $at(self::percentile($samples, 10)),
                        'high' => $at(self::percentile($samples, 90)),
                    ];
                    // Mean and quartiles can cross on skewed samples; keep the scenarios in order.
                    $f['expected'] = min(max($f['expected'], $f['conservative']), $f['optimistic']);
                } else {
                    $f += array_fill_keys(['expected', 'conservative', 'optimistic', 'low', 'high'], (float) $confirmed);
                }

                $byType[$typeId][$date] = $f;
                $n = $nights[$date] ??= ['confirmed' => 0, 'pending' => 0, 'operational' => 0, 'expected' => 0.0, 'conservative' => 0.0,
                    'optimistic' => 0.0, 'low' => 0.0, 'high' => 0.0, 'estimated' => false];
                foreach (['confirmed', 'pending', 'operational', 'expected', 'conservative', 'optimistic', 'low', 'high'] as $k) {
                    $n[$k] += $f[$k];
                }
                $n['estimated'] = $n['estimated'] || $estimated;
                $nights[$date] = $n;
            }
        }
        ksort($nights);

        $anyEstimate = collect($nights)->contains('estimated', true);

        return [
            'nights' => $nights,
            'types' => $byType,
            'readiness' => $readiness,
            'method' => $anyEstimate ? 'pickup' : 'confirmed',
        ];
    }

    /**
     * Pickup shares per lead bucket from the last year of past nights, and the
     * pickup curve (rooms already confirmed at each lead time, out of the
     * rooms finally occupied). Only moments after the first booking was made
     * count, so a night is not credited with "pickup" from before the system
     * took bookings.
     *
     * @return array{shares: array<int, list<float>>, curve: array<int, array{on: int, final: int}>}
     */
    public function pickup(Collection $types, Carbon $today): array
    {
        $ids = $types->pluck('id')->all();
        $tz = SystemStatus::DISPLAY_TIMEZONE;
        $from = $today->copy()->subDays(365);
        $firstMade = Booking::whereIn('accommodation_type_id', $ids ?: [0])->min('created_at');
        if (! $firstMade) {
            return ['shares' => [], 'curve' => []];
        }
        $firstMade = Carbon::parse($firstMade)->setTimezone($tz)->startOfDay();

        $grid = $this->roomNights->grid($types, $from, $today);
        $bookings = Booking::whereIn('accommodation_type_id', $ids)
            ->whereIn('status', [...Booking::OCCUPYING_STATUSES, 'cancelled', 'no_show'])
            ->whereNotNull('confirmed_at')
            ->whereDate('check_in_date', '<', $today)->whereDate('check_out_date', '>', $from)
            ->get(['accommodation_type_id', 'check_in_date', 'check_out_date', 'num_adults', 'num_children', 'room_count', 'confirmed_at', 'cancelled_at', 'no_show_at'])
            ->groupBy('accommodation_type_id');
        $caps = $types->pluck('capacity', 'id');

        $shares = [];
        $curve = [];
        foreach ($grid as $typeId => $cells) {
            $mine = $bookings->get($typeId, collect())->map(fn (Booking $b) => [
                'in' => $b->check_in_date->toDateString(),
                'out' => $b->check_out_date->toDateString(),
                'rooms' => Booking::roomsTaken($b, (int) $caps[$typeId]),
                'on' => $b->confirmed_at->copy()->setTimezone($tz)->toDateString(),
                'off' => ($b->cancelled_at ?? $b->no_show_at)?->copy()->setTimezone($tz)->toDateString(),
            ]);
            foreach ($cells as $date => $c) {
                if ($c['operational'] < 1) {
                    continue;
                }
                $staying = $mine->filter(fn ($b) => $b['in'] <= $date && $b['out'] > $date);
                foreach (self::BUCKETS as $i => [, , $lead]) {
                    $asOf = Carbon::parse($date)->subDays($lead);
                    if ($asOf->lt($firstMade)) {
                        continue;
                    }
                    $asOf = $asOf->toDateString();
                    $onBooks = $staying->filter(fn ($b) => $b['on'] <= $asOf && ($b['off'] === null || $b['off'] > $asOf))->sum('rooms');
                    $shares[$i][] = ($c['occupied'] - min($c['operational'], $onBooks)) / $c['operational'];
                    $curve[$i]['on'] = ($curve[$i]['on'] ?? 0) + min($c['occupied'], $onBooks);
                    $curve[$i]['final'] = ($curve[$i]['final'] ?? 0) + $c['occupied'];
                }
            }
        }

        return ['shares' => $shares, 'curve' => $curve];
    }

    /**
     * Month factor = the month's past occupancy / the average past occupancy,
     * kept within 0.5-1.5, for months with at least a month of room-nights.
     *
     * @return array<int, float> month number => factor
     */
    public function seasonFactors(Collection $types, Carbon $today): array
    {
        $grid = $this->roomNights->grid($types, $today->copy()->subDays(730), $today);
        $months = [];
        foreach ($grid as $cells) {
            foreach ($cells as $date => $c) {
                $m = (int) substr($date, 5, 2);
                $months[$m]['occ'] = ($months[$m]['occ'] ?? 0) + $c['occupied'];
                $months[$m]['op'] = ($months[$m]['op'] ?? 0) + $c['operational'];
            }
        }
        $totalOcc = array_sum(array_column($months, 'occ'));
        $totalOp = array_sum(array_column($months, 'op'));
        if ($totalOcc <= 0 || $totalOp <= 0) {
            return [];
        }
        $avg = $totalOcc / $totalOp;

        $factors = [];
        foreach ($months as $m => $v) {
            if ($v['op'] >= 28) {
                $factors[$m] = max(0.5, min(1.5, ($v['occ'] / $v['op']) / $avg));
            }
        }

        return $factors;
    }

    /** Store today's forecast for the coming nights, to measure accuracy later. Returns rows written. */
    public function snapshot(Collection $types, Carbon $today): int
    {
        $result = $this->forecast($types, $today, (int) config('occupancy.forecast.snapshot_days'));
        $areaOf = $types->pluck('conservation_area_id', 'id');
        $rows = [];
        foreach ($result['types'] as $typeId => $nights) {
            foreach ($nights as $date => $f) {
                $rows[] = [
                    'snapshot_date' => $today->toDateString(), 'stay_date' => $date,
                    'conservation_area_id' => $areaOf[$typeId], 'accommodation_type_id' => $typeId,
                    'lead_days' => (int) $today->diffInDays(Carbon::parse($date)),
                    'capacity' => $f['operational'], 'on_books' => $f['confirmed'],
                    'forecast' => round($f['expected'], 2), 'method' => $f['estimated'] ? 'pickup' : 'confirmed',
                    'created_at' => now(), 'updated_at' => now(),
                ];
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            ForecastSnapshot::upsert($chunk, ['snapshot_date', 'stay_date', 'accommodation_type_id'],
                ['conservation_area_id', 'lead_days', 'capacity', 'on_books', 'forecast', 'method', 'updated_at']);
        }

        return count($rows);
    }

    /**
     * Past forecasts against what happened, by lead time and by area.
     * A group is only scored with enough past nights and some occupancy.
     *
     * @return array{groups: list<array>, samples: int, min_samples: int}
     */
    public function accuracy(Collection $types, Carbon $today, array $areaNames = []): array
    {
        $min = (int) config('occupancy.forecast.min_accuracy_samples');
        $snaps = ForecastSnapshot::whereIn('accommodation_type_id', $types->pluck('id')->all() ?: [0])
            ->whereDate('stay_date', '<', $today)->whereDate('stay_date', '>=', $today->copy()->subDays(365))
            ->get(['stay_date', 'conservation_area_id', 'accommodation_type_id', 'lead_days', 'forecast']);
        if ($snaps->isEmpty()) {
            return ['groups' => [], 'samples' => 0, 'min_samples' => $min];
        }

        $grid = $this->roomNights->grid($types, Carbon::parse($snaps->min('stay_date')), $today);
        $scored = $snaps->map(fn ($s) => [
            'area' => $s->conservation_area_id,
            'lead' => $s->lead_days <= 7 ? '0–7 days ahead' : ($s->lead_days <= 30 ? '8–30 days ahead' : '31–90 days ahead'),
            'f' => (float) $s->forecast,
            'a' => (float) ($grid[$s->accommodation_type_id][$s->stay_date->toDateString()]['occupied'] ?? 0),
        ]);

        $score = function (Collection $rows, string $label) use ($min) {
            $n = $rows->count();
            $actual = $rows->sum('a');
            $err = $rows->sum(fn ($r) => abs($r['f'] - $r['a']));

            return [
                'label' => $label, 'n' => $n,
                'scored' => $n >= $min && $actual > 0,
                'mae' => $n ? round($err / $n, 2) : null,
                'wape' => $actual > 0 ? round($err / $actual * 100, 1) : null,
            ];
        };

        $groups = [];
        foreach ($scored->groupBy('lead')->sortKeys() as $lead => $rows) {
            $groups[] = ['by' => 'Lead time'] + $score($rows, $lead);
        }
        foreach ($scored->groupBy('area') as $area => $rows) {
            $groups[] = ['by' => 'Conservation area'] + $score($rows, $areaNames[$area] ?? 'Area');
        }

        return ['groups' => $groups, 'samples' => $scored->count(), 'min_samples' => $min];
    }

    public static function bucket(int $lead): int
    {
        foreach (self::BUCKETS as $i => [$from, $to]) {
            if ($lead >= $from && $lead < $to) {
                return $i;
            }
        }

        return count(self::BUCKETS) - 1;
    }

    /** @param list<float> $values */
    public static function percentile(array $values, float $p): float
    {
        if (! $values) {
            return 0.0;
        }
        sort($values);
        $pos = ($p / 100) * (count($values) - 1);
        $lo = (int) floor($pos);
        $hi = (int) ceil($pos);

        return $values[$lo] + ($values[$hi] - $values[$lo]) * ($pos - $lo);
    }
}
