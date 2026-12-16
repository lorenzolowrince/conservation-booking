<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\ConservationArea;
use App\Services\Dashboard\Metrics;
use App\Services\Workspace\AreaWorkspace;
use App\Support\Workspace;
use Illuminate\Http\Request;

/** The area workspace (docs/area-workspace.md): one conservation area, what needs doing, and links to every screen that updates it. */
class AreaDashboardController extends Controller
{
    public function show(Request $request, ConservationArea $area, Metrics $metrics, AreaWorkspace $workspace)
    {
        $user = $request->user();
        Workspace::remember($area);
        $filter = $metrics->filter($user, ['area' => $area->id] + $request->only(['period', 'from', 'to']), 'areas.view');
        $canBookings = $user->can('bookings.view', $area);

        $types = $area->accommodationTypes()->withCount(['units' => fn ($q) => $q->where('is_active', true)])->orderBy('name')->get();
        $tonight = $metrics->tonight($types->where('is_active', true));
        $packages = $area->packages()->orderByDesc('is_active')->orderBy('sort_order')->orderBy('name')->get();
        $activities = $area->activities()->orderByDesc('is_active')->orderBy('sort_order')->orderBy('name')->get();

        $data = compact('area', 'filter', 'types', 'tonight', 'packages', 'activities', 'canBookings');
        $data['switchTo'] = Workspace::areas($user);
        $data['limited'] = Workspace::limited($user);
        $data['todo'] = $workspace->todo($area, $user);
        $data['tiles'] = $workspace->tiles($area, $user);
        $data['attention'] = $workspace->attention($area, $user);
        $data['years'] = range(now()->year + 1, now()->year - 3);
        $data['areasForFilter'] = collect(); // the area is chosen with the switcher

        if ($canBookings) {
            $week = [today(), today()->addDays(7)];
            $data += [
                'kpis' => $metrics->kpis($filter),
                'monthly' => $metrics->monthly($filter),
                'recent' => $metrics->bookings($filter)->latest()->take(8)->get(),
                'arrivals' => Booking::where('conservation_area_id', $area->id)->whereIn('status', Booking::ACTIVE_STATUSES)
                    ->whereBetween('check_in_date', [$week[0]->toDateString(), $week[1]->toDateString()])
                    ->with(['accommodationType:id,name', 'package:id,name', 'rooms:id,name'])->orderBy('check_in_date')->get(),
                'departures' => Booking::where('conservation_area_id', $area->id)->whereIn('status', Booking::ACTIVE_STATUSES)
                    ->whereBetween('check_out_date', [$week[0]->toDateString(), $week[1]->toDateString()])
                    ->with(['accommodationType:id,name', 'rooms:id,name'])->orderBy('check_out_date')->get(),
                'occupancy' => $metrics->occupancy($filter),
                'popularity' => $metrics->packagePopularity($filter),
            ];
        }

        return view('admin.areas.dashboard', $data);
    }
}
