<?php

namespace App\Http\Controllers\Admin;

use App\Exports\ReportTablesExport;
use App\Http\Controllers\Controller;
use App\Models\AccommodationType;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Package;
use App\Services\Dashboard\Filter;
use App\Services\Dashboard\Metrics;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Reports & Analytics. Every section is limited to the user's areas; money
 * only where they hold finance.view, payment records only with payments.view.
 * The page, CSV, Excel and PDF all come from the same tables.
 */
class ReportController extends Controller
{
    private const INPUT = ['period', 'from', 'to', 'area', 'status', 'package', 'accommodation'];

    public function index(Request $request, Metrics $metrics)
    {
        $user = $request->user();
        $filter = $metrics->filter($user, $request->only(self::INPUT), 'reports.view');
        $data = $this->build($filter, $metrics, $user);

        return view('admin.reports.index', $data + [
            'filter' => $filter,
            'areasForFilter' => $this->access()->areas($user, 'reports.view'),
            'packagesForFilter' => $this->access()->scope(Package::query(), $user, 'reports.view')->with('conservationArea:id,short_name')->orderBy('name')->get(),
            'accommodationsForFilter' => $this->access()->scope(AccommodationType::query(), $user, 'reports.view')->with('conservationArea:id,short_name')->orderBy('name')->get(),
            'years' => range(now()->year + 1, now()->year - 3),
            'reportFilters' => true,
        ]);
    }

    public function export(Request $request, Metrics $metrics)
    {
        $user = $request->user();
        $filter = $metrics->filter($user, $request->only(self::INPUT), 'reports.export');
        $data = $this->build($filter, $metrics, $user);
        $format = in_array($request->input('format'), ['xlsx', 'pdf'], true) ? $request->input('format') : 'csv';
        $name = 'borneo-refugia-report-' . now()->format('Y-m-d');

        ActivityLog::record(ActivityLog::ACTION_RECORD_CREATED, null,
            'Report exported as ' . strtoupper($format) . ' (' . $filter->periodLabel() . ').',
            changes: ['format' => $format, 'filters' => $request->only(self::INPUT), 'areas' => $filter->areaIds ?? 'all'],
            areaId: $filter->single());

        return match ($format) {
            'xlsx' => Excel::download(new ReportTablesExport($data['tables'], $data['meta']), "{$name}.xlsx"),
            'pdf' => Pdf::loadView('admin.reports.pdf', $data)->setPaper('a4', 'landscape')->download("{$name}.pdf"),
            default => $this->csv($data, "{$name}.csv"),
        };
    }

    /** Everything the report shows, as charts data and as plain tables. */
    private function build(Filter $f, Metrics $m, $user): array
    {
        $kpis = $m->kpis($f);
        $finance = $kpis['finance'];
        $byArea = $m->reservationsByArea($f);
        $byStatus = $m->statusDistribution($f);
        $monthly = $m->monthly($f);
        $occupancy = $m->occupancy($f);
        $popularity = $m->packagePopularity($f);
        $upcoming = $m->upcoming($f, 25);
        $revenueByArea = $finance ? $m->revenueByArea($f) : collect();
        $revenueByAcc = $finance ? $m->revenueBy($f, 'accommodation_type_id') : collect();
        $revenueByPkg = $finance ? $m->revenueBy($f, 'package_id') : collect();
        $payments = $m->paymentSummary($f, $user);
        $rm = fn ($v) => round((float) $v, 2);

        $tables = [];
        $tables['Summary'] = [['Figure', 'Value'], array_filter([
            ['Reservations', $kpis['reservations']],
            ['Pending', $kpis['pending']],
            ['Confirmed', $kpis['confirmed']],
            ['Completed', $kpis['completed']],
            ['Cancelled', $kpis['cancelled']],
            ['Upcoming (from today)', $kpis['upcoming']],
            ['Accommodation facilities', $kpis['facilities']],
            ['Units', $kpis['units']],
            ['Active packages', $kpis['packages']],
            $finance ? ['Booking value (RM)', $rm($finance['value'])] : null,
            $finance ? ['Collected (RM)', $rm($finance['collected'])] : null,
            $finance ? ['Outstanding (RM)', $rm($finance['outstanding'])] : null,
            $finance ? ['Refunds (RM)', $rm($finance['refunds'])] : null,
        ])];
        $tables['Reservations by area'] = [['Conservation area', 'Reservations'], $byArea->map(fn ($r) => [$r['label'], $r['value']])->all()];
        $tables['Booking status'] = [['Status', 'Reservations'], $byStatus->map(fn ($r) => [$r['label'], $r['value']])->all()];
        $tables['Monthly trend'] = [
            array_merge(['Month', 'Bookings'], $finance ? ['Booking value (RM)', 'Collected (RM)'] : []),
            array_map(fn ($mo) => array_merge([$mo['label'], $mo['bookings']], $finance ? [$rm($mo['value']), $rm($mo['collected'])] : []), $monthly['months']),
        ];
        $tables['Accommodation occupancy'] = [['Accommodation', 'Area', 'Unit-nights booked', 'Unit-nights offered', 'Occupancy %'],
            $occupancy->map(fn ($r) => [$r['label'], $r['area'], $r['used'], $r['offered'], $r['value']])->all()];
        $tables['Package popularity'] = [['Package', 'Area', 'Bookings', 'Guests'],
            $popularity->map(fn ($r) => [$r['label'], $r['area'], $r['value'], $r['guests']])->all()];
        if ($finance) {
            $tables['Revenue by area'] = [['Conservation area', 'Booking value (RM)', 'Collected (RM)', 'Outstanding (RM)'],
                $revenueByArea->map(fn ($r) => [$r['label'], $rm($r['value']), $rm($r['collected']), $rm($r['outstanding'])])->all()];
            $tables['Revenue by accommodation'] = [['Accommodation', 'Area', 'Bookings', 'Booking value (RM)', 'Collected (RM)'],
                $revenueByAcc->map(fn ($r) => [$r['label'], $r['area'], $r['bookings'], $rm($r['value']), $rm($r['collected'])])->all()];
            $tables['Revenue by package'] = [['Package', 'Area', 'Bookings', 'Booking value (RM)', 'Collected (RM)'],
                $revenueByPkg->map(fn ($r) => [$r['label'], $r['area'], $r['bookings'], $rm($r['value']), $rm($r['collected'])])->all()];
        }
        if ($payments) {
            $tables['Payments by method'] = [['Method', 'Records', 'Received (RM)', 'Refunded (RM)'],
                $payments['methods']->map(fn ($r) => [$r['label'], $r['count'], $rm($r['received']), $rm($r['refunded'])])->all()];
        }
        $tables['Website bookings by channel'] = [
            array_merge(['How the guest found the website', 'Bookings', 'Confirmed or completed', 'Cancelled'], $finance ? ['Booking value (RM)'] : []),
            $m->byWebsiteChannel($f)->map(fn ($r) => array_merge([$r['label'], $r['bookings'], $r['confirmed'], $r['cancelled']], $finance ? [$rm($r['value'])] : []))->all(),
        ];
        $tables['Upcoming reservations'] = [['Arrival', 'Departure', 'Reference', 'Guest', 'Area', 'Booked', 'Guests', 'Status'],
            $upcoming->map(fn (Booking $b) => [$b->check_in_date->toDateString(), $b->check_out_date->toDateString(), $b->booking_ref, $b->contact_name,
                $b->conservationArea?->short_name, $b->package?->name ?? $b->accommodationType?->name, $b->num_adults + $b->num_children, ucfirst($b->status)])->all()];

        // Kept for the existing utilisation section and CSV layout.
        return [
            'kpis' => $kpis,
            'finance' => $finance,
            'byArea' => $byArea,
            'byStatus' => $byStatus,
            'monthly' => $monthly,
            'occupancy' => $occupancy,
            'popularity' => $popularity,
            'revenueByArea' => $revenueByArea,
            'revenueByAcc' => $revenueByAcc,
            'revenueByPkg' => $revenueByPkg,
            'payments' => $payments,
            'upcoming' => $upcoming,
            'tables' => $tables,
            'meta' => [
                'title' => 'Borneo Refugia report',
                'period' => $f->periodLabel(),
                'areas' => $f->areaIds === null ? 'All conservation areas' : \App\Models\ConservationArea::whereIn('id', $f->areaIds ?: [0])->orderBy('name')->pluck('short_name')->join(', '),
                'generated' => now()->toMalaysia()->format('d M Y, H:i') . ' (Malaysia time)',
                'by' => $user->name,
                'finance_note' => $finance ? null : 'Financial figures are not included: they are not part of your access.',
            ],
        ];
    }

    private function csv(array $data, string $filename)
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, [$data['meta']['title']]);
        fputcsv($out, ['Report period', $data['meta']['period']]);
        fputcsv($out, ['Conservation areas', $data['meta']['areas']]);
        fputcsv($out, ['Generated', $data['meta']['generated']]);
        foreach ($data['tables'] as $title => [$head, $rows]) {
            fputcsv($out, []);
            fputcsv($out, [$title]);
            fputcsv($out, $head);
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, $row));
            }
        }
        rewind($out);
        $csv = stream_get_contents($out);

        return Response::make($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }
}
