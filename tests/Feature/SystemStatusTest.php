<?php

namespace Tests\Feature;

use App\Mail\SystemUpdateFailedMail;
use App\Models\AccommodationType;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\SystemUpdate;
use App\Models\User;
use App\Services\SystemStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * System update / maintenance status: recorded by the deploy script through
 * `system:update`, controlled by super admins, enforced on the server.
 */
class SystemStatusTest extends TestCase
{
    use RefreshDatabase;

    private const NOTICE = 'Our booking and reservation system is currently undergoing scheduled updates and maintenance. Some services may be temporarily unavailable. Please wait while we complete the update. We appreciate your patience and understanding.';

    protected function setUp(): void
    {
        parent::setUp();
        config(['booking.accommodation_only' => true]); // these tests book rooms directly (switched off by default)
        Carbon::setTestNow('2026-06-01 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function bookingPayload(ConservationArea $area, AccommodationType $acc): array
    {
        return [
            'conservation_area_id' => $area->id,
            'accommodation_type_id' => $acc->id,
            'booking_type' => 'accommodation_only',
            'contact_name' => 'Jane Tan',
            'contact_email' => 'jane@example.com',
            'contact_phone' => '+60123456789',
            'contact_nationality' => 'Malaysian',
            'check_in_date' => '2026-07-10',
            'check_out_date' => '2026-07-12',
            'num_adults' => 2,
            'num_children' => 0,
            'channel' => 'phone',
        ];
    }

    private function fixtures(): array
    {
        $area = ConservationArea::factory()->create();
        $acc = AccommodationType::factory()->create(['conservation_area_id' => $area->id, 'total_units' => 5, 'capacity' => 2]);

        return [$area, $acc];
    }

    private function freshStatus(): SystemStatus
    {
        $this->app->forgetScopedInstances();

        return app(SystemStatus::class);
    }

    public function test_normal_operation(): void
    {
        $this->getJson('/system-status')
            ->assertOk()
            ->assertExactJson(['state' => 'normal', 'blocked' => false, 'title' => null, 'message' => null, 'estimate' => null])
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private');

        $this->get(route('booking.create'))->assertOk();
    }

    public function test_update_start_pauses_public_booking_with_the_notice(): void
    {
        [$area, $acc] = $this->fixtures();

        $this->artisan('system:update', ['action' => 'start', '--note' => 'Deploying abc1234'])->assertSuccessful();

        $this->getJson('/system-status')->assertJson([
            'state' => 'update_in_progress', 'blocked' => true, 'title' => 'SYSTEM UPDATE IN PROGRESS', 'message' => self::NOTICE,
        ]);

        // The booking page shows the notice with a loading indicator.
        $this->get(route('booking.create'))
            ->assertStatus(503)
            ->assertSee('SYSTEM UPDATE IN PROGRESS')
            ->assertSee(self::NOTICE)
            ->assertSee('role="progressbar"', false);

        // Other public pages stay up and carry the banner.
        $this->get(route('home'))->assertOk()->assertSee('SYSTEM UPDATE IN PROGRESS');

        // A direct submission is refused too, and nothing is written.
        $this->post(route('booking.store'), $this->bookingPayload($area, $acc))->assertStatus(503);
        $this->getJson(route('booking.quote', ['conservation_area_id' => $area->id]))->assertStatus(503)->assertJson(['blocked' => true]);
        $this->getJson(route('booking.availability'))->assertStatus(503);
        $this->assertSame(0, Booking::count());

        $this->assertDatabaseHas('activity_logs', ['action' => ActivityLog::ACTION_SYSTEM_UPDATE_STARTED]);
    }

    public function test_admin_booking_changes_are_paused_during_an_update(): void
    {
        [$area, $acc] = $this->fixtures();
        $booking = Booking::factory()->create(['conservation_area_id' => $area->id, 'status' => 'pending']);
        $admin = User::factory()->create(['role' => 'admin', 'all_areas' => true]);
        app(SystemStatus::class)->startDeployment('Deploy script');

        $this->actingAs($admin)->post(route('admin.bookings.store'), $this->bookingPayload($area, $acc))
            ->assertRedirect()->assertSessionHas('error');
        $this->actingAs($admin)->patch(route('admin.bookings.status', $booking), ['status' => 'confirmed'])->assertSessionHas('error');
        $this->actingAs($admin)->postJson(route('admin.bookings.check'), [])->assertStatus(503);

        $this->assertSame(1, Booking::count());
        $this->assertSame('pending', $booking->fresh()->status);

        // Admins can still read, and see the status.
        $this->actingAs($admin)->get(route('admin.bookings.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.system-status.index'))->assertOk()->assertSee('System Update in Progress');
    }

    public function test_successful_update_restores_normal_operation_automatically(): void
    {
        [$area, $acc] = $this->fixtures();
        $this->artisan('system:update', ['action' => 'start'])->assertSuccessful();
        $this->artisan('system:update', ['action' => 'finish', '--note' => 'Deployed abc1234'])->assertSuccessful();

        $this->getJson('/system-status')->assertJson(['state' => 'normal', 'blocked' => false]);
        $this->post(route('booking.store'), $this->bookingPayload($area, $acc))->assertRedirect();
        $this->assertSame(1, Booking::count());

        $update = SystemUpdate::sole();
        $this->assertSame('completed', $update->status);
        $this->assertSame('Deployed abc1234', $update->outcome);
        $this->assertNotNull($update->finished_at);
    }

    public function test_failed_update_stays_safe_notifies_admins_and_needs_verification(): void
    {
        Mail::fake();
        [$area, $acc] = $this->fixtures();
        $super = User::factory()->create(['role' => 'super_admin']);
        $admin = User::factory()->create(['role' => 'admin', 'all_areas' => true]);
        $staff = User::factory()->create(['role' => 'staff', 'all_areas' => true]);

        $this->artisan('system:update', ['action' => 'start'])->assertSuccessful();
        $this->artisan('system:update', ['action' => 'fail', '--note' => 'Failed during: migrate'])->assertSuccessful();

        // Public sees a general maintenance message, no technical detail.
        $this->getJson('/system-status')->assertJson(['state' => 'failed', 'blocked' => true, 'title' => 'SYSTEM MAINTENANCE']);
        $this->get(route('booking.create'))->assertStatus(503)->assertSee('SYSTEM MAINTENANCE')->assertDontSee('migrate');
        $this->post(route('booking.store'), $this->bookingPayload($area, $acc))->assertStatus(503);

        Mail::assertSent(SystemUpdateFailedMail::class, fn ($m) => $m->hasTo($super->email) && $m->hasTo($admin->email) && ! $m->hasTo($staff->email)
            && $m->hasFrom(config('mail.from.address'), 'Borneo Refugia Adventure'));

        // Only a super admin can restore, after confirming.
        $this->actingAs($admin)->post(route('admin.system-status.restore'), ['note' => 'x', 'confirm' => 1])->assertForbidden();
        $this->actingAs($super)->post(route('admin.system-status.restore'), ['note' => 'Fixed'])->assertSessionHasErrors('confirm');
        $this->assertSame(SystemStatus::FAILED, $this->freshStatus()->state());

        $this->actingAs($super)->post(route('admin.system-status.restore'), ['note' => 'Re-ran the migration by hand', 'confirm' => 1])
            ->assertSessionHas('success');

        $this->assertSame(SystemStatus::NORMAL, $this->freshStatus()->state());
        $update = SystemUpdate::sole();
        $this->assertSame($super->id, $update->resolved_by_id);
        $this->assertDatabaseHas('activity_logs', ['action' => ActivityLog::ACTION_SYSTEM_RESTORED, 'user_id' => $super->id]);
    }

    public function test_a_later_successful_update_resolves_an_earlier_failure(): void
    {
        Mail::fake();
        $status = app(SystemStatus::class);
        $status->startDeployment('Deploy script');
        $status->failDeployment('Failed during: composer');

        $this->artisan('system:update', ['action' => 'start'])->assertSuccessful();
        $this->artisan('system:update', ['action' => 'finish'])->assertSuccessful();

        $this->assertSame(SystemStatus::NORMAL, $this->freshStatus()->state());
        $this->assertNotNull(SystemUpdate::where('status', 'failed')->sole()->resolved_at);
    }

    public function test_a_stuck_update_is_closed_when_a_new_one_starts(): void
    {
        $status = app(SystemStatus::class);
        $status->startDeployment('Deploy script');
        $status->startDeployment('Deploy script');

        $this->assertSame(1, SystemUpdate::where('status', 'in_progress')->count());
        $this->assertStringContainsString('Interrupted', SystemUpdate::where('status', 'failed')->sole()->outcome);
    }

    public function test_super_admin_maintenance_mode_pauses_public_booking_but_not_staff(): void
    {
        [$area, $acc] = $this->fixtures();
        $super = User::factory()->create(['role' => 'super_admin']);
        $staff = User::factory()->create(['role' => 'staff', 'all_areas' => true]);

        $this->actingAs($super)->post(route('admin.system-status.maintenance.start'), ['reason' => 'Hosting provider work'])
            ->assertSessionHas('success');
        auth()->logout();

        $this->getJson('/system-status')->assertJson(['state' => 'maintenance', 'blocked' => true]);
        $this->post(route('booking.store'), $this->bookingPayload($area, $acc))->assertStatus(503);

        // Staff can still take a phone booking.
        $this->actingAs($staff)->post(route('admin.bookings.store'), $this->bookingPayload($area, $acc))->assertRedirect();
        $this->assertSame('admin', Booking::sole()->source);

        $update = SystemUpdate::sole();
        $this->assertSame($super->id, $update->started_by_id);
        $this->assertSame('Hosting provider work', $update->reason);

        $this->actingAs($super)->delete(route('admin.system-status.maintenance.end'), ['note' => 'Done'])->assertSessionHas('success');
        $this->assertSame(SystemStatus::NORMAL, $this->freshStatus()->state());
        $this->assertSame($super->id, $update->fresh()->finished_by_id);
        $this->assertDatabaseHas('activity_logs', ['action' => ActivityLog::ACTION_SYSTEM_MAINTENANCE_ENDED, 'user_id' => $super->id]);
    }

    public function test_only_super_admins_control_maintenance(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'all_areas' => true]);
        $staff = User::factory()->create(['role' => 'staff', 'all_areas' => true]);
        $customer = User::factory()->create(['role' => 'user']);

        $this->actingAs($admin)->post(route('admin.system-status.maintenance.start'), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($staff)->post(route('admin.system-status.maintenance.start'), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($staff)->get(route('admin.system-status.index'))->assertForbidden();
        $this->actingAs($customer)->post(route('admin.system-status.maintenance.start'), ['reason' => 'x'])->assertForbidden();
        auth()->logout();
        $this->post(route('admin.system-status.maintenance.start'), ['reason' => 'x'])->assertRedirect(route('login'));

        $this->assertSame(0, SystemUpdate::count());

        // Admins can see the page, without the controls.
        $this->actingAs($admin)->get(route('admin.system-status.index'))->assertOk()->assertDontSee('Start maintenance');
    }

    public function test_health_command_and_status_command(): void
    {
        $this->artisan('system:update', ['action' => 'health'])->expectsOutputToContain('[ok] Database')->assertSuccessful();
        $this->artisan('system:update', ['action' => 'status'])->expectsOutput('Normal Operation')->assertSuccessful();
    }

    public function test_prerendered_page_works_without_data(): void
    {
        // What `artisan down --render=system.maintenance` stores.
        $html = view('system.maintenance')->render();

        $this->assertStringContainsString('SYSTEM UPDATE IN PROGRESS', $html);
        $this->assertStringContainsString(self::NOTICE, $html);
        $this->assertStringContainsString("fetch('/system-status'", $html);
        $this->assertStringNotContainsString('/build/', $html, 'no compiled assets');
    }

    public function test_full_site_down_serves_the_notice(): void
    {
        $this->artisan('down', ['--render' => 'system.maintenance', '--retry' => 15])->assertSuccessful();

        try {
            $this->get('/')->assertStatus(503)->assertSee('SYSTEM UPDATE IN PROGRESS');
        } finally {
            $this->artisan('up');
        }
    }
}
