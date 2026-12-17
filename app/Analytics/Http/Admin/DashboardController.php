<?php

namespace App\Analytics\Http\Admin;

use App\Analytics\Access\WebsiteAccess;
use App\Analytics\Models\Website;
use App\Analytics\Reports\Report;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * One website's analytics dashboard (Admin > Websites & Analytics > a
 * website > Analytics). The route's analytics-website.view gate decides who
 * may open it; every figure comes from Report, which only reads this
 * website's rows.
 */
class DashboardController
{
    public const TABS = [
        'overview' => 'Overview',
        'visitors' => 'Visitors',
        'countries' => 'Countries',
        'pages' => 'Pages',
        'devices' => 'Devices',
        'sources' => 'Traffic sources',
        'live' => 'Live',
    ];

    public function __construct(private readonly WebsiteAccess $access) {}

    public function show(Request $request, Website $website, string $tab = 'overview'): View
    {
        abort_unless(array_key_exists($tab, self::TABS), 404);

        $report = Report::fromRequest($website, $request);

        $data = match ($tab) {
            'overview' => [
                'overview' => $report->overview(),
                'trend' => $report->trend(),
                'pages' => $report->pages(5),
                'countries' => $report->countries(5),
                'sources' => $report->breakdown('source_type'),
                'devices' => $report->breakdown('device'),
                'bots' => $report->botsFiltered(),
                'active' => $report->live()['active'],
            ],
            'visitors' => [
                'overview' => $report->overview(),
                'trend' => $report->trend(),
                'depth' => $report->depth(),
                'durations' => $report->durations(),
                'journeys' => $report->journeys(),
                'lasting' => $report->lastingIdShare(),
            ],
            'countries' => [
                'countries' => $report->countries(),
                'continents' => $report->continents(),
                'trend' => isset($report->filters['country']) ? $report->trend() : null,
            ],
            'pages' => [
                'pages' => $report->pages(50),
                'landing' => $report->landingPages(),
                'exits' => $report->exitPages(),
            ],
            'devices' => [
                'devices' => $report->breakdown('device'),
                'browsers' => $report->breakdown('browser', 15),
                'oses' => $report->breakdown('os', 15),
            ],
            'sources' => [
                'sources' => $report->breakdown('source_type'),
                'referrers' => $report->referrers(),
                'campaigns' => $report->campaigns(),
            ],
            'live' => [],
        };

        return view('admin.analytics.dashboard.show', $data + [
            'website' => $website,
            'tab' => $tab,
            'report' => $report,
            'period' => $report->period,
            'switchTo' => $this->access->websites($request->user())->orderByDesc('is_own_site')->orderBy('name')->get(['id', 'name', 'archived_at']),
            'canEdit' => $this->access->canEdit($request->user(), $website),
        ]);
    }

    /** Who is on the website now, polled by the Live tab every few seconds. */
    public function live(Request $request, Website $website): JsonResponse
    {
        return response()->json(Report::fromRequest($website, $request)->live())
            ->header('Cache-Control', 'no-store');
    }
}
