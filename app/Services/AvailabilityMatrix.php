<?php

namespace App\Services;

use App\Models\AccommodationType;
use App\Models\AvailabilityBlock;
use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\Package;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Everything Admin > Availability Calendar shows (docs/availability-calendar.md):
 * the day-by-day matrix, the summary cards, the management overview and the
 * Quick Availability Lookup. It follows the booking engine's rules
 * (AvailabilityService): pending and confirmed bookings take inventory, a
 * booking covers its nights from check-in up to (not including) check-out,
 * rooms are counted with unitsRequiredFor(), packages count guests, blocks
 * close a date. The lookup asks AvailabilityService itself.
 */
class AvailabilityMatrix
{
    public const ACCOMMODATIONS = 'accommodations';
    public const PACKAGES = 'packages';

    public const STATUSES = [
        'available' => ['Available', 'Plenty of capacity remaining (more than 25%).'],
        'limited' => ['Limited', '25% or less remaining, but not full.'],
        'full' => ['Fully booked', 'Nothing remaining.'],
        'blocked' => ['Blocked', 'Closed, or blocked for maintenance or another reason.'],
        'unlimited' => ['Unlimited', 'No capacity limit is set.'],
        'none' => ['No inventory', 'No rooms or places are set up.'],
    ];

    public function __construct(private AccessControl $access, private AvailabilityService $availability)
    {
    }

    /** Today in Malaysia, as a date (the server runs in UTC). */
    public static function today(): Carbon
    {
        return Carbon::parse(now(SystemStatus::DISPLAY_TIMEZONE)->toDateString());
    }

    /** Conservation areas this person may see availability for. */
    public function areas(?User $user): Collection
    {
        return $this->access->scope(ConservationArea::active(), $user, 'availability.view', 'id')->get(['id', 'name', 'short_name', 'code']);
    }

    /**
     * The matrix for $days days from $start, plus summary and overview.
     *
     * @return array{rows: array, dates: Collection, summary: array, insights: array, focus: Carbon}
     */
    public function build(?User $user, string $view, Carbon $start, int $days, ?int $areaId): array
    {
        $dates = collect(range(0, $days - 1))->map(fn ($i) => $start->copy()->addDays($i));
        $end = $start->copy()->addDays($days);
        $resources = $this->resources($user, $view, $areaId);
        $column = $view === self::PACKAGES ? 'package_id' : 'accommodation_type_id';
        $ids = $resources->pluck('id');

        $bookings = Booking::whereIn($column, $ids)
            ->whereIn('status', Booking::ACTIVE_STATUSES)
            ->whereDate('check_out_date', '>', $start)
            ->whereDate('check_in_date', '<', $end)
            ->get(['id', $column, 'status', 'check_in_date', 'check_out_date', 'num_adults', 'num_children'])
            ->groupBy($column);

        $blocks = AvailabilityBlock::whereIn($column, $ids)
            ->whereDate('start_date', '<', $end)
            ->whereDate('end_date', '>=', $start)
            ->get([$column, 'start_date', 'end_date', 'reason'])
            ->groupBy($column);

        $canBookings = fn (int $areaId) => $user && $this->access->allows($user, 'bookings.view', $areaId);

        $rows = $resources->map(function ($r) use ($view, $dates, $bookings, $blocks, $canBookings) {
            $isPackage = $view === self::PACKAGES;
            $perUnit = $isPackage ? 1 : max(1, (int) $r->capacity);
            $units = fn (Booking $b) => $isPackage
                ? $b->num_adults + $b->num_children
                : AvailabilityService::unitsRequiredFor($b->num_adults + $b->num_children, $perUnit);
            $total = $isPackage ? $r->daily_capacity : (int) $r->total_units;
            $mine = $bookings->get($r->id, collect());
            $myBlocks = $blocks->get($r->id, collect());

            $cells = $dates->map(function (Carbon $date) use ($mine, $myBlocks, $units, $total, $isPackage) {
                $block = $myBlocks->first(fn ($b) => $b->start_date->lte($date) && $b->end_date->gte($date));
                $tonight = $mine->filter(fn ($b) => $b->check_in_date->lte($date) && $b->check_out_date->gt($date));
                $confirmed = $tonight->where('status', 'confirmed');
                $pending = $tonight->where('status', 'pending');
                $used = (int) $tonight->sum($units);

                return self::cell($date, $total, $used, (bool) $block, $isPackage) + [
                    'confirmed' => $confirmed->count(),
                    'confirmed_used' => (int) $confirmed->sum($units),
                    'pending' => $pending->count(),
                    'pending_used' => (int) $pending->sum($units),
                    'block_reason' => $block?->reason,
                ];
            });

            $open = $cells->whereNotIn('status', ['blocked', 'none', 'unlimited']);
            $capacityNights = (int) $open->sum('total');

            return [
                'id' => $r->id,
                'kind' => $isPackage ? 'package' : 'accommodation',
                'name' => $r->name,
                'area_id' => $r->conservation_area_id,
                'area' => $r->conservationArea->short_name,
                'area_name' => $r->conservationArea->name,
                'type' => $isPackage
                    ? ($r->duration_days ? $r->duration_days.'-day package' : 'Package')
                    : ($r->capacity ? 'Sleeps '.$r->capacity.' per room' : 'Accommodation'),
                'total' => $total,
                'unlimited' => $isPackage && $total === null,
                'cells' => $cells->all(),
                // Share of the open capacity used over the period (blocked days left out).
                'occupancy' => $capacityNights > 0 ? (int) round(100 * $open->sum('used') / $capacityNights) : null,
                'statuses' => $cells->pluck('status')->unique()->values()->all(),
                'bookings_url' => $canBookings($r->conservation_area_id)
                    ? route('admin.bookings.index', ['area' => $r->conservation_area_id, 'resource' => ($isPackage ? 'package:' : 'accommodation:').$r->id])
                    : null,
            ];
        });

        $focus = self::today()->betweenIncluded($start, $end->copy()->subDay()) ? self::today() : $start->copy();
        $focusIndex = $dates->search(fn ($d) => $d->isSameDay($focus));

        return [
            'rows' => $rows->all(),
            'dates' => $dates,
            'focus' => $focus,
            'summary' => $this->summary($view, $rows, $focusIndex, $bookings),
            'insights' => $this->insights($rows, $dates),
        ];
    }

    /** One cell: status, occupancy and the numbers shown. */
    public static function cell(Carbon $date, ?int $total, int $used, bool $blocked, bool $isPackage): array
    {
        $status = match (true) {
            $blocked => 'blocked',
            $isPackage && $total === null => 'unlimited',
            $total === null || $total <= 0 => 'none',
            $used >= $total => 'full',
            ($total - $used) * 4 <= $total => 'limited',
            default => 'available',
        };
        $hasLimit = ! in_array($status, ['unlimited', 'none'], true);

        return [
            'date' => $date,
            'status' => $status,
            'used' => $used,
            'total' => $total,
            'remaining' => $hasLimit ? max(0, (int) $total - $used) : null,
            'occupancy' => $hasLimit && $total > 0 ? (int) round(100 * $used / $total) : null,
        ];
    }

    /** The plain-language message for a cell. */
    public static function message(array $cell, bool $isPackage): string
    {
        $unit = fn (int $n) => $isPackage ? ($n === 1 ? 'place' : 'places') : ($n === 1 ? 'room' : 'rooms');
        $r = (int) ($cell['remaining'] ?? 0);

        return match ($cell['status']) {
            'available' => $r.' '.$unit($r).' '.($r === 1 ? 'is' : 'are').' available for this date.',
            'limited' => 'Only '.$r.' '.$unit($r).' remaining. Consider checking alternative dates.',
            'full' => 'Sorry, this '.($isPackage ? 'package' : 'accommodation').' is fully booked for this date.',
            'blocked' => 'This '.($isPackage ? 'package' : 'accommodation').' is unavailable due to a scheduled closure or inventory restriction.',
            'unlimited' => 'This package has no predefined capacity limit.',
            default => 'No inventory has been configured for this date.',
        };
    }

    /**
     * Quick Availability Lookup: each accommodation or package the person can
     * see, checked for the whole stay by the booking engine itself.
     */
    public function lookup(?User $user, string $view, ?int $areaId, Carbon $checkIn, Carbon $checkOut, int $guests, string $search = ''): array
    {
        $isPackage = $view === self::PACKAGES;
        $nights = max(1, $checkIn->diffInDays($checkOut));

        return $this->resources($user, $view, $areaId)
            ->when($search !== '', fn ($c) => $c->filter(fn ($r) => str_contains(mb_strtolower($r->name), mb_strtolower($search))))
            ->map(function ($r) use ($isPackage, $checkIn, $checkOut, $guests, $nights, $user) {
                $result = $this->availability->checkAvailability([
                    $isPackage ? 'package_id' : 'accommodation_type_id' => $r->id,
                    'check_in_date' => $checkIn->toDateString(),
                    'check_out_date' => $checkOut->toDateString(),
                    'num_adults' => $guests,
                    'num_children' => 0,
                ]);
                $b = $isPackage ? $result->package : $result->accommodation;
                $total = $isPackage ? ($b['capacity'] ?? null) : ($b['total_units'] ?? null);
                $used = $isPackage ? ($b['used'] ?? 0) : ($b['used_units'] ?? 0);

                $cell = self::cell($checkIn, $total, (int) $used, $result->blocked, $isPackage);
                if (! $result->blocked && ! $isPackage && (int) $r->total_units <= 0) {
                    $cell['status'] = 'none';
                }

                return [
                    'id' => $r->id,
                    'name' => $r->name,
                    'area' => $r->conservationArea->short_name,
                    'available' => $result->available && $cell['status'] !== 'none',
                    'status' => $cell['status'],
                    'total' => $total,
                    'used' => (int) $used,
                    'remaining' => $cell['remaining'],
                    'occupancy' => $cell['occupancy'],
                    'needed' => $isPackage ? $guests : ($b['units_required'] ?? null),
                    'nights' => $nights,
                    'message' => $result->message,
                    // Opens New Booking filled in; the booking is still checked in full when saved.
                    'create_url' => $user && $this->access->allows($user, 'bookings.create', $r->conservation_area_id)
                        ? route('admin.bookings.create', [
                            'conservation_area_id' => $r->conservation_area_id,
                            'booking_type' => $isPackage ? 'package' : 'accommodation_only',
                            $isPackage ? 'package_id' : 'accommodation_type_id' => $r->id,
                            'check_in_date' => $checkIn->toDateString(),
                            'check_out_date' => $checkOut->toDateString(),
                            'num_adults' => $guests,
                        ]) : null,
                ];
            })
            ->sortBy([fn ($a, $b) => $b['available'] <=> $a['available'], fn ($a, $b) => ($b['remaining'] ?? PHP_INT_MAX) <=> ($a['remaining'] ?? PHP_INT_MAX)])
            ->values()->all();
    }

    // ---- internals -----------------------------------------------------------

    private function resources(?User $user, string $view, ?int $areaId): Collection
    {
        $query = $view === self::PACKAGES
            ? Package::query()->select(['id', 'name', 'conservation_area_id', 'daily_capacity', 'duration_days'])
            : AccommodationType::query()->select(['id', 'name', 'conservation_area_id', 'total_units', 'capacity']);

        return $this->access->scope($query, $user, 'availability.view')
            ->with('conservationArea:id,name,short_name,sort_order,is_active')
            ->where('is_active', true)
            ->whereHas('conservationArea', fn ($q) => $q->where('is_active', true))
            ->when($areaId, fn ($q) => $q->where('conservation_area_id', $areaId))
            ->get()
            ->sortBy(fn ($r) => [$r->conservationArea->sort_order ?? 0, $r->conservationArea->short_name, $r->name])
            ->values();
    }

    private function summary(string $view, Collection $rows, int|false $i, Collection $bookings): array
    {
        $day = $i === false ? collect() : $rows->map(fn ($r) => $r['cells'][$i]);
        $limited = $day->whereNotIn('status', ['unlimited', 'none']);
        $open = $limited->where('status', '!=', 'blocked');
        $capacity = (int) $open->sum('total');
        $used = (int) $open->sum('used');
        $remaining = (int) $open->sum('remaining');
        $all = $rows->flatMap(fn ($r) => $r['cells']);
        $periodOpen = $all->whereNotIn('status', ['blocked', 'unlimited', 'none']);
        $periodCapacity = (int) $periodOpen->sum('total');
        $pending = $bookings->collapse()->where('status', 'pending');
        $pct = fn (int $n, int $d) => $d > 0 ? (int) round(100 * $n / $d) : null;

        return [
            'inventory' => $view === self::PACKAGES
                ? (int) $rows->where('unlimited', false)->sum('total')
                : (int) $rows->sum('total'),
            'resources' => $rows->count(),
            'unlimited' => $rows->where('unlimited', true)->count(),
            'available' => $remaining,
            'available_pct' => $pct($remaining, $capacity),
            'used' => $used,
            'used_pct' => $pct($used, $capacity),
            'period_occupancy' => $pct((int) $periodOpen->sum('used'), $periodCapacity),
            'full_today' => $day->where('status', 'full')->count(),
            'full_cells' => $all->where('status', 'full')->count(),
            'blocked_today' => $day->where('status', 'blocked')->count(),
            'blocked_cells' => $all->where('status', 'blocked')->count(),
            'pending' => $pending->count(),
            'pending_used' => $view === self::PACKAGES ? (int) $pending->sum(fn ($b) => $b->num_adults + $b->num_children) : null,
        ];
    }

    private function insights(Collection $rows, Collection $dates): array
    {
        $occ = function (Collection $cells) {
            $open = $cells->whereNotIn('status', ['blocked', 'unlimited', 'none']);
            $cap = (int) $open->sum('total');

            return $cap > 0 ? (int) round(100 * $open->sum('used') / $cap) : null;
        };

        return [
            'areas' => $rows->groupBy('area')
                ->map(fn ($g, $area) => ['area' => $area, 'occupancy' => $occ($g->flatMap(fn ($r) => $r['cells'])), 'count' => $g->count()])
                ->filter(fn ($a) => $a['occupancy'] !== null)
                ->sortByDesc('occupancy')->values()->all(),
            'trend' => $dates->values()->map(fn (Carbon $d, $i) => [
                'date' => $d, 'occupancy' => $occ($rows->map(fn ($r) => $r['cells'][$i])),
            ])->all(),
            'high_demand' => $rows->filter(fn ($r) => ($r['occupancy'] ?? 0) > 0)
                ->sortByDesc('occupancy')->take(5)->values()->all(),
            'low' => $rows->map(fn ($r) => $r + ['dates_hit' => collect($r['cells'])->where('status', 'limited')->pluck('date')->all()])
                ->filter(fn ($r) => $r['dates_hit'])->values()->all(),
            'full' => $rows->map(fn ($r) => $r + ['dates_hit' => collect($r['cells'])->where('status', 'full')->pluck('date')->all()])
                ->filter(fn ($r) => $r['dates_hit'])->values()->all(),
        ];
    }
}
