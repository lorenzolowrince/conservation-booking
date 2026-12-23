<?php

namespace Tests\Feature;

use App\Models\SitePageView;
use App\Models\SiteVisit;
use App\Models\User;
use App\Services\Visits\SourceClassifier;
use App\Services\Visits\UserAgent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Website Visits, phase 1: cookieless collection (docs/website-visits.md).
 */
class WebsiteVisitsTest extends TestCase
{
    use RefreshDatabase;

    private const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';
    private const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-01 02:00:00'); // 10:00 in Malaysia
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function hit(array $data, string $ua = self::UA, string $ip = '203.0.113.7', array $headers = [])
    {
        return $this->call('POST', '/v', [], [], [], $headers + [
            'CONTENT_TYPE' => 'text/plain',
            'HTTP_USER_AGENT' => $ua,
            'REMOTE_ADDR' => $ip,
            'HTTP_ORIGIN' => 'http://localhost',
        ], json_encode($data));
    }

    private function pv(string $path = '/', string $ref = '', string $id = 'abcdefgh1234'): array
    {
        return ['k' => 'pv', 'u' => 'http://localhost' . $path, 'r' => $ref, 'p' => $id];
    }

    public function test_page_view_starts_a_visit_without_storing_ip_or_user_agent(): void
    {
        $this->hit($this->pv('/destinations/danum-valley?utm_source=newsletter&utm_medium=email&email=jane@example.com', 'https://mail.example.com/'))
            ->assertStatus(202)->assertJson(['ok' => true]);

        $visit = SiteVisit::sole();
        $this->assertSame('/destinations/danum-valley', $visit->entry_path);
        $this->assertSame('email', $visit->channel);
        $this->assertSame('newsletter', $visit->utm_source);
        $this->assertSame(['desktop', 'Chrome', 'Windows'], [$visit->device, $visit->browser, $visit->os]);
        $this->assertSame(1, $visit->pageviews);
        $this->assertTrue($visit->is_bounce);
        $this->assertSame('/destinations/danum-valley', SitePageView::sole()->path);

        // Nothing identifying is kept anywhere.
        $dump = json_encode([SiteVisit::all()->toArray(), SitePageView::all()->toArray()]);
        $this->assertStringNotContainsString('203.0.113.7', $dump);
        $this->assertStringNotContainsString('Mozilla', $dump);
        $this->assertStringNotContainsString('jane@example.com', $dump);
    }

    public function test_no_cookies_are_set_or_needed(): void
    {
        $response = $this->hit($this->pv());

        $response->assertStatus(202);
        $this->assertSame([], $response->headers->getCookies());
    }

    public function test_pages_in_one_visit_and_a_new_visit_after_30_minutes(): void
    {
        $this->hit($this->pv('/', 'https://www.google.com/'));
        Carbon::setTestNow(now()->addMinutes(5));
        $this->hit($this->pv('/destinations', 'http://localhost/', 'page00000002'));

        $visit = SiteVisit::sole();
        $this->assertSame(2, $visit->pageviews);
        $this->assertFalse($visit->is_bounce);
        $this->assertSame('organic', $visit->channel);
        $this->assertSame('google.com', $visit->referrer_domain);
        $this->assertSame('/destinations', $visit->exit_path);
        $this->assertSame(300, $visit->duration_seconds);

        Carbon::setTestNow(now()->addMinutes(31));
        $this->hit($this->pv('/about', '', 'page00000003'));
        $this->assertSame(2, SiteVisit::count());
        $this->assertSame(1, SiteVisit::distinct()->count('visitor_hash'), 'same visitor on the same day');
    }

    public function test_different_people_are_different_visitors(): void
    {
        $this->hit($this->pv());
        $this->hit($this->pv(), self::IPHONE, '198.51.100.9');

        $this->assertSame(2, SiteVisit::distinct()->count('visitor_hash'));
        $this->assertSame('mobile', SiteVisit::latest('id')->first()->device);
    }

    public function test_the_salt_changes_daily_and_old_salts_are_deleted(): void
    {
        $this->hit($this->pv());
        $first = SiteVisit::sole()->visitor_hash;
        $this->assertSame(['2026-06-01'], DB::table('site_salts')->pluck('date')->map(fn ($d) => substr($d, 0, 10))->all());

        // Next Malaysian day (16:00 UTC is midnight in Malaysia).
        Carbon::setTestNow('2026-06-01 16:30:00');
        $this->hit($this->pv());

        $this->assertNotSame($first, SiteVisit::latest('id')->first()->visitor_hash, 'cannot be linked across days');
        $this->assertSame(['2026-06-02'], DB::table('site_salts')->pluck('date')->map(fn ($d) => substr($d, 0, 10))->all());
    }

    public function test_time_on_page_is_recorded(): void
    {
        $this->hit($this->pv('/', '', 'page00000001'));
        Carbon::setTestNow(now()->addSeconds(45));
        $this->hit(['k' => 'en', 'u' => 'http://localhost/', 'p' => 'page00000001', 'e' => 42])->assertStatus(202);
        $this->hit(['k' => 'en', 'u' => 'http://localhost/', 'p' => 'page00000001', 'e' => 9999]); // capped

        $this->assertSame(1800, SitePageView::sole()->engaged_seconds);
        $this->assertSame(45, SiteVisit::sole()->duration_seconds);
    }

    public function test_bots_and_automated_browsers_are_not_counted(): void
    {
        $this->hit($this->pv(), 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)')->assertStatus(202);
        $this->hit($this->pv(), 'curl/8.4.0')->assertStatus(202);
        $this->hit($this->pv() + ['wd' => 1])->assertStatus(202);

        $this->assertSame(0, SiteVisit::count());
    }

    public function test_other_sites_and_bad_requests_are_refused(): void
    {
        $this->hit(['k' => 'pv', 'u' => 'https://evil.example/', 'r' => ''])->assertStatus(403);
        $this->hit($this->pv(), headers: ['HTTP_ORIGIN' => 'https://evil.example'])->assertStatus(403);
        $this->hit(['k' => 'xx', 'u' => 'http://localhost/'])->assertStatus(422);
        $this->call('POST', '/v', [], [], [], ['CONTENT_TYPE' => 'text/plain', 'HTTP_USER_AGENT' => self::UA], 'not json')->assertStatus(422);
        $this->call('POST', '/v', [], [], [], ['CONTENT_TYPE' => 'text/plain', 'HTTP_USER_AGENT' => self::UA], str_repeat('x', 5000))->assertStatus(413);

        $this->assertSame(0, SiteVisit::count());
    }

    public function test_admin_and_account_pages_are_not_counted(): void
    {
        $this->hit($this->pv('/admin/bookings'));
        $this->hit($this->pv('/login'));
        $this->hit($this->pv('/profile'));

        $this->assertSame(0, SiteVisit::count());
    }

    public function test_booking_references_are_not_kept_in_paths(): void
    {
        $this->hit($this->pv('/booking/confirmation/DVCA20261214707ECE'));

        $this->assertSame('/booking/confirmation', SitePageView::sole()->path);
        $this->assertSame('/booking/confirmation', SiteVisit::sole()->entry_path);
    }

    public function test_rate_limited_per_address(): void
    {
        for ($i = 0; $i < 120; $i++) {
            $this->hit($this->pv());
        }
        $this->hit($this->pv())->assertStatus(429);
    }

    public function test_switched_off(): void
    {
        config(['visits.enabled' => false]);

        $this->hit($this->pv())->assertStatus(503);
        $this->get('/')->assertDontSee('/v.js', false);
    }

    public function test_script_loads_for_visitors_and_guests_but_not_staff(): void
    {
        $this->get('/')->assertSee('/v.js', false);
        $this->actingAs(User::factory()->create(['role' => 'user']))->get('/')->assertSee('/v.js', false);
        $this->actingAs(User::factory()->create(['role' => 'staff', 'all_areas' => true]))->get('/')->assertDontSee('/v.js', false);
    }

    public function test_privacy_notice_explains_it(): void
    {
        $this->get(route('privacy'))->assertOk()->assertSee('Website visit statistics and cookies')->assertSee('We do not store your IP address');
    }

    public function test_source_classifier_and_user_agent(): void
    {
        $this->assertSame(['social', 'facebook.com'], SourceClassifier::classify('l.facebook.com', []));
        $this->assertSame(['paid', null], SourceClassifier::classify(null, ['gclid' => 'x']));
        $this->assertSame(['direct', null], SourceClassifier::classify(null, []));
        $this->assertSame('tablet', UserAgent::parse('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 Version/18.1 Safari/605.1.15', true)->device);
    }
}
