<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\SitePageView;
use App\Models\SiteVisit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Website Visits, phase 2: Admin › Website Visits (docs/website-visits.md).
 */
class WebsiteVisitsDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-10 04:00:00'); // 12:00 in Malaysia
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function visit(string $at, array $attrs = [], array $pages = ['/']): SiteVisit
    {
        $visit = SiteVisit::create($attrs + [
            'visitor_hash' => hash('sha256', uniqid('', true)),
            'started_at' => $at,
            'last_activity_at' => $at,
            'entry_path' => $pages[0],
            'exit_path' => end($pages),
            'pageviews' => count($pages),
            'duration_seconds' => 60,
            'is_bounce' => count($pages) === 1,
            'channel' => 'direct',
            'device' => 'desktop',
            'browser' => 'Chrome',
            'os' => 'Windows',
        ]);
        foreach ($pages as $path) {
            SitePageView::create(['visit_id' => $visit->id, 'path' => $path, 'viewed_at' => $at, 'engaged_seconds' => 30]);
        }

        return $visit;
    }

    private function seedVisits(): void
    {
        // This week.
        $this->visit('2026-06-09 02:00:00', ['channel' => 'organic', 'referrer_domain' => 'google.com'], ['/', '/destinations/danum-valley']);
        $this->visit('2026-06-09 03:00:00', ['channel' => 'social', 'referrer_domain' => 'facebook.com', 'device' => 'mobile', 'browser' => 'Safari', 'os' => 'iOS'], ['/destinations/danum-valley']);
        $this->visit('2026-06-10 01:00:00', ['utm_source' => 'newsletter', 'utm_medium' => 'email', 'utm_campaign' => 'june', 'channel' => 'email'], ['/about']);
        // The week before.
        $this->visit('2026-06-02 02:00:00');
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'all_areas' => true]);
    }

    public function test_admin_sees_the_figures(): void
    {
        $this->seedVisits();

        $this->actingAs($this->admin())->get(route('admin.visits.index', ['period' => '7d']))
            ->assertOk()
            ->assertSee('Website Visits')
            ->assertSeeInOrder(['Visitors', '3', 'Visits', '3', 'Page views', '4'])
            ->assertSee('▲ 200%', false)          // 3 visitors against 1
            ->assertSee('/destinations/danum-valley')
            ->assertSee('google.com')
            ->assertSee('newsletter')
            ->assertSee('Mobile')
            ->assertSee('Safari');
    }

    public function test_filters_narrow_every_figure(): void
    {
        $this->seedVisits();

        $this->actingAs($this->admin())->get(route('admin.visits.index', ['period' => '7d', 'channel' => 'social']))
            ->assertOk()
            ->assertSee('Showing only:')
            ->assertSee('Channel:')
            ->assertSee('facebook.com')
            ->assertDontSee('google.com')
            ->assertDontSee('newsletter');

        // Invalid filter values are ignored, not errors.
        $this->actingAs($this->admin())->get(route('admin.visits.index', ['channel' => 'nonsense', 'device' => 'fridge']))
            ->assertOk()->assertDontSee('Showing only:');
    }

    public function test_every_period_and_a_custom_range_work(): void
    {
        $this->seedVisits();
        $admin = $this->admin();

        foreach (['today', 'yesterday', '7d', '30d', '90d', 'month', 'lastmonth', '12m'] as $p) {
            $this->actingAs($admin)->get(route('admin.visits.index', ['period' => $p]))->assertOk();
        }
        $this->actingAs($admin)->get(route('admin.visits.index', ['period' => 'custom', 'from' => '2026-06-01', 'to' => '2026-06-09']))
            ->assertOk()->assertSee('1 Jun – 9 Jun 2026');
    }

    public function test_hourly_trend_is_in_malaysian_time(): void
    {
        // 01:00 UTC is 9 am in Malaysia.
        $this->visit('2026-06-10 01:00:00');

        $report = new \App\Services\Visits\Report(\App\Services\Visits\Period::fromRequest(new \Illuminate\Http\Request(['period' => 'today']), 'Asia/Kuala_Lumpur'));
        $trend = $report->trend();

        $this->assertSame(1, $trend['visitors'][array_search('9am', $trend['labels'], true)]);
        $this->assertNull(end($trend['visitors']), 'hours still to come are gaps');
    }

    public function test_right_now(): void
    {
        $this->visit(now()->subMinutes(2)->toDateTimeString(), ['last_activity_at' => now()->subMinutes(2)], ['/services']);
        $this->visit(now()->subMinutes(20)->toDateTimeString());

        $this->actingAs($this->admin())->getJson(route('admin.visits.live'))
            ->assertOk()->assertJson(['active' => 1, 'pages' => [['path' => '/services', 'visits' => 1]]]);
    }

    public function test_export_csv_and_excel_and_it_is_audited(): void
    {
        $this->seedVisits();
        $admin = $this->admin();

        $csv = $this->actingAs($admin)->get(route('admin.visits.export', ['period' => '7d', 'format' => 'csv']));
        $csv->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('/destinations/danum-valley', $csv->getContent());
        $this->assertStringContainsString('Referring sites', $csv->getContent());

        $this->actingAs($admin)->get(route('admin.visits.export', ['period' => '7d', 'format' => 'xlsx']))->assertOk()->assertDownload();
        $this->assertSame(2, ActivityLog::where('description', 'like', 'Website visits exported%')->count());
    }

    public function test_access(): void
    {
        $viewer = User::factory()->create(['role' => 'viewer', 'all_areas' => true]);
        $staff = User::factory()->create(['role' => 'staff', 'all_areas' => true]);
        $guest = User::factory()->create(['role' => 'user']);

        $this->actingAs($viewer)->get(route('admin.visits.index'))->assertOk()->assertDontSee('Download Excel');
        $this->actingAs($viewer)->get(route('admin.visits.export'))->assertForbidden();
        $this->actingAs($staff)->get(route('admin.visits.index'))->assertForbidden();
        $this->actingAs($staff)->getJson(route('admin.visits.live'))->assertForbidden();
        $this->actingAs($guest)->get(route('admin.visits.index'))->assertForbidden();
        auth()->logout();
        $this->get(route('admin.visits.index'))->assertRedirect(route('login'));
    }

    public function test_empty_state(): void
    {
        $this->actingAs($this->admin())->get(route('admin.visits.index'))
            ->assertOk()->assertSee('No visits have been recorded yet');
    }

    public function test_dashboard_card_for_those_who_can_see_visits(): void
    {
        $this->seedVisits();
        $staff = User::factory()->create(['role' => 'staff', 'all_areas' => true]);

        $this->actingAs($this->admin())->get(route('admin.dashboard'))->assertOk()->assertSee('Open Website Visits');
        $this->actingAs($staff)->get(route('admin.dashboard'))->assertOk()->assertDontSee('Open Website Visits');
    }
}
