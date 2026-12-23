<?php

namespace App\Services\Dashboard;

use App\Models\AccommodationType;
use App\Models\AccommodationUnit;
use App\Models\Activity;
use App\Models\AvailabilityBlock;
use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\Package;
use App\Models\Payment;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AvailabilityService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Every figure on the dashboards and reports, worked out from live records
 * and limited to what the user may see: bookings in the areas where they hold
 * bookings.view (or reports.view for reports), money only where they hold
 * finance.view.
 *
 * Booking value = the total of bookings that are not cancelled.
 * Collected     = payments received less refunds (payment records), on all
 *                 bookings including cancelled ones (kept deposits, refunds).
 * Outstanding   = booking value not yet collected, per booking.
 */
class Metrics
{
    public function __construct(private AccessControl $access) {}

    /**
     * The slice the user asked for, checked against what they may see.
     * $basePermission is bookings.view on dashboards, reports.view on reports.
     */
    public function filter(User $user, array $input, string $basePermission = 'bookings.view'): Filter
    {
        $allowed = $this->access->areaIds($user, $basePermission); // null = every area
        $areaId = isset($input['area']) && $input['area'] !== '' ? (int) $input['area'] : null;
        if ($areaId !== null && $allowed !== null && ! in_array($areaId, $allowed, true)) {
            abort(403, 'You do not have access to this conservation area.');
        }

        $areaIds = $areaId !== null ? [$areaId] : $allowed;
        $financeIds = $this->access->areaIds($user, 'finance.view');
        $financeIds = $financeIds === null ? $areaIds : array_values(array_intersect($areaIds ?? $this->allAreaIds(), $financeIds));

        [$from, $to] = $this->period($input);

        return new Filter(
            areaIds: $areaIds,
            financeAreaIds: $financeIds,
            from: $from,
            to: $to,
            status: array_key_exists((string) ($input['status'] ?? ''), Booking::STATUSES) ? $input['status'] : null,
            packageId: ! empty($input['package']) ? (int) $input['package'] : null,
            accommodationTypeId: ! empty($input['accommodation']) ? (int) $input['accommodation'] : null,
            period: $input['period'] ?? ($from || $to ? 'custom' : 'all'),
        );
    }

    /** Presets first (this month, this year, last 12 months, a year), then a custom range. */
    private function period(array $input): array
    {
        $today = today();

        return match ($input['period'] ?? null) {
            'month' => [$today->copy()->startOfMonth(), $today->copy()->endOfMonth()->startOfDay()],
            'year' => [$today->copy()->startOfYear(), $today->copy()->endOfYear()->startOfDay()],
            '12m' => [$today->copy()->subMonths(11)->startOfMonth(), $today->copy()->endOfMonth()->startOfDay()],
            'next30' => [$today->copy(), $today->copy()->addDays(30)],
            default => preg_match('/^\d{4}$/', (string) ($input['period'] ?? ''))
                ? [Carbon::create((int) $input['period'])->startOfYear(), Carbon::create((int) $input['period'])->endOfYear()->startOfDay()]
                : [
                    ! empty($input['from']) ? Carbon::parse($input['from'])->startOfDay() : null,
                    ! empty($input['to']) ? Carbon::parse($input['to'])->startOfDay() : null,
                ],
        };
    }

    // ---- base queries ---------------------------------------------------

    public function areas(Filter $f): Collection
    {
        return $this->inAreas(ConservationArea::query(), $f->areaIds, 'id')->orderBy('sort_order')->orderBy('name')->get();
    }

    /** Bookings whose stay starts inside the period, in the user's areas. */
    public function bookings(Filter $f, bool $withStatus = true): Builder
    {
        return $this->inAreas(Booking::query(), $f->areaIds)
            ->when($f->from, fn ($q) => $q->whereDate('check_in_date', '>=', $f->from))
            ->when($f->to, fn ($q) => $q->whereDate('check_in_date', '<=', $f->to))
            ->when($f->packageId, fn ($q) => $q->where('package_id', $f->packageId))
            ->when($f->accommodationTypeId, fn ($q) => $q->where('accommodation_type_id', $f->accommodationTypeId))
            ->when($withStatus && $f->status, fn ($q) => $q->where('status', $f->status));
    }

    private function inAreas(Builder $q, ?array $ids, string $column = 'conservation_area_id'): Builder
    {
        return $ids === null ? $q : $q->whereIn($column, $ids ?: [0]);
    }

    private function allAreaIds(): array
    {
        return ConservationArea::pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    // ---- headline figures -------------------------------------------------

    public function kpis(Filter $f): array
    {
        $byStatus = $this->bookings($f, withStatus: false)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $types = $this->inAreas(AccommodationType::query(), $f->areaIds)->where('is_active', true);

        $kpis = [
            'areas' => $this->inAreas(ConservationArea::query(), $f->areaIds, 'id')->count(),
            'facilities' => (clone $types)->count(),
            'units' => (int) (clone $types)->sum('total_units'),
            'named_rooms' => $this->inAreas(AccommodationUnit::query(), $f->areaIds)->where('is_active', true)->count(),
            'packages' => $this->inAreas(Package::query(), $f->areaIds)->where('is_active', true)->count(),
            'activities' => $this->inAreas(Activity::query(), $f->areaIds)->where('is_active', true)->count(),
            'reservations' => (int) $byStatus->sum(),
            'pending' => (int) ($byStatus['pending'] ?? 0),
            'confirmed' => (int) ($byStatus['confirmed'] ?? 0),
            'completed' => (int) ($byStatus['completed'] ?? 0),
            'cancelled' => (int) ($byStatus['cancelled'] ?? 0),
            'upcoming' => $this->upcomingQuery($f)->count(),
        ];

        return $kpis + ['finance' => $this->finance($f)];
    }

    /** Pending or confirmed stays from today on (ignores the period). */
    public function upcomingQuery(Filter $f): Builder
    {
        return $this->inAreas(Booking::query(), $f->areaIds)
            ->whereIn('status', Booking::ACTIVE_STATUSES)
            ->whereDate('check_in_date', '>=', today())
            ->when($f->packageId, fn ($q) => $q->where('package_id', $f->packageId))
            ->when($f->accommodationTypeId, fn ($q) => $q->where('accommodation_type_id', $f->accommodationTypeId));
    }

    /**
     * Money for the bookings in the slice, only in finance areas.
     * Null when the user may not see money anywhere in the slice.
     */
    public function finance(Filter $f, ?Builder $bookings = null): ?array
    {
        if ($f->financeAreaIds !== null && $f->financeAreaIds === []) {
            return null;
        }

        // Value and outstanding: bookings not cancelled. Collected and refunds:
        // every booking, since money is also received (a kept deposit) and
        // refunded on cancelled ones.
        $all = $this->inAreas($bookings ?? $this->bookings($f), $f->financeAreaIds);
        $rows = (clone $all)->get(['id', 'total_amount', 'status']);
        $sums = Payment::valid()->whereIn('booking_id', $rows->pluck('id')->all() ?: [0])
            ->selectRaw('booking_id, type, SUM(amount) as s')->groupBy('booking_id', 'type')->get();
        $net = [];
        $refunds = 0.0;
        foreach ($sums as $s) {
            $sign = $s->type === Payment::TYPE_REFUND ? -1 : 1;
            $net[$s->booking_id] = ($net[$s->booking_id] ?? 0) + $sign * (float) $s->s;
            if ($s->type === Payment::TYPE_REFUND) {
                $refunds += (float) $s->s;
            }
        }

        $active = $rows->where('status', '!=', 'cancelled');
        $value = (float) $active->sum('total_amount');
        $collected = array_sum($net);
        $outstanding = $active->sum(fn ($b) => max(0, (float) $b->total_amount - ($net[$b->id] ?? 0)));

        return [
            'value' => round($value, 2),
            'collected' => round($collected, 2),
            'outstanding' => round($outstanding, 2),
            'refunds' => round($refunds, 2),
            'partial' => $f->financeAreaIds !== null && $f->areaIds !== null && count(array_diff($f->areaIds, $f->financeAreaIds)) > 0,
        ];
    }

    // ---- per area -------------------------------------------------------

    /** One summary per area for the destination cards. */
    public function areaCards(Filter $f, User $user): Collection
    {
        $areas = $this->areas($f)->load(['accommodationTypes' => fn ($q) => $q->where('is_active', true)]);

        $counts = $this->bookings($f)->selectRaw('conservation_area_id, COUNT(*) as n')->groupBy('conservation_area_id')->pluck('n', 'conservation_area_id');
        $upcoming = $this->upcomingQuery($f)->selectRaw('conservation_area_id, COUNT(*) as n')->groupBy('conservation_area_id')->pluck('n', 'conservation_area_id');
        $packages = $this->inAreas(Package::query(), $f->areaIds)->where('is_active', true)
            ->selectRaw('conservation_area_id, COUNT(*) as n')->groupBy('conservation_area_id')->pluck('n', 'conservation_area_id');
        $rooms = $this->inAreas(AccommodationUnit::query(), $f->areaIds)->where('is_active', true)
            ->selectRaw('conservation_area_id, COUNT(*) as n')->groupBy('conservation_area_id')->pluck('n', 'conservation_area_id');
        $activities = $this->inAreas(Activity::query(), $f->areaIds)->where('is_active', true)
            ->selectRaw('conservation_area_id, COUNT(*) as n')->groupBy('conservation_area_id')->pluck('n', 'conservation_area_id');

        return $areas->map(function (ConservationArea $area) use ($counts, $upcoming, $packages, $rooms, $activities) {
            $tonight = $this->tonight($area->accommodationTypes);

            return [
                'area' => $area,
                'facilities' => $area->accommodationTypes->count(),
                'units' => (int) $area->accommodationTypes->sum('total_units'),
                'named_rooms' => (int) ($rooms[$area->id] ?? 0),
                'packages' => (int) ($packages[$area->id] ?? 0),
                'activities' => (int) ($activities[$area->id] ?? 0),
                'bookings' => (int) ($counts[$area->id] ?? 0),
                'upcoming' => (int) ($upcoming[$area->id] ?? 0),
                'tonight' => $tonight['totals'],
            ];
        });
    }

    /**
     * Tonight's units per accommodation type: available, occupied (by active
     * bookings, the same rule as the availability check) and unavailable
     * (blocked dates).
     */
    public function tonight(Collection $types, ?Carbon $night = null): array
    {
        $night = ($night ?? today())->copy()->startOfDay();
        $next = $night->copy()->addDay();
        $ids = $types->pluck('id')->all();

        $bookings = Booking::activeOverlap($night->toDateString(), $next->toDateString())
            ->whereIn('accommodation_type_id', $ids ?: [0])
            ->get(['accommodation_type_id', 'num_adults', 'num_children', 'room_count']);
        $blocked = AvailabilityBlock::whereIn('accommodation_type_id', $ids ?: [0])
            ->whereDate('start_date', '<=', $night)->whereDate('end_date', '>=', $night)
            ->pluck('accommodation_type_id')->map(fn ($id) => (int) $id)->all();

        $rows = [];
        $totals = ['units' => 0, 'available' => 0, 'occupied' => 0, 'unavailable' => 0];
        foreach ($types as $type) {
            $total = (int) $type->total_units;
            $used = $bookings->where('accommodation_type_id', $type->id)
                ->sum(fn ($b) => Booking::roomsTaken($b, (int) $type->capacity));
            $isBlocked = in_array((int) $type->id, $blocked, true);
            $occupied = min($total, $used);
            $unavailable = $isBlocked ? $total - $occupied : 0;
            $row = ['units' => $total, 'occupied' => $occupied, 'unavailable' => $unavailable, 'available' => max(0, $total - $occupied - $unavailable)];
            $rows[$type->id] = $row;
            foreach ($row as $k => $v) {
                $totals[$k] += $v;
            }
        }

        return ['rows' => $rows, 'totals' => $totals];
    }

    // ---- charts and reports ------------------------------------------------

    /** Reservations per area (all statuses unless filtered). */
    public function reservationsByArea(Filter $f): Collection
    {
        $counts = $this->bookings($f)->selectRaw('conservation_area_id, COUNT(*) as n')->groupBy('conservation_area_id')->pluck('n', 'conservation_area_id');

        return $this->areas($f)->map(fn ($a) => ['label' => $a->short_name, 'value' => (int) ($counts[$a->id] ?? 0)]);
    }

    public function statusDistribution(Filter $f): Collection
    {
        $by = $this->bookings($f, withStatus: false)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');

        return collect(Booking::STATUSES)
            ->map(fn ($label, $key) => ['label' => $label, 'value' => (int) ($by[$key] ?? 0)])->values();
    }

    /**
     * Bookings per month of arrival, and (with finance) booking value and
     * money collected per month. Twelve months ending with the period's last
     * month (or this month).
     */
    public function monthly(Filter $f): array
    {
        $end = ($f->to ?? today())->copy()->startOfMonth();
        $start = $f->from && $f->from->copy()->startOfMonth()->diffInMonths($end) <= 23
            ? $f->from->copy()->startOfMonth()
            : $end->copy()->subMonths(11);

        $months = [];
        for ($m = $start->copy(); $m->lte($end); $m->addMonth()) {
            $months[$m->format('Y-m')] = ['label' => $m->format('M y'), 'bookings' => 0, 'value' => 0.0, 'collected' => 0.0];
        }

        $range = new Filter($f->areaIds, $f->financeAreaIds, $start, $end->copy()->endOfMonth()->startOfDay(), $f->status, $f->packageId, $f->accommodationTypeId, 'custom');
        foreach ($this->bookings($range)->get(['check_in_date', 'status', 'total_amount', 'conservation_area_id']) as $b) {
            $key = $b->check_in_date->format('Y-m');
            if (! isset($months[$key])) {
                continue;
            }
            $months[$key]['bookings']++;
            if ($b->status !== 'cancelled' && ($f->financeAreaIds === null || in_array((int) $b->conservation_area_id, $f->financeAreaIds, true))) {
                $months[$key]['value'] += (float) $b->total_amount;
            }
        }

        $finance = $f->financeAreaIds === null || $f->financeAreaIds !== [];
        if ($finance) {
            $payments = $this->inAreas(Payment::valid(), $f->financeAreaIds)
                ->whereDate('paid_on', '>=', $start)->whereDate('paid_on', '<=', $end->copy()->endOfMonth())
                ->get(['paid_on', 'type', 'amount']);
            foreach ($payments as $p) {
                $key = $p->paid_on->format('Y-m');
                if (isset($months[$key])) {
                    $months[$key]['collected'] += ($p->type === Payment::TYPE_REFUND ? -1 : 1) * (float) $p->amount;
                }
            }
        }

        return ['months' => array_values($months), 'finance' => $finance];
    }

    /** Booking value and money collected per area (finance areas only). */
    public function revenueByArea(Filter $f): Collection
    {
        return $this->areas($f)
            ->filter(fn ($a) => $f->financeAreaIds === null || in_array((int) $a->id, $f->financeAreaIds, true))
            ->map(function ($a) use ($f) {
                $one = new Filter([(int) $a->id], [(int) $a->id], $f->from, $f->to, $f->status, $f->packageId, $f->accommodationTypeId, $f->period);
                $m = $this->finance($one);

                return ['label' => $a->short_name, 'value' => $m['value'], 'collected' => $m['collected'], 'outstanding' => $m['outstanding']];
            })->values();
    }

    /** Booking value and money collected per accommodation type or package. */
    /**
     * Bookings sent from the website, by how the guest found it
     * (docs/website-visits.md, phase 3). Booking value (not cancelled) only
     * where the user may see financial figures.
     */
    public function byWebsiteChannel(Filter $f): Collection
    {
        $rows = $this->bookings($f)->where('source', Booking::SOURCE_PUBLIC)
            ->get(['visit_channel', 'status', 'total_amount', 'conservation_area_id']);
        $financeOk = fn ($b) => $f->financeAreaIds === null || in_array($b->conservation_area_id, $f->financeAreaIds, true);

        return $rows->groupBy(fn ($b) => $b->visit_channel ?? '')->map(fn ($group, $channel) => [
            'label' => $channel === '' ? 'Not known' : (\App\Models\SiteVisit::CHANNELS[$channel] ?? $channel),
            'bookings' => $group->count(),
            'confirmed' => $group->whereIn('status', ['confirmed', 'checked_in', 'completed'])->count(),
            'cancelled' => $group->where('status', 'cancelled')->count(),
            'value' => round((float) $group->where('status', '!=', 'cancelled')->filter($financeOk)->sum('total_amount'), 2),
        ])->sortByDesc('bookings')->values();
    }

    public function revenueBy(Filter $f, string $column): Collection
    {
        if ($f->financeAreaIds !== null && $f->financeAreaIds === []) {
            return collect();
        }
        $model = $column === 'package_id' ? Package::class : AccommodationType::class;
        // Cancelled bookings add no value, but money kept or refunded on them still counts as collected.
        $rows = $this->inAreas($this->bookings($f), $f->financeAreaIds)
            ->whereNotNull($column)->get(['id', $column, 'total_amount', 'status']);
        $net = Payment::valid()->whereIn('booking_id', $rows->pluck('id')->all() ?: [0])->get(['booking_id', 'type', 'amount'])
            ->groupBy('booking_id')->map(fn ($ps) => $ps->sum(fn ($p) => ($p->type === Payment::TYPE_REFUND ? -1 : 1) * (float) $p->amount));
        $names = $model::with('conservationArea:id,short_name')->whereIn('id', $rows->pluck($column)->unique()->all() ?: [0])->get()->keyBy('id');

        return $rows->groupBy($column)->map(fn ($group, $id) => [
            'label' => $names[$id]?->name ?? 'Removed',
            'area' => $names[$id]?->conservationArea?->short_name,
            'bookings' => $group->where('status', '!=', 'cancelled')->count(),
            'value' => round((float) $group->where('status', '!=', 'cancelled')->sum('total_amount'), 2),
            'collected' => round((float) $group->sum(fn ($b) => $net[$b->id] ?? 0), 2),
        ])->sortByDesc('value')->values();
    }

    /** Bookings and guests per package, most booked first. */
    public function packagePopularity(Filter $f): Collection
    {
        $rows = $this->bookings($f)->where('status', '!=', 'cancelled')->whereNotNull('package_id')
            ->selectRaw('package_id, COUNT(*) as bookings, SUM(num_adults + num_children) as guests')
            ->groupBy('package_id')->get()->keyBy('package_id');

        return $this->inAreas(Package::query(), $f->areaIds)->with('conservationArea:id,short_name')
            ->when($f->packageId, fn ($q) => $q->whereKey($f->packageId))
            ->where('is_active', true)->get()
            ->map(fn ($p) => [
                'label' => $p->name,
                'area' => $p->conservationArea?->short_name,
                'value' => (int) ($rows[$p->id]->bookings ?? 0),
                'guests' => (int) ($rows[$p->id]->guests ?? 0),
            ])->sortByDesc('value')->values();
    }

    /**
     * Occupancy per accommodation type over the period (default: this month):
     * unit-nights used by active and completed stays / unit-nights offered.
     */
    public function occupancy(Filter $f): Collection
    {
        $from = ($f->from ?? today()->startOfMonth())->copy();
        $to = ($f->to ?? today()->endOfMonth()->startOfDay())->copy()->addDay(); // exclusive
        $nights = max(1, $from->diffInDays($to));

        $types = $this->inAreas(AccommodationType::query(), $f->areaIds)->with('conservationArea:id,short_name')
            ->when($f->accommodationTypeId, fn ($q) => $q->whereKey($f->accommodationTypeId))
            ->where('is_active', true)->orderBy('conservation_area_id')->orderBy('name')->get();

        $bookings = Booking::whereIn('accommodation_type_id', $types->pluck('id')->all() ?: [0])
            ->whereIn('status', ['pending', 'confirmed', 'checked_in', 'completed'])
            ->whereDate('check_in_date', '<', $to)->whereDate('check_out_date', '>', $from)
            ->get(['accommodation_type_id', 'check_in_date', 'check_out_date', 'num_adults', 'num_children', 'room_count']);

        return $types->map(function (AccommodationType $t) use ($bookings, $from, $to, $nights) {
            $perUnit = max(1, (int) $t->capacity);
            $used = $bookings->where('accommodation_type_id', $t->id)->sum(function ($b) use ($from, $to, $perUnit) {
                $start = $b->check_in_date->max($from);
                $end = $b->check_out_date->min($to);
                $n = max(0, $start->diffInDays($end));

                return $n * Booking::roomsTaken($b, $perUnit);
            });
            $offered = max(0, (int) $t->total_units) * $nights;

            return [
                'label' => $t->name,
                'area' => $t->conservationArea?->short_name,
                'used' => (int) $used,
                'offered' => $offered,
                'value' => $offered > 0 ? round(min(100, $used / $offered * 100), 1) : 0.0,
            ];
        })->values();
    }

    /** Pending and confirmed arrivals from today, soonest first. */
    public function upcoming(Filter $f, int $limit = 10): Collection
    {
        return $this->upcomingQuery($f)->with(['conservationArea:id,short_name', 'package:id,name', 'accommodationType:id,name'])
            ->orderBy('check_in_date')->limit($limit)->get();
    }

    /** Payments and refunds by method (payments.view areas). */
    public function paymentSummary(Filter $f, User $user): ?array
    {
        $ids = $this->access->areaIds($user, 'payments.view');
        if ($ids !== null) {
            $ids = array_values(array_intersect($ids, $f->areaIds ?? $ids));
            if (! $ids) {
                return null;
            }
        } else {
            $ids = $f->areaIds;
        }

        $q = $this->inAreas(Payment::valid(), $ids)
            ->when($f->from, fn ($q) => $q->whereDate('paid_on', '>=', $f->from))
            ->when($f->to, fn ($q) => $q->whereDate('paid_on', '<=', $f->to));

        $rows = (clone $q)->selectRaw('method, type, COUNT(*) as n, SUM(amount) as s')->groupBy('method', 'type')->get();
        $methods = $rows->groupBy('method')->map(fn ($g, $m) => [
            'label' => Payment::METHODS[$m] ?? ($m ?: 'Not recorded'),
            'received' => round((float) $g->where('type', Payment::TYPE_PAYMENT)->sum('s'), 2),
            'refunded' => round((float) $g->where('type', Payment::TYPE_REFUND)->sum('s'), 2),
            'count' => (int) $g->sum('n'),
        ])->sortByDesc('received')->values();

        return [
            'methods' => $methods,
            'received' => round((float) $methods->sum('received'), 2),
            'refunded' => round((float) $methods->sum('refunded'), 2),
        ];
    }
}
