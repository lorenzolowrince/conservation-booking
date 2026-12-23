<?php

namespace App\Http\Controllers\Admin;

use App\Exports\ReportTablesExport;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\SiteVisit;
use App\Services\Visits\Period;
use App\Services\Visits\Report;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Admin › Website Visits (docs/website-visits.md): visitor statistics for the
 * public website. visits.view to see, visits.export to download.
 */
class VisitController extends Controller
{
    public function index(Request $request)
    {
        $report = Report::fromRequest($request);
        $bookingAreas = $this->bookingAreas($request);

        return view('admin.visits.index', [
            'report' => $report,
            'period' => $report->period,
            'presets' => Period::PRESETS,
            'overview' => $report->overview(),
            'trend' => $report->trend(),
            'pages' => $report->pages(),
            'entryPages' => $report->entryPages(10),
            'exitPages' => $report->exitPages(10),
            'channels' => $report->channels(),
            'referrers' => $report->referrers(),
            'campaigns' => $report->campaigns(),
            'devices' => $report->devices(),
            'browsers' => $report->breakdown('browser', 8),
            'systems' => $report->breakdown('os', 8),
            'live' => $report->live(),
            'funnel' => $report->funnel(),
            'bookingsByChannel' => $bookingAreas === false ? null : $report->bookingsByChannel($bookingAreas),
            'firstVisit' => SiteVisit::min('started_at'),
        ]);
    }

    /**
     * Areas whose bookings the user may see: null = every area, false = none
     * (then booking figures are not shown at all).
     */
    private function bookingAreas(Request $request): array|false|null
    {
        if (! $request->user()->can('bookings.view')) {
            return false;
        }

        return $this->access()->areaIds($request->user(), 'bookings.view');
    }

    /** "Right now", polled by the page every 30 seconds. */
    public function live(Request $request): JsonResponse
    {
        return response()->json(Report::fromRequest($request)->live())->header('Cache-Control', 'no-store');
    }

    public function export(Request $request)
    {
        $report = Report::fromRequest($request);
        $format = $request->input('format') === 'xlsx' ? 'xlsx' : 'csv';
        $name = 'website-visits-' . $report->period->start->format('Y-m-d') . '-to-' . $report->period->end->subDay()->format('Y-m-d');
        $meta = [
            'title' => 'Borneo Refugia website visits',
            'period' => $report->period->label(),
            'areas' => 'Public website; filters: ' . $report->filtersText(),
            'generated' => now(config('visits.timezone'))->format('d M Y, H:i'),
        ];

        ActivityLog::record(ActivityLog::ACTION_RECORD_CREATED, null,
            'Website visits exported as ' . strtoupper($format) . ' (' . $report->period->label() . ').',
            changes: ['format' => $format, 'query' => $report->query()]);

        $tables = $report->tables();
        if (($areas = $this->bookingAreas($request)) !== false) {
            $tables['Bookings by channel'] = [['Channel', 'Booking requests', 'Confirmed', 'Cancelled', 'Visits', 'Requests per 100 visits'],
                $report->bookingsByChannel($areas)->map(fn ($r) => [$r['label'], $r['sent'], $r['confirmed'], $r['cancelled'], $r['visits'] ?? '', $r['conversion'] === null ? '' : round($r['conversion'], 1)])->all()];
        }

        return $format === 'xlsx'
            ? Excel::download(new ReportTablesExport($tables, $meta), "{$name}.xlsx")
            : $this->csv($tables, $meta, "{$name}.csv");
    }

    private function csv(array $tables, array $meta, string $filename)
    {
        $safe = fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v;
        $out = fopen('php://temp', 'r+');
        fputcsv($out, [$meta['title']]);
        fputcsv($out, ['Period', $meta['period']]);
        fputcsv($out, ['Scope', $meta['areas']]);
        fputcsv($out, ['Generated', $meta['generated']]);
        foreach ($tables as $title => [$head, $rows]) {
            fputcsv($out, []);
            fputcsv($out, [$title]);
            fputcsv($out, $head);
            foreach ($rows as $row) {
                fputcsv($out, array_map($safe, $row));
            }
        }
        rewind($out);

        return Response::make(stream_get_contents($out), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }
}
