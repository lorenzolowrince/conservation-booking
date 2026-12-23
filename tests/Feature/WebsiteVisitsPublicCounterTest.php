<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\SiteVisit;
use App\Models\User;
use App\Services\Visits\PublicCounter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** The visitor total in the public footer (docs/website-visits.md). */
class WebsiteVisitsPublicCounterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-23 04:00:00');
    }

    private function visit(string $hash, string $at): void
    {
        SiteVisit::create([
            'visitor_hash' => hash('sha256', $hash), 'started_at' => $at, 'last_activity_at' => $at,
            'entry_path' => '/', 'exit_path' => '/', 'pageviews' => 1, 'duration_seconds' => 0, 'is_bounce' => true,
            'channel' => 'direct', 'device' => 'desktop', 'browser' => 'Chrome', 'os' => 'Windows',
        ]);
    }

    public function test_footer_shows_total_visitors_since_counting_started(): void
    {
        $this->visit('a', '2026-12-22 03:00:00');
        $this->visit('a', '2026-12-22 05:00:00'); // same visitor, second visit: counted once
        $this->visit('b', '2026-12-23 02:00:00');

        $this->get('/')->assertOk()->assertSee('visitors since December 2026');
        $this->assertSame(2, PublicCounter::figures()['total']);
    }

    public function test_nothing_shown_before_anyone_is_counted(): void
    {
        $this->get('/')->assertOk()->assertDontSee('since December 2026');
    }

    public function test_super_admin_can_hide_and_show_the_counter(): void
    {
        $this->visit('a', '2026-12-22 03:00:00');
        $super = User::factory()->create(['role' => 'super_admin']);

        $this->actingAs($super)->put(route('admin.visits.public-counter'), ['enabled' => 0])->assertRedirect();
        $this->assertFalse(AppSetting::get(PublicCounter::SETTING)['enabled']);
        auth()->logout();
        $this->get('/')->assertDontSee('visitor since');

        $this->actingAs($super)->put(route('admin.visits.public-counter'), ['enabled' => 1])->assertRedirect();
        auth()->logout();
        $this->get('/')->assertSee('1</span> visitor since December 2026', false);
    }

    public function test_admin_without_settings_permission_cannot_change_it(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'all_areas' => true]);
        $this->actingAs($admin)->put(route('admin.visits.public-counter'), ['enabled' => 0])->assertForbidden();
        $this->assertTrue(PublicCounter::enabled());
    }
}
