<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Stored times are UTC; screens show Malaysia time (UTC+8). */
class MalaysiaTimeDisplayTest extends TestCase
{
    use RefreshDatabase;

    public function test_to_malaysia_converts_without_changing_the_original(): void
    {
        $utc = Carbon::parse('2026-12-22 17:30:00', 'UTC');

        $this->assertSame('23 Dec 2026 01:30', $utc->toMalaysia()->format('d M Y H:i'));
        $this->assertSame('UTC', $utc->getTimezone()->getName());
    }

    public function test_audit_log_shows_malaysia_time_and_filters_by_malaysian_day(): void
    {
        Carbon::setTestNow('2026-12-22 17:30:00'); // 1:30 am on 23 Dec in Malaysia
        $super = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($super);
        ActivityLog::record(ActivityLog::ACTION_RECORD_UPDATED, null, 'Late night change');
        Carbon::setTestNow();

        $this->get(route('admin.activity-log.index'))
            ->assertOk()->assertSee('23 Dec 2026 01:30')->assertSee('(Malaysia time)')
            ->assertSee('All times are Malaysia time (UTC+8).');

        $this->get(route('admin.activity-log.index', ['from' => '2026-12-23', 'to' => '2026-12-23']))->assertSee('Late night change');
        $this->get(route('admin.activity-log.index', ['from' => '2026-12-22', 'to' => '2026-12-22']))->assertDontSee('Late night change');
    }
}
