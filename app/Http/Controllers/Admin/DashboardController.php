<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Backup;
use App\Models\Booking;
use App\Models\ConservationArea;
use App\Services\Dashboard\Metrics;
use Illuminate\Http\Request;

/**
 * The admin landing page: figures, destination cards and charts for the
 * areas the user is assigned to (every area for a Super Administrator).
 */
class DashboardController extends Controller
{
    public function index(Request $request, Metrics $metrics)
    {
        $user = $request->user();
        $filter = $metrics->filter($user, $request->only(['period', 'from', 'to', 'area']));

        $canBookings = $user->can('bookings.view');
        $areasForFilter = $this->access()->areas($user, 'bookings.view');

        $data = [
            'filter' => $filter,
            'areasForFilter' => $areasForFilter,
            'years' => $this->years(),
            'canBookings' => $canBookings,
            'access' => $this->accessSummary($user, $areasForFilter),
        ];

        if ($canBookings) {
            $data += [
                'kpis' => $metrics->kpis($filter),
                'cards' => $metrics->areaCards($filter, $user),
                'byArea' => $metrics->reservationsByArea($filter),
                'byStatus' => $metrics->statusDistribution($filter),
                'monthly' => $metrics->monthly($filter),
                'revenueByArea' => $metrics->revenueByArea($filter),
                'upcoming' => $metrics->upcoming($filter, 8),
                'recent' => $metrics->bookings($filter)->with('conservationArea:id,short_name')->latest()->take(8)->get(),
                'financeAreaIds' => $filter->financeAreaIds,
            ];
        }

        // Website visits, last 7 days against the 7 days before (docs/website-visits.md).
        $data['visits'] = $user->can('visits.view')
            ? (new \App\Services\Visits\Report(\App\Services\Visits\Period::fromRequest(new Request(['period' => '7d']), config('visits.timezone'))))->overview()
            : null;

        $data['lastBackup'] = $user->can('settings.view') ? Backup::where('status', 'completed')->latest()->first() : null;

        return view('admin.dashboard', $data);
    }

    /** Years that have bookings, plus this and next year, for the period menu. */
    private function years(): array
    {
        $first = (int) (Booking::min('check_in_date') ? substr((string) Booking::min('check_in_date'), 0, 4) : now()->year);

        return range(now()->year + 1, min($first, now()->year));
    }

    /** "What can I see": shown at the top so the scope is never a surprise. */
    private function accessSummary($user, $areas): array
    {
        $all = $user->isSuperAdmin() || ($user->all_areas && $areas->count() === ConservationArea::count());

        return [
            'role' => $user->roleLabel(),
            'areas' => $all ? 'All conservation areas' : ($areas->pluck('short_name')->join(', ') ?: 'No areas assigned yet'),
            'finance' => $user->can('finance.view'),
        ];
    }
}
