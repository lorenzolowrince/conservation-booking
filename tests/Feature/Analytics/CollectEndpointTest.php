<?php

namespace Tests\Feature\Analytics;

use App\Analytics\Models\Event;
use App\Analytics\Models\PageView;
use App\Analytics\Models\Session;
use App\Analytics\Models\Visitor;
use App\Analytics\Models\Website;
use App\Analytics\Tracking\GeoLookup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CollectEndpointTest extends TestCase
{
    use RefreshDatabase;

    private const CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    private const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1';

    private Website $site;

    protected function setUp(): void
    {
        parent::setUp();

        // Country lookup without the real database file.
        $this->app->instance(GeoLookup::class, new class('') extends GeoLookup
        {
            public function lookup(?string $ip): ?array
            {
                return $ip === '203.0.113.9' ? ['country' => 'MY', 'continent' => 'AS'] : null;
            }
        });

        $this->site = $this->website('example.org');
    }

    private function website(string $domain, array $attributes = []): Website
    {
        return Website::create(array_merge([
            'organisation_id' => DB::table('analytics_organisations')->insertGetId(['name' => 'Org '.$domain, 'slug' => 'org-'.$domain]),
            'name' => $domain,
            'url' => 'https://'.$domain,
            'tracking_id' => Website::generateTrackingId(),
            'allowed_domains' => [$domain, 'www.'.$domain],
        ], $attributes));
    }

    private function hit(array $body, array $server = [], ?Website $site = null): TestResponse
    {
        $body = array_merge(['s' => ($site ?? $this->site)->tracking_id, 'k' => 'pv', 'u' => 'https://example.org/'], $body);

        return $this->call('POST', '/a/event', [], [], [], array_merge([
            'CONTENT_TYPE' => 'text/plain',
            'HTTP_USER_AGENT' => self::CHROME,
            'HTTP_ORIGIN' => 'https://example.org',
            'REMOTE_ADDR' => '203.0.113.9',
        ], $server), json_encode($body));
    }

    public function test_a_page_view_records_a_visit_without_storing_the_ip_address(): void
    {
        $this->hit(['u' => 'https://example.org/areas/danum?utm_source=google&utm_medium=cpc&email=a@b.com', 't' => 'Danum Valley', 'p' => 'abc12345'])
            ->assertStatus(202)->assertJson(['ok' => true, 'result' => 'ok']);

        $session = Session::sole();
        $this->assertSame($this->site->id, $session->website_id);
        $this->assertSame('/areas/danum', $session->landing_path);
        $this->assertSame('MY', $session->country);
        $this->assertSame('AS', $session->continent);
        $this->assertSame('desktop', $session->device);
        $this->assertSame('Chrome', $session->browser);
        $this->assertSame('Windows', $session->os);
        $this->assertSame('paid', $session->source_type);
        $this->assertSame('google', $session->utm_source);
        $this->assertTrue($session->is_new);
        $this->assertTrue($session->is_bounce);

        $view = PageView::sole();
        $this->assertSame('/areas/danum', $view->path, 'Query strings are never stored');
        $this->assertSame('Danum Valley', $view->title);

        foreach (['analytics_visitors', 'analytics_sessions', 'analytics_page_views'] as $table) {
            $this->assertStringNotContainsString('203.0.113.9', json_encode(DB::table($table)->get()), $table);
        }
        $this->assertStringNotContainsString('a@b.com', json_encode(DB::table('analytics_page_views')->get()));
        $this->assertNotNull($this->site->fresh()->last_event_at);
    }

    public function test_page_views_within_30_minutes_are_one_visit_and_a_gap_starts_another(): void
    {
        $this->hit(['u' => 'https://example.org/', 'v' => str_repeat('a', 24)]);
        $this->travel(10)->minutes();
        $this->hit(['u' => 'https://example.org/packages', 'r' => 'https://example.org/', 'v' => str_repeat('a', 24)]);

        $session = Session::sole();
        $this->assertSame(2, $session->page_views);
        $this->assertFalse($session->is_bounce);
        $this->assertSame('/packages', $session->exit_path);
        $this->assertSame(600, $session->duration_seconds);

        $this->travel(31)->minutes();
        $this->hit(['u' => 'https://example.org/contact', 'v' => str_repeat('a', 24)]);

        $this->assertSame(2, Session::count());
        $this->assertSame(1, Visitor::count());
        $this->assertSame(2, Visitor::sole()->sessions_count);
        $this->assertFalse(Session::latest('id')->first()->is_new, 'A consented visitor coming back is a returning visitor');
    }

    public function test_without_consent_the_visitor_id_changes_every_day(): void
    {
        $this->hit([]);
        $this->travel(1)->days();
        $this->hit([]);

        $this->assertSame(2, Visitor::count());
        $this->assertFalse(Visitor::first()->is_persistent);
    }

    public function test_giving_consent_mid_visit_keeps_the_same_visit(): void
    {
        $this->hit(['u' => 'https://example.org/']);
        $this->travel(2)->minutes();
        $this->hit(['u' => 'https://example.org/areas', 'v' => str_repeat('b', 24)]);

        $this->assertSame(1, Visitor::count());
        $this->assertTrue(Visitor::sole()->is_persistent);
        $session = Session::sole();
        $this->assertSame(2, $session->page_views);
        $this->assertTrue($session->is_new);
    }

    public function test_each_website_only_receives_its_own_data(): void
    {
        $other = $this->website('other.test');

        $this->hit([]);
        $this->hit(['u' => 'https://other.test/'], ['HTTP_ORIGIN' => 'https://other.test'], $other);

        $this->assertSame(1, Session::where('website_id', $this->site->id)->count());
        $this->assertSame(1, Session::where('website_id', $other->id)->count());

        // Site B's tracking ID cannot be used from site A's pages.
        $this->hit(['u' => 'https://example.org/'], [], $other)->assertStatus(403)->assertJson(['result' => 'domain_not_allowed']);
        $this->assertSame(1, Session::where('website_id', $other->id)->count());
    }

    public function test_hits_from_domains_that_are_not_allowed_are_refused(): void
    {
        $this->hit(['u' => 'https://evil.test/'])->assertStatus(403);
        $this->hit([], ['HTTP_ORIGIN' => 'https://evil.test'])->assertStatus(403);
        $this->assertSame(0, Session::count());

        $this->site->update(['allowed_domains' => ['*.example.org']]);
        $this->hit(['u' => 'https://shop.example.org/'], ['HTTP_ORIGIN' => 'https://shop.example.org'])->assertStatus(202);
    }

    public function test_unknown_inactive_and_archived_websites_receive_nothing(): void
    {
        $this->hit(['s' => 'TRK-ZZZZZZZZZZZZ'])->assertStatus(404);
        $this->hit(['s' => 'not-an-id'])->assertStatus(422);

        $this->site->update(['is_active' => false]);
        $this->hit([])->assertStatus(404);

        $this->site->update(['is_active' => true, 'archived_at' => now()]);
        $this->hit([])->assertStatus(404);

        $this->assertSame(0, Session::count());
    }

    public function test_bots_and_automated_browsers_are_filtered_out_and_counted(): void
    {
        $this->hit([], ['HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'])
            ->assertStatus(202)->assertJson(['result' => 'filtered']);
        $this->hit(['wd' => 1])->assertStatus(202)->assertJson(['result' => 'filtered']);
        $this->hit([], ['HTTP_USER_AGENT' => ''])->assertJson(['result' => 'filtered']);

        $this->assertSame(0, Session::count());
        $this->assertSame(3, (int) DB::table('analytics_daily_filtered')->where('website_id', $this->site->id)->value('hits'));
    }

    public function test_custom_events_are_stored_without_personal_details(): void
    {
        $this->hit(['p' => 'page0001']);
        $this->hit(['k' => 'ev', 'n' => 'booking_submitted', 'p' => 'page0001', 'd' => [
            'category' => 'package',
            'guests' => 3,
            'email' => 'guest@example.com',
            'note' => 'call me on +60 12-345 6789',
            'arrival' => '2026-12-28',
            'customer_name' => 'Ali',
        ]])->assertStatus(202);

        $event = Event::sole();
        $this->assertSame('booking_submitted', $event->name);
        $this->assertSame(['category' => 'package', 'guests' => 3, 'arrival' => '2026-12-28'], $event->properties);
        $this->assertFalse(Session::sole()->is_bounce);

        $this->hit(['k' => 'ev', 'n' => '<script>'])->assertStatus(422)->assertJson(['result' => 'invalid_event_name']);
    }

    public function test_engagement_time_is_added_to_the_page_view(): void
    {
        $this->hit(['p' => 'page0001']);
        $this->travel(2)->minutes();
        $this->hit(['k' => 'en', 'p' => 'page0001', 'e' => 95])->assertStatus(202);
        $this->hit(['k' => 'en', 'p' => 'page0001', 'e' => 40])->assertStatus(202);

        $this->assertSame(95, PageView::sole()->engaged_seconds, 'Only ever goes up');
        $this->assertSame(120, Session::sole()->duration_seconds);
    }

    public function test_traffic_sources_are_classified(): void
    {
        $this->hit(['r' => 'https://www.google.com/'], ['REMOTE_ADDR' => '198.51.100.1']);
        $this->hit(['r' => 'https://l.facebook.com/'], ['REMOTE_ADDR' => '198.51.100.2']);
        $this->hit(['r' => 'https://www.tripadvisor.com/x'], ['REMOTE_ADDR' => '198.51.100.3']);
        $this->hit(['r' => 'https://www.example.org/'], ['REMOTE_ADDR' => '198.51.100.4']);
        $this->hit(['u' => 'https://example.org/?utm_medium=email'], ['REMOTE_ADDR' => '198.51.100.5']);

        $this->assertSame(
            ['organic', 'social', 'referral', 'direct', 'email'],
            Session::orderBy('id')->pluck('source_type')->all(),
        );
        $this->assertSame('tripadvisor.com', Session::where('source_type', 'referral')->value('referrer_domain'));
    }

    public function test_device_categories_include_ipads_that_report_as_macs(): void
    {
        $this->hit([], ['HTTP_USER_AGENT' => self::IPHONE, 'REMOTE_ADDR' => '198.51.100.1']);
        $this->hit(['m' => 1], ['HTTP_USER_AGENT' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Safari/605.1.15', 'REMOTE_ADDR' => '198.51.100.2']);

        $this->assertSame(['mobile', 'tablet'], Session::orderBy('id')->pluck('device')->all());
    }

    public function test_bad_requests_are_refused(): void
    {
        $this->call('POST', '/a/event', [], [], [], ['CONTENT_TYPE' => 'text/plain'], 'not json')->assertStatus(422);
        $this->hit(['t' => str_repeat('x', 9000)])->assertStatus(413);
        $this->hit(['u' => 'javascript:alert(1)'])->assertStatus(422);
    }

    public function test_requests_are_rate_limited_per_ip_address(): void
    {
        config(['analytics.rate_limit.per_ip' => 2]);

        $this->hit([])->assertStatus(202);
        $this->hit([])->assertStatus(202);
        $this->hit([])->assertStatus(429);
    }

    public function test_switching_analytics_off_stops_collection_and_the_script(): void
    {
        config(['analytics.enabled' => false]);

        $this->hit([])->assertStatus(503);
        $this->get('/')->assertDontSee('/a/script.js');
    }

    public function test_this_site_includes_the_script_and_notice_for_visitors_but_not_for_staff(): void
    {
        Website::query()->update(['is_own_site' => false]);
        $this->site->update(['is_own_site' => true]);

        $this->get('/')->assertOk()
            ->assertSee('/a/script.js', false)
            ->assertSee('data-site-id="'.$this->site->tracking_id.'"', false)
            ->assertSee('Visitor statistics');

        $this->get(route('privacy'))->assertSee('Website visitor statistics')->assertSee('IP data by DB-IP');

        $staff = User::factory()->create(['role' => 'staff']);
        $this->actingAs($staff)->get('/')->assertOk()->assertDontSee('/a/script.js', false);
    }

    public function test_the_tracking_script_is_served_and_this_site_is_registered(): void
    {
        $this->assertFileExists(public_path('a/script.js'));
        $this->assertStringContainsString("VERSION = '".config('analytics.script_version')."'", file_get_contents(public_path('a/script.js')));
        $this->assertMatchesRegularExpression('/^TRK-[A-HJ-NP-Z2-9]{12}$/', Website::where('is_own_site', true)->value('tracking_id'));
    }
}
