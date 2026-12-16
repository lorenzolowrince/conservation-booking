<?php

namespace App\Services\Occupancy;

use App\Models\AccommodationType;
use App\Models\AppSetting;
use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\Payment;
use App\Models\RateRoomType;
use App\Models\User;
use App\Services\AvailabilityMatrix;
use App\Services\Dashboard\Filter;
use App\Services\Dashboard\Metrics;
use App\Services\SystemStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Everything Admin > Occupancy & Forecasting shows, from live records and
 * limited to the areas where the user holds reports.view (money only where
 * they hold finance.view). Definitions: docs/occupancy-forecasting.md.
 */
final class OccupancyDashboard
{
    public const GRANULARITIES = ['day' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly', 'quarter' => 'Quarterly', 'year' => 'Yearly'];

    public const HORIZONS = [7 => 'Next 7 days', 30 => 'Next 30 days', 90 => 'Next 90 days', 180 => 'Next 6 months', 365 => 'Next 12 months'];

    public const INPUT = ['period', 'from', 'to', 'area', 'accommodation', 'granularity', 'horizon', 'h_from', 'h_to', 'cal'];

    private const MAX_NIGHTS = 731;

    public function __construct(private Metrics $metrics, private RoomNights $roomNights, private Forecaster $forecaster) {}

    /** The alert thresholds (%), from app_settings over config defaults. */
    public static function thresholds(): array
    {
        $saved = (array) AppSetting::get('occupancy.thresholds', []);

        return array_map('intval', array_merge(config('occupancy.thresholds'), array_intersect_key($saved, config('occupancy.thresholds'))));
    }

    public function filter(User $user, array $input, string $permission = 'reports.view'): Filter
    {
        if (empty($input['period']) && empty($input['from']) && empty($input['to'])) {
            $input['period'] = 'month';
        }

        return $this->metrics->filter($user, $input, $permission);
    }

    public function build(User $user, array $input): array
    {
        $f = $this->filter($user, $input);
        $today = AvailabilityMatrix::today();
        $from = ($f->from ?? $today->copy()->startOfMonth())->copy()->startOfDay();
        $to = ($f->to ?? $today->copy()->endOfMonth())->copy()->startOfDay()->addDay(); // exclusive
        if ($from->diffInDays($to) > self::MAX_NIGHTS) {
            $to = $from->copy()->addDays(self::MAX_NIGHTS);
        }
        $granularity = array_key_exists($input['granularity'] ?? '', self::GRANULARITIES) ? $input['granularity']
            : ($from->diffInDays($to) <= 62 ? 'day' : ($from->diffInDays($to) <= 400 ? 'month' : 'quarter'));
        [$horizonFrom, $horizonDays, $horizonLabel] = $this->horizon($input, $today);

        $areas = $this->metrics->areas($f);
        $types = AccommodationType::query()->where('is_active', true)
            ->when($f->areaIds !== null, fn ($q) => $q->whereIn('conservation_area_id', $f->areaIds ?: [0]))
            ->when($f->accommodationTypeId, fn ($q) => $q->whereKey($f->accommodationTypeId))
            ->with('conservationArea:id,name,short_name')->orderBy('conservation_area_id')->orderBy('name')->get();
        $typeIds = $types->pluck('id')->all();
        $money = $this->moneyVisible($f);
        $th = self::thresholds();

        $period = $this->roomNights->grid($types, $from, $to);
        $tonight = $this->roomNights->grid($types, $today, $today->copy()->addDay());
        $next30 = $this->forecaster->forecast($types, $today, 30);
        $forecast = $horizonDays === 30 && $horizonFrom->equalTo($today) ? $next30 : $this->forecaster->forecast($types, $today, $horizonDays);
        $avgValue = $money ? $this->valuePerRoomNight($types, $today) : null;

        $trend = $this->trend($types, $from, $to, $granularity);
        $areaRows = $this->areaRows($areas, $types, $period, $next30, $money ? $this->roomRevenue($types, $from, $to) : null, $th);
        $typeRows = $this->typeRows($types, $period, $next30, $money, $from, $to, $today);

        $data = [
            'filter' => $f,
            'today' => $today,
            'from' => $from,
            'to' => $to->copy()->subDay(),
            'granularity' => $granularity,
            'horizon' => ['days' => $horizonDays, 'from' => $horizonFrom, 'label' => $horizonLabel],
            'thresholds' => $th,
            'money' => $money,
            'areas' => $areas,
            'types' => $types,
            // Every area and accommodation type the user may pick, whatever is selected now.
            'areaOptions' => $areaOptions = $this->metrics->areas($this->filter($user, array_diff_key($input, ['area' => 1, 'accommodation' => 1]))),
            'typeOptions' => AccommodationType::where('is_active', true)->whereIn('conservation_area_id', $areaOptions->pluck('id')->all() ?: [0])
                ->when($f->single(), fn ($q, $id) => $q->where('conservation_area_id', $id))->orderBy('name')->get(['id', 'name', 'conservation_area_id']),
            'generated' => now(SystemStatus::DISPLAY_TIMEZONE),
            'setup' => $this->setup($f, $types),
            'current' => RoomNights::total($tonight) + ['types' => count($typeIds)],
            'periodTotals' => RoomNights::total($period),
            'reservations' => $this->reservations($f, $types, $today),
            'revenue' => $money ? $this->revenue($f, $types, $from, $to, $forecast, $avgValue) : null,
            'trend' => $trend,
            'areaRows' => $areaRows,
            'typeRows' => $typeRows,
            'calendar' => $this->calendar($types, $input, $today, $th),
            'forecast' => $this->forecastView($types, $forecast, $horizonFrom, $today, $avgValue, $th),
            'demand' => $this->demand($f, $types, $today),
            'revenueAnalytics' => $money ? $this->revenueAnalytics($f, $types, $today) : null,
            'accuracy' => $this->forecaster->accuracy($types, $today, $areas->pluck('short_name', 'id')->all()),
        ];
        $data['alerts'] = $this->alerts($data, $forecast, $types, $th);
        $data['insights'] = $this->insights($data, $th);

        return $data;
    }

    /** Money is shown only when the user may see it in every area of the slice. */
    private function moneyVisible(Filter $f): bool
    {
        if ($f->financeAreaIds === null) {
            return true;
        }
        if ($f->financeAreaIds === []) {
            return false;
        }

        return $f->areaIds !== null && array_diff($f->areaIds, $f->financeAreaIds) === [];
    }

    /** @return array{0: Carbon, 1: int, 2: string} */
    private function horizon(array $input, Carbon $today): array
    {
        if (! empty($input['h_from']) && ! empty($input['h_to'])) {
            $a = Carbon::parse($input['h_from'])->startOfDay()->max($today);
            $b = Carbon::parse($input['h_to'])->startOfDay();
            if ($b->gte($a)) {
                $days = min(365, (int) $today->diffInDays($b) + 1);

                return [$a, $days, $a->format('d M Y') . ' – ' . $b->format('d M Y')];
            }
        }
        $days = array_key_exists((int) ($input['horizon'] ?? 0), self::HORIZONS) ? (int) $input['horizon'] : 30;

        return [$today->copy(), $days, self::HORIZONS[$days]];
    }

    // ---- setup and data readiness ------------------------------------------

    private function setup(Filter $f, Collection $types): array
    {
        $unlinked = RateRoomType::where('is_active', true)->whereNull('accommodation_type_id')
            ->when($f->areaIds !== null, fn ($q) => $q->whereIn('conservation_area_id', $f->areaIds ?: [0]))
            ->with('conservationArea:id,short_name')->orderBy('conservation_area_id')->orderBy('sort_order')->get();

        return [
            'unlinked' => $unlinked->map(fn ($r) => $r->name . ' (' . ($r->conservationArea?->short_name ?? 'area') . ')')->all(),
            'no_types' => $types->isEmpty(),
            'room_bookings' => Booking::whereIn('accommodation_type_id', $types->pluck('id')->all() ?: [0])->count(),
        ];
    }

    // ---- overview ---------------------------------------------------------------

    private function reservations(Filter $f, Collection $types, Carbon $today): array
    {
        $byStatus = $this->metrics->bookings($f, withStatus: false)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $week = $today->copy()->addDays(7);
        $scope = fn () => Booking::query()->when($f->areaIds !== null, fn ($q) => $q->whereIn('conservation_area_id', $f->areaIds ?: [0]))
            ->when($f->accommodationTypeId, fn ($q) => $q->where('accommodation_type_id', $f->accommodationTypeId));

        return [
            'confirmed' => (int) ($byStatus['confirmed'] ?? 0),
            'pending' => (int) ($byStatus['pending'] ?? 0),
            'checked_in' => (int) ($byStatus['checked_in'] ?? 0),
            'completed' => (int) ($byStatus['completed'] ?? 0),
            'cancelled' => (int) ($byStatus['cancelled'] ?? 0),
            'no_show' => (int) ($byStatus['no_show'] ?? 0),
            'on_site_now' => $scope()->where('status', 'checked_in')->count(),
            'arrivals' => $scope()->where('status', 'confirmed')->whereDate('check_in_date', '>=', $today)->whereDate('check_in_date', '<', $week)->count(),
            'departures' => $scope()->whereIn('status', ['confirmed', 'checked_in'])->whereDate('check_out_date', '>=', $today)->whereDate('check_out_date', '<', $week)->count(),
        ];
    }

    /**
     * Room-linked revenue of bookings that take rooms, spread evenly over their
     * nights, by accommodation type, for nights in [from, to). Tax is left out.
     * Package bookings count at their full package price (meals, guiding and
     * activities included), as a package price is not split by component.
     *
     * @return array<int, array{revenue: float, room_nights: int}>
     */
    private function roomRevenue(Collection $types, Carbon $from, Carbon $to): array
    {
        $caps = $types->pluck('capacity', 'id');
        $out = [];
        Booking::whereIn('accommodation_type_id', $types->pluck('id')->all() ?: [0])
            ->whereIn('status', Booking::OCCUPYING_STATUSES)
            ->whereDate('check_in_date', '<', $to)->whereDate('check_out_date', '>', $from)
            ->get(['accommodation_type_id', 'check_in_date', 'check_out_date', 'num_adults', 'num_children', 'room_count', 'total_amount', 'tax'])
            ->each(function (Booking $b) use (&$out, $from, $to, $caps) {
                $nights = max(1, (int) $b->check_in_date->diffInDays($b->check_out_date));
                $inRange = max(0, (int) $b->check_in_date->max($from)->diffInDays($b->check_out_date->min($to)));
                $net = max(0, (float) $b->total_amount - (float) $b->tax);
                $rooms = Booking::roomsTaken($b, (int) ($caps[$b->accommodation_type_id] ?? 1));
                $t = $b->accommodation_type_id;
                $out[$t]['revenue'] = ($out[$t]['revenue'] ?? 0) + $net * $inRange / $nights;
                $out[$t]['room_nights'] = ($out[$t]['room_nights'] ?? 0) + $inRange * $rooms;
            });

        return $out;
    }

    /** Average room-linked revenue per room-night of past stays, or null without enough history. */
    private function valuePerRoomNight(Collection $types, Carbon $today): ?float
    {
        $r = $this->roomRevenue($types, $today->copy()->subDays(365), $today);
        $nights = array_sum(array_column($r, 'room_nights'));
        $ready = $this->forecaster->readiness($types->pluck('id')->all(), $today)['ready'];

        return $ready && $nights > 0 ? array_sum(array_column($r, 'revenue')) / $nights : null;
    }

    private function revenue(Filter $f, Collection $types, Carbon $from, Carbon $to, array $forecast, ?float $avgValue): array
    {
        $fin = $this->metrics->finance($f) ?? ['value' => 0, 'collected' => 0, 'outstanding' => 0, 'refunds' => 0];
        $room = $this->roomRevenue($types, $from, $to);
        $revenue = array_sum(array_column($room, 'revenue'));
        $sold = array_sum(array_column($room, 'room_nights'));
        $available = RoomNights::total($this->roomNights->grid($types, $from, $to))['operational'];
        $additional = collect($forecast['nights'])->sum(fn ($n) => max(0, $n['expected'] - $n['confirmed']));

        return [
            'collected' => $fin['collected'],
            'value' => $fin['value'],
            'outstanding' => $fin['outstanding'],
            'room_revenue' => round($revenue, 2),
            'adr' => $sold > 0 ? round($revenue / $sold, 2) : null,
            'revpar' => $available > 0 && $sold > 0 ? round($revenue / $available, 2) : null,
            'estimated_future' => $avgValue !== null ? round($additional * $avgValue, 2) : null,
        ];
    }

    // ---- occupancy analytics ------------------------------------------------

    private function bucketKey(string $date, string $g): array
    {
        $d = Carbon::parse($date);

        return match ($g) {
            'day' => [$date, $d->format('d M')],
            'week' => [$d->copy()->startOfWeek()->toDateString(), 'Wk ' . $d->copy()->startOfWeek()->format('d M')],
            'month' => [$d->format('Y-m'), $d->format('M Y')],
            'quarter' => [$d->year . '-Q' . $d->quarter, 'Q' . $d->quarter . ' ' . $d->year],
            default => [(string) $d->year, (string) $d->year],
        };
    }

    /** Occupancy per bucket: this period, the period just before, and the same period last year. */
    private function trend(Collection $types, Carbon $from, Carbon $to, string $g): array
    {
        $len = (int) $from->diffInDays($to);
        $grids = [
            'current' => $this->roomNights->grid($types, $from, $to),
            'previous' => $this->roomNights->grid($types, $from->copy()->subDays($len), $from),
            'last_year' => $this->roomNights->grid($types, $from->copy()->subYear(), $to->copy()->subYear()),
        ];

        // Buckets come from the current period; the others line up by night index.
        $buckets = [];
        $dates = [];
        for ($i = 0; $i < $len; $i++) {
            $date = $from->copy()->addDays($i)->toDateString();
            [$key, $label] = $this->bucketKey($date, $g);
            $buckets[$key] ??= ['label' => $label, 'current' => [0, 0, 0], 'previous' => [0, 0, 0], 'last_year' => [0, 0, 0]];
            $dates[$i] = $key;
        }
        foreach ($grids as $name => $grid) {
            foreach ($grid as $cells) {
                foreach (array_values($cells) as $i => $c) {
                    if (! isset($dates[$i])) {
                        continue;
                    }
                    $b = &$buckets[$dates[$i]][$name];
                    $b[0] += $c['occupied'];
                    $b[1] += $c['operational'];
                    $b[2] += $c['pending'];
                    unset($b);
                }
            }
        }

        $rows = array_values(array_map(fn ($b) => [
            'label' => $b['label'],
            'occupied' => $b['current'][0],
            'operational' => $b['current'][1],
            'available' => max(0, $b['current'][1] - $b['current'][0]),
            'pending' => $b['current'][2],
            'rate' => RoomNights::rate($b['current'][0], $b['current'][1]),
            'previous' => RoomNights::rate($b['previous'][0], $b['previous'][1]),
            'last_year' => RoomNights::rate($b['last_year'][0], $b['last_year'][1]),
        ], $buckets));

        $sum = fn ($name) => RoomNights::total($grids[$name]);
        $ranked = collect($rows)->filter(fn ($r) => $r['operational'] > 0)->sortByDesc('rate')->values();

        return [
            'rows' => $rows,
            'current' => $sum('current'),
            'previous' => $sum('previous'),
            'last_year' => $sum('last_year'),
            'has_previous' => $sum('previous')['occupied'] > 0,
            'has_last_year' => $sum('last_year')['occupied'] > 0,
            'peaks' => $ranked->count() >= 3 && $ranked->first()['occupied'] > 0 ? $ranked->take(3)->all() : [],
            'lows' => $ranked->count() >= 3 && $ranked->first()['occupied'] > 0 ? $ranked->reverse()->take(3)->values()->all() : [],
        ];
    }

    private function areaRows(Collection $areas, Collection $types, array $period, array $next30, ?array $revenue, array $th): Collection
    {
        return $areas->map(function (ConservationArea $area) use ($types, $period, $next30, $revenue, $th) {
            $ids = $types->where('conservation_area_id', $area->id)->pluck('id')->all();
            $t = RoomNights::total($period, null, $ids);
            $future = collect($next30['types'])->only($ids)->flatMap(fn ($n) => array_values($n));
            $op = $future->sum('operational');

            return [
                'area' => $area,
                'rooms' => $types->where('conservation_area_id', $area->id)->sum('total_units'),
                'types' => count($ids),
                'operational' => $t['operational'],
                'occupied' => $t['occupied'],
                'available' => $t['available'],
                'rate' => $t['rate'],
                'future_confirmed' => RoomNights::rate($future->sum('confirmed'), $op),
                'projected' => RoomNights::rate($future->sum('expected'), $op),
                'estimated' => $future->contains('estimated', true),
                'revenue' => $revenue === null ? null : round(collect($revenue)->only($ids)->sum('revenue'), 2),
                'near_full' => $op > 0 && RoomNights::rate($future->sum('expected'), $op) >= $th['near_full'],
            ];
        })->filter(fn ($r) => $r['types'] > 0)->values();
    }

    private function typeRows(Collection $types, array $period, array $next30, bool $money, Carbon $from, Carbon $to, Carbon $today): Collection
    {
        $revenue = $money ? $this->roomRevenue($types, $from, $to) : [];
        $totalRevenue = array_sum(array_column($revenue, 'revenue'));
        $week = $today->copy()->addDays(7);
        $bookings = Booking::whereIn('accommodation_type_id', $types->pluck('id')->all() ?: [0])
            ->whereIn('status', Booking::OCCUPYING_STATUSES)
            ->whereDate('check_in_date', '<', $to)->whereDate('check_out_date', '>', $from)
            ->get(['accommodation_type_id', 'total_amount', 'check_in_date', 'check_out_date', 'status'])->groupBy('accommodation_type_id');
        $soon = Booking::whereIn('accommodation_type_id', $types->pluck('id')->all() ?: [0])
            ->whereIn('status', ['confirmed', 'checked_in'])
            ->where(fn ($q) => $q->whereBetween('check_in_date', [$today, $week])->orWhereBetween('check_out_date', [$today, $week]))
            ->get(['accommodation_type_id', 'status', 'check_in_date', 'check_out_date'])->groupBy('accommodation_type_id');

        return $types->map(function (AccommodationType $type) use ($period, $next30, $revenue, $totalRevenue, $money, $bookings, $soon, $today, $week) {
            $t = RoomNights::total($period, null, [$type->id]);
            $future = collect($next30['types'][$type->id] ?? []);
            $mine = $bookings->get($type->id, collect());
            $up = $soon->get($type->id, collect());
            $rev = $revenue[$type->id]['revenue'] ?? 0;

            return [
                'id' => $type->id,
                'area' => $type->conservationArea?->short_name,
                'area_id' => $type->conservation_area_id,
                'name' => $type->name,
                'rooms' => (int) $type->total_units,
                'operational' => $t['operational'],
                'occupied' => $t['occupied'],
                'available' => $t['available'],
                'rate' => $t['rate'],
                'reservations' => $mine->count(),
                'arrivals' => $up->filter(fn ($b) => $b->status === 'confirmed' && $b->check_in_date->gte($today) && $b->check_in_date->lt($week))->count(),
                'departures' => $up->filter(fn ($b) => $b->check_out_date->gte($today) && $b->check_out_date->lt($week))->count(),
                'future_confirmed' => RoomNights::rate($future->sum('confirmed'), $future->sum('operational')),
                'forecast' => RoomNights::rate($future->sum('expected'), $future->sum('operational')),
                'avg_value' => $money && $mine->isNotEmpty() ? round((float) $mine->avg('total_amount'), 2) : null,
                'revenue' => $money ? round($rev, 2) : null,
                'share' => $money && $totalRevenue > 0 ? round($rev / $totalRevenue * 100, 1) : null,
            ];
        })->values();
    }

    // ---- room availability calendar ------------------------------------------

    private function calendar(Collection $types, array $input, Carbon $today, array $th): array
    {
        $start = ! empty($input['cal']) ? Carbon::parse($input['cal'])->startOfDay() : $today->copy();
        $days = 14;
        $grid = $this->roomNights->grid($types, $start, $start->copy()->addDays($days));
        $dates = collect(range(0, $days - 1))->map(fn ($i) => $start->copy()->addDays($i));

        $rows = $types->map(function (AccommodationType $type) use ($grid, $th, $today) {
            $cells = [];
            foreach ($grid[$type->id] ?? [] as $date => $c) {
                $op = $c['operational'];
                $rate = RoomNights::rate($c['occupied'], $op);
                $state = match (true) {
                    $c['capacity'] > 0 && $op === 0 => 'closed',
                    $op > 0 && $c['occupied'] >= $op => 'full',
                    $op > 0 && ($rate >= $th['near_full'] || $op - $c['occupied'] <= max(1, (int) floor($op * 0.25)) && $c['occupied'] > 0) => 'limited',
                    $c['occupied'] > 0 && $date >= $today->toDateString() => 'booked',
                    default => 'available',
                };
                $cells[$date] = $c + ['state' => $state, 'rate' => $rate];
            }

            return ['type' => $type, 'cells' => $cells];
        })->values();

        return ['start' => $start, 'dates' => $dates, 'rows' => $rows,
            'prev' => $start->copy()->subDays($days)->toDateString(), 'next' => $start->copy()->addDays($days)->toDateString()];
    }

    // ---- forecasting --------------------------------------------------------

    private function forecastView(Collection $types, array $forecast, Carbon $horizonFrom, Carbon $today, ?float $avgValue, array $th): array
    {
        $nights = collect($forecast['nights'])->filter(fn ($n, $d) => $d >= $horizonFrom->toDateString());
        $op = $nights->sum('operational');
        $sum = fn ($k) => $nights->sum($k);

        // The chart: actual occupancy for the same number of past nights (up to 90), then the horizon.
        $back = min(90, max(14, $nights->count()));
        $history = $this->roomNights->grid($types, $today->copy()->subDays($back), $today);
        $past = [];
        foreach ($history as $cells) {
            foreach ($cells as $d => $c) {
                $past[$d]['occ'] = ($past[$d]['occ'] ?? 0) + $c['occupied'];
                $past[$d]['op'] = ($past[$d]['op'] ?? 0) + $c['operational'];
            }
        }
        ksort($past);
        $chart = [];
        foreach ($past as $d => $p) {
            $chart[] = ['date' => $d, 'actual' => RoomNights::rate($p['occ'], $p['op'])];
        }
        foreach ($nights as $d => $n) {
            $pct = fn ($k) => RoomNights::rate($n[$k], $n['operational']);
            $chart[] = ['date' => $d, 'confirmed' => $pct('confirmed'), 'expected' => $pct('expected'), 'low' => $pct('low'), 'high' => $pct('high'), 'estimated' => $n['estimated']];
        }

        // Busiest and quietest 7-night stretch by expected occupancy.
        $windows = [];
        $list = $nights->all();
        $keys = array_keys($list);
        for ($i = 0; $i + 7 <= count($keys); $i++) {
            $slice = array_slice($list, $i, 7);
            $o = array_sum(array_column($slice, 'operational'));
            if ($o > 0) {
                $windows[] = ['from' => $keys[$i], 'to' => $keys[$i + 6], 'rate' => RoomNights::rate(array_sum(array_column($slice, 'expected')), $o)];
            }
        }
        $windows = collect($windows);
        $peak = $windows->sortByDesc('rate')->first();
        $low = $windows->sortBy('rate')->first();

        $additional = max(0, $sum('expected') - $sum('confirmed'));
        $perBooking = $this->roomNightsPerBooking($types, $today);
        $scenario = fn ($k, $label, $note) => [
            'label' => $label, 'note' => $note,
            'rate' => RoomNights::rate($sum($k), $op),
            'room_nights' => (int) round($sum($k)),
            'revenue' => $avgValue !== null ? round($sum($k) * $avgValue, 2) : null,
        ];

        return [
            'method' => $forecast['method'],
            'readiness' => $forecast['readiness'],
            'nights' => $nights,
            'chart' => $chart,
            'kpis' => [
                'confirmed_rate' => RoomNights::rate($sum('confirmed'), $op),
                'expected_rate' => RoomNights::rate($sum('expected'), $op),
                'additional_room_nights' => (int) round($additional),
                'additional_bookings' => $perBooking ? (int) round($additional / $perBooking) : null,
                'available_room_nights' => (int) round(max(0, $op - $sum('expected'))),
                'pending_room_nights' => (int) $sum('pending'),
                'operational' => $op,
                'peak' => $forecast['method'] === 'pickup' && $peak && $peak['rate'] > 0 ? $peak : null,
                'low' => $forecast['method'] === 'pickup' && $low ? $low : null,
                'confirmed_revenue' => null,
            ],
            'scenarios' => [
                $scenario('conservative', 'Conservative', 'Pickup at the 25th percentile of past nights at the same lead time: demand on the weak side of what has happened before.'),
                $scenario('expected', 'Expected', 'Average pickup of past nights at the same lead time, adjusted for the month\'s usual occupancy.'),
                $scenario('optimistic', 'Optimistic', 'Pickup at the 75th percentile of past nights at the same lead time: demand on the strong side of what has happened before.'),
            ],
        ];
    }

    /** Average room-nights per room booking of past stays, or null without history. */
    private function roomNightsPerBooking(Collection $types, Carbon $today): ?float
    {
        $caps = $types->pluck('capacity', 'id');
        $past = Booking::whereIn('accommodation_type_id', $types->pluck('id')->all() ?: [0])
            ->whereIn('status', Booking::OCCUPYING_STATUSES)->whereDate('check_in_date', '<', $today)
            ->whereDate('check_in_date', '>=', $today->copy()->subDays(365))
            ->get(['accommodation_type_id', 'check_in_date', 'check_out_date', 'num_adults', 'num_children', 'room_count']);
        if ($past->count() < (int) config('occupancy.forecast.min_bookings')) {
            return null;
        }

        return $past->avg(fn (Booking $b) => max(1, $b->check_in_date->diffInDays($b->check_out_date)) * Booking::roomsTaken($b, (int) ($caps[$b->accommodation_type_id] ?? 1)));
    }

    // ---- demand and seasonality ---------------------------------------------

    private function demand(Filter $f, Collection $types, Carbon $today): array
    {
        $min = 10;
        $rows = Booking::query()->when($f->areaIds !== null, fn ($q) => $q->whereIn('conservation_area_id', $f->areaIds ?: [0]))
            ->whereNotIn('status', ['cancelled'])
            ->whereDate('check_in_date', '>=', $today->copy()->subMonths(24)->startOfMonth())
            ->get(['conservation_area_id', 'accommodation_type_id', 'check_in_date', 'check_out_date', 'created_at', 'status']);
        $past = $rows; // every booking not cancelled, past and future
        $tz = SystemStatus::DISPLAY_TIMEZONE;

        $months = [];
        for ($i = 11; $i >= 0; $i--) {
            $m = $today->copy()->startOfMonth()->subMonths($i);
            $months[] = [
                'label' => $m->format('M'),
                'this' => $rows->filter(fn ($b) => $b->check_in_date->format('Y-m') === $m->format('Y-m'))->count(),
                'last' => $rows->filter(fn ($b) => $b->check_in_date->format('Y-m') === $m->copy()->subYear()->format('Y-m'))->count(),
            ];
        }
        $weekdays = collect(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'])->map(fn ($d, $i) => [
            'label' => $d, 'value' => $past->filter(fn ($b) => $b->check_in_date->dayOfWeekIso === $i + 1)->count(),
        ])->all();
        $stays = $past->map(fn ($b) => (int) $b->check_in_date->diffInDays($b->check_out_date))->filter(fn ($n) => $n > 0);
        $leads = $past->map(fn ($b) => (int) $b->created_at->copy()->setTimezone($tz)->startOfDay()->diffInDays($b->check_in_date, false))->filter(fn ($n) => $n >= 0);
        $areaNames = ConservationArea::pluck('short_name', 'id');

        $pickup = $this->forecaster->pickup($types, $today)['curve'];
        $curve = [];
        foreach (Forecaster::BUCKETS as $i => [$a, $b, $lead]) {
            if (($pickup[$i]['final'] ?? 0) > 0) {
                $curve[] = ['label' => $lead . ' days before', 'value' => round($pickup[$i]['on'] / $pickup[$i]['final'] * 100, 1)];
            }
        }

        $busiest = collect($months)->sortByDesc(fn ($m) => $m['this'] + $m['last'])->first();

        return [
            'count' => $rows->count(),
            'enough' => $rows->count() >= $min,
            'min' => $min,
            'months' => $months,
            'has_last_year' => collect($months)->sum('last') > 0,
            'weekdays' => $weekdays,
            'avg_stay' => $stays->isNotEmpty() ? round($stays->avg(), 1) : null,
            'avg_lead' => $leads->isNotEmpty() ? round($leads->avg(), 1) : null,
            'by_area' => $rows->groupBy('conservation_area_id')->map(fn ($g, $id) => ['label' => $areaNames[$id] ?? 'Area', 'value' => $g->count()])->sortByDesc('value')->values()->all(),
            'by_type' => $rows->whereNotNull('accommodation_type_id')->groupBy('accommodation_type_id')
                ->map(fn ($g, $id) => ['label' => $types->firstWhere('id', $id)?->name ?? 'Accommodation', 'sub' => $types->firstWhere('id', $id)?->conservationArea?->short_name, 'value' => $g->count()])
                ->sortByDesc('value')->values()->all(),
            'curve' => $curve,
            'busiest' => $busiest && ($busiest['this'] + $busiest['last']) > 0 ? $busiest['label'] : null,
        ];
    }

    // ---- revenue analytics ----------------------------------------------------

    private function revenueAnalytics(Filter $f, Collection $types, Carbon $today): array
    {
        $start = $today->copy()->startOfMonth()->subMonths(11);
        $months = [];
        for ($m = $start->copy(); $m->lte($today); $m->addMonth()) {
            $next = $m->copy()->addMonth();
            $room = $this->roomRevenue($types, $m, $next);
            $rev = array_sum(array_column($room, 'revenue'));
            $sold = array_sum(array_column($room, 'room_nights'));
            $avail = RoomNights::total($this->roomNights->grid($types, $m, $next))['operational'];
            $months[] = [
                'label' => $m->format('M y'),
                'room_revenue' => round($rev, 2),
                'adr' => $sold > 0 ? round($rev / $sold, 2) : 0,
                'revpar' => $avail > 0 ? round($rev / $avail, 2) : 0,
                'collected' => round((float) Payment::valid()
                    ->when($f->areaIds !== null, fn ($q) => $q->whereIn('conservation_area_id', $f->areaIds ?: [0]))
                    ->whereDate('paid_on', '>=', $m)->whereDate('paid_on', '<', $next)
                    ->selectRaw("SUM(CASE WHEN type = 'refund' THEN -amount ELSE amount END) as s")->value('s'), 2),
            ];
        }
        $year = $this->roomRevenue($types, $start, $today->copy()->addDay());
        $byArea = $types->groupBy('conservation_area_id')->map(fn ($ts) => [
            'label' => $ts->first()->conservationArea?->short_name ?? 'Area',
            'value' => round(collect($year)->only($ts->pluck('id')->all())->sum('revenue'), 2),
        ])->sortByDesc('value')->values()->all();
        $byType = $types->map(fn ($t) => ['label' => $t->name, 'sub' => $t->conservationArea?->short_name, 'value' => round($year[$t->id]['revenue'] ?? 0, 2)])
            ->sortByDesc('value')->values()->all();

        return ['months' => $months, 'by_area' => $byArea, 'by_type' => $byType,
            'has_data' => collect($months)->sum('room_revenue') > 0 || collect($months)->sum('collected') > 0];
    }

    // ---- alerts and insights --------------------------------------------------

    private function alerts(array $data, array $forecast, Collection $types, array $th): array
    {
        $alerts = [];
        $estimated = $forecast['method'] === 'pickup';
        $nights = collect($forecast['nights']);
        $fmt = fn ($d) => Carbon::parse($d)->format('d M');
        $list = fn (Collection $dates) => $dates->take(6)->map($fmt)->join(', ') . ($dates->count() > 6 ? ' and ' . ($dates->count() - 6) . ' more' : '');

        $full = $nights->filter(fn ($n) => $n['operational'] > 0 && RoomNights::rate($n['confirmed'], $n['operational']) >= $th['full'])->keys();
        if ($full->isNotEmpty()) {
            $alerts[] = ['level' => 'critical', 'title' => 'Fully booked dates', 'text' => $full->count() . ' night(s) are fully booked with confirmed reservations: ' . $list($full) . '.'];
        }
        $near = $nights->filter(fn ($n) => $n['operational'] > 0 && RoomNights::rate($n['confirmed'], $n['operational']) >= $th['near_full']
            && RoomNights::rate($n['confirmed'], $n['operational']) < $th['full'])->keys();
        if ($near->isNotEmpty()) {
            $alerts[] = ['level' => 'serious', 'title' => 'Near full capacity', 'text' => $near->count() . " night(s) are at {$th['near_full']}% or more with confirmed reservations: " . $list($near) . '.'];
        }
        if ($estimated) {
            $high = $nights->filter(fn ($n) => $n['operational'] > 0 && RoomNights::rate($n['expected'], $n['operational']) >= $th['high']
                && RoomNights::rate($n['confirmed'], $n['operational']) < $th['near_full'])->keys();
            if ($high->isNotEmpty()) {
                $alerts[] = ['level' => 'warning', 'title' => 'High demand expected', 'text' => $high->count() . " night(s) are forecast at {$th['high']}% or more (estimate): " . $list($high) . '.'];
            }
            $lowWeek = $data['forecast']['kpis']['low'];
            if ($lowWeek && $lowWeek['rate'] <= $th['low']) {
                $alerts[] = ['level' => 'info', 'title' => 'Low demand expected', 'text' => 'Forecast occupancy for ' . $fmt($lowWeek['from']) . '–' . $fmt($lowWeek['to']) . " is {$lowWeek['rate']}% (estimate), at or below {$th['low']}%: a chance to promote these dates."];
            }
            $gap = $nights->filter(fn ($n, $d) => $n['operational'] > 0 && $d <= $data['today']->copy()->addDays(30)->toDateString()
                && RoomNights::rate($n['expected'], $n['operational']) - RoomNights::rate($n['confirmed'], $n['operational']) >= 20)->keys();
            if ($gap->isNotEmpty()) {
                $alerts[] = ['level' => 'info', 'title' => 'Confirmed well below forecast', 'text' => $gap->count() . ' night(s) in the next 30 days are 20 points or more below their forecast (' . $list($gap) . '): bookings for these dates usually arrive late, or demand is lower than usual.'];
            }
        }

        foreach ($types as $type) {
            $mine = collect($forecast['types'][$type->id] ?? []);
            $tight = $mine->filter(fn ($n) => $n['operational'] > 0 && $n['confirmed'] >= $n['operational'])->keys();
            if ($tight->count() >= 3) {
                $alerts[] = ['level' => 'serious', 'title' => "{$type->name} fully booked", 'text' => "{$type->name} ({$type->conservationArea?->short_name}) is fully booked on {$tight->count()} night(s): " . $list($tight) . '.'];
            }
        }

        // Areas whose new bookings fell sharply: last 30 days against the 30 before.
        $now = now(SystemStatus::DISPLAY_TIMEZONE);
        foreach ($data['areas'] as $area) {
            $recent = Booking::where('conservation_area_id', $area->id)->where('created_at', '>=', $now->copy()->subDays(30))->count();
            $before = Booking::where('conservation_area_id', $area->id)->whereBetween('created_at', [$now->copy()->subDays(60), $now->copy()->subDays(30)])->count();
            if ($before >= 5 && $recent <= $before * 0.7) {
                $alerts[] = ['level' => 'warning', 'title' => "Fewer bookings at {$area->short_name}", 'text' => "{$recent} new bookings in the last 30 days, against {$before} in the 30 days before (" . round(($recent - $before) / $before * 100) . '%).'];
            }
        }

        return $alerts;
    }

    private function insights(array $d, array $th): array
    {
        $out = [];
        $areas = $d['areaRows']->filter(fn ($r) => $r['operational'] > 0 && $r['rate'] !== null);
        if ($areas->count() >= 2 && $areas->max('rate') > 0) {
            $top = $areas->sortByDesc('rate')->first();
            $bottom = $areas->sortBy('rate')->first();
            $out[] = "{$top['area']->short_name} has the highest occupancy for " . $d['filter']->periodLabel() . ": {$top['rate']}% ({$top['occupied']} of {$top['operational']} room-nights). "
                . "{$bottom['area']->short_name} has the lowest: {$bottom['rate']}%.";
        }
        foreach ($d['areaRows']->where('near_full', true) as $r) {
            $out[] = "{$r['area']->short_name} is approaching full occupancy over the next 30 days: {$r['projected']}% " . ($r['estimated'] ? 'forecast' : 'confirmed') . '.';
        }
        $t = $d['trend'];
        if ($t['has_previous'] && $t['current']['rate'] !== null && $t['previous']['rate'] !== null) {
            $diff = round($t['current']['rate'] - $t['previous']['rate'], 1);
            $out[] = 'Occupancy is ' . ($diff >= 0 ? 'up' : 'down') . ' ' . abs($diff) . " points on the period before ({$t['current']['rate']}% against {$t['previous']['rate']}%).";
        }
        if ($t['has_last_year'] && $t['current']['rate'] !== null && $t['last_year']['rate'] !== null) {
            $out[] = "The same period last year was at {$t['last_year']['rate']}% occupancy (now {$t['current']['rate']}%).";
        }
        $limited = collect($d['calendar']['rows'])->flatMap(fn ($r) => collect($r['cells'])->filter(fn ($c) => in_array($c['state'], ['limited', 'full'], true))->keys())->unique();
        if ($limited->isNotEmpty()) {
            $out[] = $limited->count() . ' of the next 14 nights have limited or no room availability in at least one accommodation type.';
        }
        $k = $d['forecast']['kpis'];
        if ($d['forecast']['method'] === 'pickup' && $k['low'] && $k['low']['rate'] <= $th['low']) {
            $out[] = 'The forecast shows low demand for ' . Carbon::parse($k['low']['from'])->format('d M') . '–' . Carbon::parse($k['low']['to'])->format('d M')
                . " ({$k['low']['rate']}% expected): consider promoting accommodation for those dates.";
        }
        if ($d['demand']['enough'] && $d['demand']['busiest']) {
            $out[] = "{$d['demand']['busiest']} has had the most arrivals over the last two years.";
        }
        if ($d['setup']['unlinked']) {
            $out[] = count($d['setup']['unlinked']) . ' package room type(s) are not linked to an accommodation type yet, so their bookings take no rooms and are not in these figures: ' . implode(', ', $d['setup']['unlinked']) . '.';
        }

        return $out;
    }

    /** Rows of the detailed report, for the table and the exports. */
    public static function reportRows(array $data): array
    {
        $head = ['Conservation area', 'Accommodation', 'Rooms', 'Operational room-nights', 'Occupied', 'Available', 'Occupancy %',
            'Reservations', 'Arrivals (7 days)', 'Departures (7 days)', 'Confirmed next 30 days %', 'Forecast next 30 days %'];
        if ($data['money']) {
            $head[] = 'Room-linked revenue (RM)';
        }
        $rows = $data['typeRows']->map(fn ($r) => array_merge([
            $r['area'], $r['name'], $r['rooms'], $r['operational'], $r['occupied'], $r['available'], $r['rate'] ?? '—',
            $r['reservations'], $r['arrivals'], $r['departures'], $r['future_confirmed'] ?? '—', $r['forecast'] ?? '—',
        ], $data['money'] ? [$r['revenue']] : []))->all();

        return [$head, $rows];
    }
}
