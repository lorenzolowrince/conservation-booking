<?php

namespace Tests\Feature\Analytics;

use App\Analytics\Models\Website;
use App\Analytics\Reports\Period;
use App\Analytics\Reports\Report;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The per-website dashboard: exact figures from known visits, the comparison
 * period, filters, and that nobody sees a website they have no access to.
 */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private Website $a;

    private Website $b;

    protected function setUp(): void
    {
        parent::setUp();
        // 18 Dec 2026, 12:00 in Kuala Lumpur (04:00 UTC).
        $this->travelTo(CarbonImmutable::parse('2026-12-18 04:00:00', 'UTC'));
        $this->a = $this->website('site-a.test', 'Site A');
        $this->b = $this->website('site-b.test', 'Site B');
        $this->seedVisits();
    }

    private function website(string $domain, string $name): Website
    {
        return Website::create([
            'organisation_id' => DB::table('analytics_organisations')->value('id') ?? DB::table('analytics_organisations')->insertGetId(['name' => 'Org', 'slug' => 'org']),
            'name' => $name,
            'url' => 'https://'.$domain,
            'tracking_id' => Website::generateTrackingId(),
            'allowed_domains' => [$domain],
            'timezone' => 'Asia/Kuala_Lumpur',
            'last_event_at' => now(),
        ]);
    }

    private function visitor(Website $site, string $hash, bool $persistent): int
    {
        return DB::table('analytics_visitors')->insertGetId([
            'website_id' => $site->id, 'visitor_hash' => str_pad($hash, 64, '0'), 'is_persistent' => $persistent,
            'first_seen_at' => now(), 'last_seen_at' => now(), 'sessions_count' => 1,
        ]);
    }

    /** A visit (times in UTC) and its page views, a minute apart. */
    private function visit(Website $site, int $visitor, string $start, array $paths, array $extra = []): int
    {
        $start = CarbonImmutable::parse($start, 'UTC');
        $id = DB::table('analytics_sessions')->insertGetId($extra + [
            'website_id' => $site->id, 'visitor_id' => $visitor,
            'started_at' => $start, 'last_activity_at' => $start->addMinutes(max(0, count($paths) - 1)),
            'duration_seconds' => 60 * max(0, count($paths) - 1), 'page_views' => count($paths), 'events_count' => 0,
            'landing_path' => $paths[0], 'exit_path' => end($paths),
            'country' => 'MY', 'continent' => 'AS', 'device' => 'desktop', 'browser' => 'Chrome', 'os' => 'Windows',
            'source_type' => 'direct', 'is_new' => true, 'is_bounce' => count($paths) === 1,
        ]);
        foreach ($paths as $i => $path) {
            DB::table('analytics_page_views')->insert([
                'website_id' => $site->id, 'session_id' => $id, 'path' => $path, 'title' => 'Title of '.$path,
                'viewed_at' => $start->addMinutes($i), 'engaged_seconds' => $i === 0 ? 40 : 0,
            ]);
        }

        return $id;
    }

    private function seedVisits(): void
    {
        $v1 = $this->visitor($this->a, 'a1', true);
        $v2 = $this->visitor($this->a, 'a2', false);
        $v3 = $this->visitor($this->a, 'a3', false);

        // This period (19 Nov - 18 Dec, local).
        $this->visit($this->a, $v1, '2026-12-01 02:00:00', ['/']);                                  // first visit of v1
        $this->visit($this->a, $v1, '2026-12-18 02:00:00', ['/', '/packages', '/book'],            // today 10:00 local
            ['is_new' => false, 'source_type' => 'organic', 'referrer_domain' => 'google.com', 'utm_campaign' => null]);
        $this->visit($this->a, $v2, '2026-12-10 03:00:00', ['/packages'],
            ['country' => 'SG', 'device' => 'mobile', 'browser' => 'Safari', 'os' => 'iOS', 'source_type' => 'social', 'referrer_domain' => 'facebook.com', 'utm_source' => 'fb', 'utm_medium' => 'social', 'utm_campaign' => 'dec-promo']);

        // The comparison period (20 Oct - 18 Nov).
        $this->visit($this->a, $v3, '2026-11-10 03:00:00', ['/']);

        // Another website, in the same period: must never show up for Site A.
        $other = $this->visitor($this->b, 'b1', true);
        $this->visit($this->b, $other, '2026-12-15 03:00:00', ['/secret-b', '/secret-b-2'], ['country' => 'JP']);
    }

    private function report(array $query = []): Report
    {
        return Report::fromRequest($this->a->fresh(), Request::create('/', 'GET', $query));
    }

    private function user(string $role, array $access = []): User
    {
        $user = User::factory()->create(['role' => $role]);
        foreach ($access as $websiteId => $siteRole) {
            DB::table('analytics_website_user')->insert(['website_id' => $websiteId, 'user_id' => $user->id, 'role' => $siteRole]);
        }

        return $user;
    }

    public function test_headline_figures_are_counted_from_the_recorded_visits(): void
    {
        $o = $this->report()->overview();

        $this->assertSame(5, $o['now']['views']);
        $this->assertSame(3, $o['now']['visits']);
        $this->assertSame(2, $o['now']['visitors']);
        $this->assertSame(2, $o['now']['new']);
        $this->assertSame(0, $o['now']['returning']);
        $this->assertEqualsWithDelta(200 / 3 * 1.0, $o['now']['bounce_rate'], 0.01); // 2 of 3 visits saw one page
        $this->assertEqualsWithDelta(5 / 3, $o['now']['pages_per_visit'], 0.001);
        $this->assertEqualsWithDelta(40.0, $o['now']['duration'], 0.001);             // (0 + 120 + 0) / 3

        $this->assertSame(1, $o['before']['visits']);
        $this->assertEqualsWithDelta(200.0, $o['change']['visits'], 0.001);
        $this->assertNull($o['change']['returning'], 'nothing to compare with');
    }

    public function test_a_period_with_no_visits_shows_nothing_rather_than_zeros_that_look_like_data(): void
    {
        $o = $this->report(['period' => 'custom', 'from' => '2025-01-01', 'to' => '2025-01-31'])->overview();

        $this->assertSame(0, $o['now']['visits']);
        $this->assertNull($o['now']['bounce_rate']);
        $this->assertNull($o['now']['duration']);
        $this->assertNull($o['change']['visits']);
    }

    public function test_breakdowns_pages_and_journeys(): void
    {
        $r = $this->report();

        $countries = $r->countries();
        $this->assertSame(['MY', 'SG'], $countries->pluck('key')->all());
        $this->assertSame('Malaysia', $countries[0]['label']);
        $this->assertStringEndsWith('analytics/flags/my.svg', $countries[0]['flag']);
        $this->assertEqualsWithDelta(66.67, $countries[0]['share'], 0.01);

        $pages = $r->pages();
        $this->assertSame(['/' => 2, '/packages' => 2, '/book' => 1], $pages->pluck('views', 'path')->all());
        $this->assertSame(40.0, $pages->firstWhere('path', '/')['engaged'], 'only measured views count towards time on page');
        $this->assertNull($pages->firstWhere('path', '/book')['engaged']);

        $this->assertSame([['from' => '/', 'to' => '/packages', 'moves' => 1], ['from' => '/packages', 'to' => '/book', 'moves' => 1]], $r->journeys()->all());

        $exits = $r->exitPages()->keyBy('path');
        $this->assertSame(1, $exits['/packages']['visits']);
        $this->assertEqualsWithDelta(50.0, $exits['/packages']['exit_rate'], 0.001); // left from 1 of its 2 views

        $this->assertSame(['facebook.com' => 'social', 'google.com' => 'organic'], $r->referrers()->pluck('type', 'key')->all());
        $this->assertSame('dec-promo', $r->campaigns()->sole()['campaign']);
        $this->assertSame([2, 0, 1, 0, 0, 0], array_column($r->depth(), 'value'));
        $this->assertEqualsWithDelta(50.0, $r->lastingIdShare(), 0.001);
    }

    public function test_nothing_from_another_website_is_ever_included(): void
    {
        $r = $this->report(['period' => '90d']);

        $this->assertNotContains('JP', $r->countries()->pluck('key')->all());
        $this->assertNotContains('/secret-b', $r->pages(100)->pluck('path')->all());
        $this->assertSame(0, $r->journeys()->where('from', '/secret-b')->count());
        $this->assertSame(4, $r->overview()['now']['visits']);
    }

    public function test_filters_narrow_every_figure_and_bad_values_are_ignored(): void
    {
        $sg = $this->report(['country' => 'SG']);
        $this->assertSame(['country' => 'SG'], $sg->filters);
        $this->assertSame(1, $sg->overview()['now']['visits']);
        $this->assertSame(['/packages'], $sg->pages()->pluck('path')->all());

        $this->assertSame(2, $this->report(['device' => 'desktop'])->overview()['now']['visits']);
        $this->assertSame([], $this->report(['country' => "MY' OR 1=1", 'device' => 'fridge', 'source' => 'x'])->filters);
    }

    public function test_the_trend_lines_up_both_periods_and_leaves_the_future_empty(): void
    {
        $t = $this->report()->trend();
        $this->assertSame('day', $t['unit']);
        $this->assertCount(30, $t['labels']);
        $this->assertSame('19 Nov', $t['labels'][0]);
        $this->assertSame(1, $t['visitors'][12]);           // 1 Dec
        $this->assertSame(1, $t['visitors'][29]);           // today
        $this->assertSame(3, array_sum($t['visits']));
        $this->assertSame(1, array_sum($t['previous_visitors']));
        $this->assertSame(1, $t['previous_visitors'][21]);  // 10 Nov sits under 10 Dec

        $today = $this->report(['period' => 'today'])->trend();
        $this->assertSame('hour', $today['unit']);
        $this->assertCount(24, $today['labels']);
        $this->assertSame(1, $today['visits'][10]);          // 10:00 local
        $this->assertNull($today['visits'][13], 'hours still to come are gaps, not zeros');
    }

    public function test_periods_and_their_comparison(): void
    {
        $req = fn (array $q) => Request::create('/', 'GET', $q);

        $today = Period::fromRequest($req(['period' => 'today']), 'Asia/Kuala_Lumpur');
        [$start, $end] = $today->previousUtc();
        $this->assertSame('2026-12-16 16:00:00', $start->format('Y-m-d H:i:s'));   // yesterday 00:00 local
        $this->assertSame('2026-12-17 04:00:00', $end->format('Y-m-d H:i:s'));     // yesterday 12:00 local: same time of day

        $custom = Period::fromRequest($req(['period' => 'custom', 'from' => '2026-12-10', 'to' => '2026-12-01']), 'Asia/Kuala_Lumpur');
        $this->assertSame('1 Dec – 10 Dec 2026', $custom->label());

        $bad = Period::fromRequest($req(['period' => 'custom', 'from' => '2026-02-31', 'to' => 'x']), 'Asia/Kuala_Lumpur');
        $this->assertSame(Period::DEFAULT, $bad->key);
        $this->assertSame('30d', Period::fromRequest($req(['period' => 'forever']), 'UTC')->key);
        $this->assertSame('month', Period::fromRequest($req(['period' => '12m']), 'UTC')->unit());
    }

    public function test_live_view_shows_only_current_visits_of_this_website(): void
    {
        $v = $this->visitor($this->a, 'live', false);
        $this->visit($this->a, $v, '2026-12-18 03:58:00', ['/now'], ['country' => 'AU', 'last_activity_at' => '2026-12-18 03:58:00']);
        $old = $this->visitor($this->a, 'gone', false);
        $this->visit($this->a, $old, '2026-12-18 03:40:00', ['/earlier'], ['last_activity_at' => '2026-12-18 03:40:00']);
        $b = $this->visitor($this->b, 'live-b', false);
        $this->visit($this->b, $b, '2026-12-18 03:59:00', ['/b-now'], ['last_activity_at' => '2026-12-18 03:59:00']);

        $user = $this->user('viewer', [$this->a->id => 'viewer']);
        $json = $this->actingAs($user)->getJson(route('admin.websites.live', $this->a))->assertOk()->json();

        $this->assertSame(1, $json['active']);
        $this->assertSame(['/now'], array_column($json['visits'], 'page'));
        $this->assertSame('Australia', $json['visits'][0]['country']);
        $this->assertCount(30, $json['minutes']);
        $this->assertSame(2, array_sum(array_column($json['minutes'], 'value'))); // /now and /earlier; not Site B's
    }

    public function test_every_tab_opens_for_someone_with_access(): void
    {
        $user = $this->user('viewer', [$this->a->id => 'viewer']);

        foreach (array_keys(\App\Analytics\Http\Admin\DashboardController::TABS) as $tab) {
            $this->actingAs($user)->get(route('admin.websites.analytics', ['website' => $this->a, 'tab' => $tab === 'overview' ? null : $tab]))
                ->assertOk()->assertSee('Site A')->assertDontSee('/secret-b');
        }

        $this->actingAs($user)->get(route('admin.websites.analytics', ['website' => $this->a, 'tab' => 'countries', 'country' => 'SG']))
            ->assertOk()->assertSee('Visitors from Singapore')->assertSee('Remove filter Country: Singapore', false);
        $this->actingAs($user)->get(route('admin.websites.analytics', ['website' => $this->a, 'tab' => 'pages']))
            ->assertSee('/packages')->assertSee('Title of /book');
        $this->actingAs($user)->get('/admin/websites/'.$this->a->id.'/analytics/settings')->assertNotFound();
    }

    public function test_nobody_sees_a_website_they_have_no_access_to(): void
    {
        $viewerOfA = $this->user('viewer', [$this->a->id => 'viewer']);
        $this->actingAs($viewerOfA)->get(route('admin.websites.analytics', $this->b))->assertForbidden();
        $this->actingAs($viewerOfA)->get(route('admin.websites.analytics', ['website' => $this->b, 'tab' => 'pages']))->assertForbidden();
        $this->actingAs($viewerOfA)->getJson(route('admin.websites.live', $this->b))->assertForbidden();

        // The website switcher offers only websites the person may see.
        $this->actingAs($viewerOfA)->get(route('admin.websites.analytics', $this->a))->assertDontSee('Site B');
        $both = $this->user('admin', [$this->a->id => 'admin', $this->b->id => 'viewer']);
        $this->actingAs($both)->get(route('admin.websites.analytics', $this->a))->assertSee('Site B');

        $staff = $this->user('staff', [$this->a->id => 'viewer']);
        $this->actingAs($staff)->get(route('admin.websites.analytics', $this->a))->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->get(route('admin.websites.analytics', $this->a))->assertRedirect(route('login'));
    }
}
