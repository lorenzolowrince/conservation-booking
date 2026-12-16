<?php

namespace App\Http\Controllers\Admin;

use App\Exports\ReportTablesExport;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\AppSetting;
use App\Services\Occupancy\OccupancyDashboard;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/** Admin > Occupancy & Forecasting (docs/occupancy-forecasting.md). */
class OccupancyController extends Controller
{
    public function index(Request $request, OccupancyDashboard $dashboard)
    {
        return view('admin.occupancy.index', $dashboard->build($request->user(), $request->only(OccupancyDashboard::INPUT)) + [
            'input' => $request->only(OccupancyDashboard::INPUT),
        ]);
    }

    public function export(Request $request, OccupancyDashboard $dashboard)
    {
        $data = $dashboard->build($request->user(), $request->only(OccupancyDashboard::INPUT));
        $format = $request->input('format') === 'pdf' ? 'pdf' : 'xlsx';
        [$head, $rows] = OccupancyDashboard::reportRows($data);
        $meta = [
            'title' => 'Occupancy & Forecasting',
            'period' => $data['filter']->periodLabel(),
            'areas' => $data['filter']->areaIds === null ? 'All areas' : $data['areas']->pluck('short_name')->join(', '),
            'generated' => $data['generated']->format('d M Y H:i'),
        ];
        $tables = ['Occupancy by accommodation' => [$head, $rows]];
        $tables['Forecast ' . $data['horizon']['label']] = [
            ['Night', 'Operational rooms', 'Confirmed', 'Pending (not counted)', 'Forecast (expected)', 'Conservative', 'Optimistic', 'Estimate?'],
            collect($data['forecast']['nights'])->map(fn ($n, $d) => [$d, $n['operational'], $n['confirmed'], $n['pending'],
                round($n['expected'], 1), round($n['conservative'], 1), round($n['optimistic'], 1), $n['estimated'] ? 'Estimate' : 'Confirmed only'])->values()->all(),
        ];

        ActivityLog::record(ActivityLog::ACTION_RECORD_CREATED, null,
            'Occupancy report exported as ' . strtoupper($format) . ' (' . $meta['period'] . ').',
            changes: ['format' => $format, 'filters' => $request->only(OccupancyDashboard::INPUT)], areaId: $data['filter']->single());

        $name = 'occupancy-report-' . now()->format('Y-m-d');

        return $format === 'pdf'
            ? Pdf::loadView('admin.occupancy.pdf', ['tables' => $tables, 'meta' => $meta, 'insights' => $data['insights'], 'alerts' => $data['alerts']])
                ->setPaper('a4', 'landscape')->download("{$name}.pdf")
            : Excel::download(new ReportTablesExport($tables, $meta), "{$name}.xlsx");
    }

    public function updateSettings(Request $request)
    {
        $v = $request->validate([
            'high' => 'required|integer|min:1|max:100',
            'near_full' => 'required|integer|min:1|max:100|gte:high',
            'full' => 'required|integer|min:1|max:100|gte:near_full',
            'low' => 'required|integer|min:0|max:100|lt:high',
        ], [
            'near_full.gte' => '“Near full” must be at least the “high demand” level.',
            'full.gte' => '“Fully booked” must be at least the “near full” level.',
            'low.lt' => '“Low demand” must be below the “high demand” level.',
        ]);
        $before = OccupancyDashboard::thresholds();
        AppSetting::put('occupancy.thresholds', array_map('intval', $v), $request->user()->id);
        ActivityLog::record(ActivityLog::ACTION_RECORD_UPDATED, null, 'Occupancy alert thresholds changed.', changes: ['before' => $before, 'after' => $v]);

        return back()->with('success', 'Alert thresholds saved.');
    }
}
