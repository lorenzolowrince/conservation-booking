<?php

namespace Tests\Feature;

use App\Models\AccommodationType;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\Payment;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Checkpoint 4: the management dashboard, area dashboards, reports and
 * exports show each role only what it is allowed to see.
 * Area A is assigned to the test users, area B is not.
 */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private ConservationArea $areaA;
    private ConservationArea $areaB;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-01 10:00:00');

        $this->areaA = ConservationArea::factory()->create(['code' => 'AAA', 'name' => 'Alpha Area', 'short_name' => 'Alpha']);
        $this->areaB = ConservationArea::factory()->create(['code' => 'BBB', 'name' => 'Beta Area', 'short_name' => 'Beta']);
        $accA = AccommodationType::factory()->create(['conservation_area_id' => $this->areaA->id, 'name' => 'Alpha Chalet', 'total_units' => 2, 'capacity' => 2, 'is_active' => true]);
        $accB = AccommodationType::factory()->create(['conservation_area_id' => $this->areaB->id, 'name' => 'Beta Chalet', 'total_units' => 2, 'capacity' => 2, 'is_active' => true]);

        $a = Booking::factory()->create(['conservation_area_id' => $this->areaA->id, 'accommodation_type_id' => $accA->id, 'package_id' => null,
            'contact_name' => 'Guest Alpha', 'status' => 'confirmed', 'total_amount' => 1111, 'check_in_date' => '2026-06-10', 'check_out_date' => '2026-06-12']);
        Booking::factory()->create(['conservation_area_id' => $this->areaB->id, 'accommodation_type_id' => $accB->id, 'package_id' => null,
            'contact_name' => 'Guest Beta', 'status' => 'confirmed', 'total_amount' => 2222, 'check_in_date' => '2026-06-10', 'check_out_date' => '2026-06-12']);
        Payment::create(['booking_id' => $a->id, 'conservation_area_id' => $this->areaA->id, 'type' => 'payment', 'amount' => 500, 'method' => 'cash', 'paid_on' => '2026-05-20']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function userIn(string $role): User
    {
        $user = User::factory()->create(['role' => $role]);
        $user->areas()->attach($this->areaA->id);

        return $user;
    }

    public function test_super_admin_sees_every_area_and_all_money(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin']))->get(route('admin.dashboard', ['period' => '2026']))
            ->assertOk()->assertSee('Alpha Area')->assertSee('Beta Area')
            ->assertSee('RM 3,333')->assertSee('RM 500')->assertSee('RM 2,833')
            ->assertSee('Guest Alpha')->assertSee('Guest Beta');
    }

    public function test_admin_sees_only_assigned_areas_and_their_money(): void
    {
        $this->actingAs($this->userIn('admin'))->get(route('admin.dashboard', ['period' => '2026']))
            ->assertOk()->assertSee('Alpha Area')->assertDontSee('Beta Area')
            ->assertSee('RM 1,111')->assertSee('RM 611')
            ->assertDontSee('2,222')->assertDontSee('3,333')->assertDontSee('Guest Beta');
    }

    public function test_viewer_sees_counts_but_no_money(): void
    {
        $this->actingAs($this->userIn('viewer'))->get(route('admin.dashboard', ['period' => '2026']))
            ->assertOk()->assertSee('Alpha Area')->assertDontSee('Beta Area')
            ->assertSee('Financial figures are not part of your access')
            ->assertDontSee('Booking value')->assertDontSee('1,111')->assertDontSee('RM 500');
    }

    public function test_filtering_to_an_unassigned_area_is_refused(): void
    {
        foreach (['admin', 'viewer'] as $role) {
            $user = $this->userIn($role);
            $this->actingAs($user)->get(route('admin.dashboard', ['area' => $this->areaB->id]))->assertForbidden();
            $this->actingAs($user)->get(route('admin.reports.index', ['area' => $this->areaB->id]))->assertForbidden();
            $this->actingAs($user)->get(route('admin.areas.dashboard', $this->areaB))->assertForbidden();
        }
        $this->actingAs($this->userIn('admin'))->get(route('admin.reports.export', ['area' => $this->areaB->id]))->assertForbidden();
    }

    public function test_area_dashboard_shows_the_area_and_money_only_with_finance(): void
    {
        $this->actingAs($this->userIn('admin'))->get(route('admin.areas.dashboard', $this->areaA))
            ->assertOk()->assertSee('Alpha Area')->assertSee('Alpha Chalet')->assertSee('Booking value')->assertSee('RM 1,111')
            ->assertDontSee('Beta Chalet');

        $this->actingAs($this->userIn('viewer'))->get(route('admin.areas.dashboard', $this->areaA))
            ->assertOk()->assertSee('Alpha Chalet')->assertDontSee('Booking value')->assertDontSee('1,111');

        $this->actingAs($this->userIn('staff'))->get(route('admin.areas.dashboard', $this->areaA))->assertOk()->assertDontSee('1,111');
    }

    public function test_exports_respect_scope_and_permission(): void
    {
        $admin = $this->userIn('admin');

        $csv = $this->actingAs($admin)->get(route('admin.reports.export', ['period' => '2026']))->assertOk();
        $this->assertStringContainsString('text/csv', $csv->headers->get('Content-Type'));
        $body = $csv->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? $csv->streamedContent() : $csv->getContent();
        $this->assertStringContainsString('Alpha', $body);
        $this->assertStringNotContainsString('Beta', $body);
        $this->assertStringNotContainsString('2222', $body);

        $this->actingAs($admin)->get(route('admin.reports.export', ['period' => '2026', 'format' => 'xlsx']))->assertOk()
            ->assertHeader('content-disposition');
        $pdf = $this->actingAs($admin)->get(route('admin.reports.export', ['period' => '2026', 'format' => 'pdf']))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        // Viewers may read reports but not export them.
        $this->actingAs($this->userIn('viewer'))->get(route('admin.reports.export'))->assertForbidden();
        $this->assertSame(3, ActivityLog::where('action', ActivityLog::ACTION_RECORD_CREATED)->where('user_id', $admin->id)->count());
    }

    public function test_viewer_report_has_no_money(): void
    {
        $this->actingAs($this->userIn('viewer'))->get(route('admin.reports.index', ['period' => '2026']))
            ->assertOk()->assertSee('Alpha')->assertDontSee('1,111')->assertDontSee('Booking value');
    }

    public function test_panel_users_land_on_the_dashboard_after_sign_in(): void
    {
        // One area: straight to its workspace (docs/area-workspace.md).
        $viewer = $this->userIn('viewer');
        $this->actingAs($viewer)->get('/dashboard')->assertRedirect(route('admin.areas.dashboard', $viewer->areas()->first()));
        $super = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $this->actingAs($super)->get('/dashboard')->assertRedirect(route('admin.dashboard'));
        $this->actingAs(User::factory()->create(['role' => 'user']))->get('/dashboard')->assertRedirect();
        $this->actingAs(User::factory()->create(['role' => 'user']))->get('/dashboard')->assertRedirectContains('my-bookings');
    }

    public function test_payment_management_lists_only_the_users_areas(): void
    {
        $b = Booking::where('conservation_area_id', $this->areaB->id)->first();
        Payment::create(['booking_id' => $b->id, 'conservation_area_id' => $this->areaB->id, 'type' => 'payment', 'amount' => 777, 'method' => 'cash', 'paid_on' => '2026-05-21']);

        $this->actingAs($this->userIn('admin'))->get(route('admin.payments.index'))->assertOk()
            ->assertSee('RM 500.00')->assertDontSee('RM 777.00')->assertSee('RM 611.00') // balance due on Alpha
            ->assertDontSee('Guest Beta');
        $this->actingAs($this->userIn('admin'))->get(route('admin.payments.index', ['area' => $this->areaB->id]))->assertForbidden();
    }

    public function test_rooms_overview_lists_only_the_users_areas(): void
    {
        $this->actingAs($this->userIn('staff'))->get(route('admin.rooms.overview'))->assertOk()
            ->assertSee('Alpha Chalet')->assertDontSee('Beta Chalet');
    }

    public function test_super_admin_can_change_role_permissions_and_it_is_audited(): void
    {
        $super = User::factory()->create(['role' => 'super_admin']);
        $viewer = Role::where('key', 'viewer')->first();
        $keys = $viewer->permissions()->pluck('key')->all();

        // Give viewers finance in the form; leave the other roles as they are.
        $form = Role::with('permissions')->where('admin_panel', true)->where('key', '!=', 'super_admin')->get()
            ->mapWithKeys(fn ($r) => [$r->key => $r->permissions->pluck('key')->all()])->all();
        $form['viewer'] = [...$keys, 'finance.view'];

        $this->actingAs($super)->put(route('admin.access-matrix.update'), ['perm' => $form])->assertRedirect();
        $this->assertContains('finance.view', $viewer->permissions()->pluck('key')->all());
        $this->assertSame(1, ActivityLog::where('action', ActivityLog::ACTION_ROLE_PERMISSIONS_CHANGED)->count());

        // A viewer now sees money (from the next request).
        $this->actingAs($this->userIn('viewer'))->get(route('admin.dashboard', ['period' => '2026']))->assertSee('RM 1,111');

        // Nobody but a Super Admin may change roles, even with users.edit.
        $admin = $this->userIn('admin');
        $this->actingAs($admin)->put(route('admin.access-matrix.update'), ['perm' => []])->assertForbidden();
    }

    public function test_area_access_assignment_is_saved_audited_and_never_your_own(): void
    {
        $super = User::factory()->create(['role' => 'super_admin']);
        $staff = $this->userIn('staff');

        $this->actingAs($super)->get(route('admin.area-access'))->assertOk()->assertSee($staff->email);
        $this->actingAs($super)->put(route('admin.area-access.update'), [
            'rows' => [$staff->id => 1, $super->id => 1],
            'areas' => [$staff->id => [$this->areaB->id]],
            'all' => [$staff->id => 0, $super->id => 0],
        ])->assertRedirect();

        $this->assertSame([$this->areaB->id], $staff->areas()->pluck('conservation_areas.id')->all());
        $this->assertSame(1, ActivityLog::where('action', ActivityLog::ACTION_USER_AREAS_CHANGED)->count());

        // Takes effect at once: area A is gone, area B is in.
        $this->actingAs($staff)->get(route('admin.areas.dashboard', $this->areaA))->assertForbidden();
        $this->actingAs($staff)->get(route('admin.areas.dashboard', $this->areaB))->assertOk();

        // Staff cannot use the page at all.
        $this->actingAs($staff)->put(route('admin.area-access.update'), ['rows' => [$staff->id => 1], 'all' => [$staff->id => 1]])->assertForbidden();
    }
}
