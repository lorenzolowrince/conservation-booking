<?php

namespace Tests\Feature;

use App\Mail\VisitsMonthlyReportMail;
use App\Models\AppSetting;
use App\Models\SitePageView;
use App\Models\SiteVisit;
use App\Models\User;
use App\Services\Visits\GeoLookup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Website Visits, phase 4: country, retention clean-up and the monthly
 * email (docs/website-visits.md).
 */
class WebsiteVisitsPhase4Test extends TestCase
{
    use RefreshDatabase;

    private const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-10 04:00:00');

        // A stand-in for the DB-IP database: one address per country.
        $this->app->instance(GeoLookup::class, new class('') extends GeoLookup {
            public function country(?string $ip): ?string
            {
                return ['203.0.113.7' => 'MY', '198.51.100.9' => 'DE'][$ip] ?? null;
            }

            public function available(): bool
            {
                return true;
            }
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function hit(string $ip): void
    {
        $this->call('POST', '/v', [], [], [], [
            'CONTENT_TYPE' => 'text/plain', 'HTTP_USER_AGENT' => self::UA, 'REMOTE_ADDR' => $ip, 'HTTP_ORIGIN' => 'http://localhost',
        ], json_encode(['k' => 'pv', 'u' => 'http://localhost/', 'r' => '', 'p' => 'abcdefgh1234']))->assertStatus(202);
    }

    private function visit(string $at, array $attrs = []): SiteVisit
    {
        $visit = SiteVisit::create($attrs + [
            'visitor_hash' => hash('sha256', uniqid('', true)), 'started_at' => $at, 'last_activity_at' => $at,
            'entry_path' => '/', 'exit_path' => '/', 'pageviews' => 1, 'duration_seconds' => 0, 'is_bounce' => true,
            'channel' => 'direct', 'device' => 'desktop', 'browser' => 'Chrome', 'os' => 'Windows',
        ]);
        SitePageView::create(['visit_id' => $visit->id, 'path' => '/', 'viewed_at' => $at]);

        return $visit;
    }

    public function test_country_is_kept_but_not_the_ip(): void
    {
        $this->hit('203.0.113.7');
        $this->hit('198.51.100.9');
        $this->hit('192.0.2.1'); // not in the database

        $this->assertSame(['DE', 'MY', null], SiteVisit::orderBy('country')->pluck('country')->sortBy(fn ($c) => $c ?? 'ZZ')->values()->all());
        $this->assertStringNotContainsString('203.0.113.7', json_encode(SiteVisit::all()));
    }

    public function test_countries_on_the_page_and_as_a_filter(): void
    {
        $this->visit('2026-06-09 02:00:00', ['country' => 'MY']);
        $this->visit('2026-06-09 03:00:00', ['country' => 'MY']);
        $this->visit('2026-06-09 04:00:00', ['country' => 'DE']);
        $this->visit('2026-06-09 05:00:00');
        $admin = User::factory()->create(['role' => 'admin', 'all_areas' => true]);

        $this->actingAs($admin)->get(route('admin.visits.index', ['period' => '7d']))
            ->assertOk()->assertSee('Countries')->assertSee('Malaysia')->assertSee('Germany')->assertSee('IP Geolocation by DB-IP');

        $this->actingAs($admin)->get(route('admin.visits.index', ['period' => '7d', 'country' => 'DE']))
            ->assertOk()->assertSee('Country:')->assertSeeInOrder(['Visits', '1']);
        $this->actingAs($admin)->get(route('admin.visits.index', ['period' => '7d', 'country' => 'unknown']))
            ->assertOk()->assertSee('Country:');
        $this->actingAs($admin)->get(route('admin.visits.index', ['country' => 'xx<script>']))
            ->assertOk()->assertDontSee('Showing only:');
    }

    public function test_prune_deletes_old_data_and_old_salts_only(): void
    {
        $old = $this->visit('2024-05-01 00:00:00');
        $kept = $this->visit('2024-06-11 00:00:00');
        DB::table('site_salts')->insert([['date' => '2026-06-09', 'salt' => 'a'], ['date' => '2026-06-10', 'salt' => 'b']]);

        $this->artisan('visits:prune')->assertSuccessful();

        $this->assertNull(SiteVisit::find($old->id));
        $this->assertSame(0, SitePageView::where('visit_id', $old->id)->count());
        $this->assertNotNull(SiteVisit::find($kept->id));
        $this->assertSame(['2026-06-10'], DB::table('site_salts')->pluck('date')->map(fn ($d) => substr($d, 0, 10))->all());
    }

    public function test_super_admin_chooses_monthly_email_recipients(): void
    {
        $super = User::factory()->create(['role' => 'super_admin']);
        $admin = User::factory()->create(['role' => 'admin', 'all_areas' => true]);
        $staff = User::factory()->create(['role' => 'staff', 'all_areas' => true]);

        $this->actingAs($super)->get(route('admin.visits.index'))->assertOk()->assertSee('Monthly email')->assertSee($admin->name)->assertDontSee($staff->name);
        $this->actingAs($super)->put(route('admin.visits.monthly-report'), ['recipients' => [$admin->id, $staff->id]])->assertSessionHas('success');
        $this->assertSame([$admin->id], AppSetting::get('visits.monthly_report')['recipients'], 'people who cannot see Website Visits are not added');

        $this->actingAs($admin)->get(route('admin.visits.index'))->assertOk()->assertDontSee('Save recipients');
        $this->actingAs($admin)->put(route('admin.visits.monthly-report'), ['recipients' => []])->assertForbidden();
    }

    public function test_monthly_email_is_sent_to_the_chosen_people(): void
    {
        Mail::fake();
        $this->visit('2026-05-15 02:00:00', ['country' => 'MY']);
        $admin = User::factory()->create(['role' => 'admin', 'all_areas' => true]);
        $staff = User::factory()->create(['role' => 'staff', 'all_areas' => true]);
        AppSetting::put('visits.monthly_report', ['recipients' => [$admin->id, $staff->id]]);

        $this->artisan('visits:monthly-report')->assertSuccessful();

        Mail::assertSent(VisitsMonthlyReportMail::class, 1);
        Mail::assertSent(VisitsMonthlyReportMail::class, fn ($m) => $m->hasTo($admin->email)
            && $m->hasFrom(config('mail.from.address'), 'Borneo Refugia Adventure')
            && $m->period === 'May 2026'
            && $m->overview['now']['visitors'] === 1
            && str_contains($m->render(), 'Malaysia'));
    }

    public function test_no_email_without_recipients(): void
    {
        Mail::fake();

        $this->artisan('visits:monthly-report')->assertSuccessful();

        Mail::assertNothingSent();
    }
}
