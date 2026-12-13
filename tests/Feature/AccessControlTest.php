<?php

namespace Tests\Feature;

use App\Models\AccommodationType;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\Package;
use App\Models\Permission;
use App\Models\PermissionOverride;
use App\Models\User;
use App\Services\AccessControl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Checkpoint 2: server-side authorization by role, area, module and action.
 * Area A is assigned to the test users, area B is not.
 */
class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    private ConservationArea $areaA;
    private ConservationArea $areaB;
    private AccommodationType $accA;
    private AccommodationType $accB;
    private Package $pkgA;
    private Package $pkgB;
    private Booking $bookingA;
    private Booking $bookingB;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-01 10:00:00');

        $this->areaA = ConservationArea::factory()->create(['code' => 'AAA', 'name' => 'Alpha Area', 'short_name' => 'Alpha']);
        $this->areaB = ConservationArea::factory()->create(['code' => 'BBB', 'name' => 'Beta Area', 'short_name' => 'Beta']);
        $this->accA = AccommodationType::factory()->create(['conservation_area_id' => $this->areaA->id, 'name' => 'Alpha Chalet', 'total_units' => 3, 'capacity' => 2, 'is_active' => true]);
        $this->accB = AccommodationType::factory()->create(['conservation_area_id' => $this->areaB->id, 'name' => 'Beta Chalet', 'total_units' => 3, 'capacity' => 2, 'is_active' => true]);
        $this->pkgA = Package::factory()->create(['conservation_area_id' => $this->areaA->id, 'name' => 'Alpha Trek']);
        $this->pkgB = Package::factory()->create(['conservation_area_id' => $this->areaB->id, 'name' => 'Beta Trek']);
        $this->bookingA = Booking::factory()->create(['conservation_area_id' => $this->areaA->id, 'accommodation_type_id' => $this->accA->id, 'package_id' => null,
            'contact_name' => 'Guest Alpha', 'status' => 'pending', 'total_amount' => 1111]);
        $this->bookingB = Booking::factory()->create(['conservation_area_id' => $this->areaB->id, 'accommodation_type_id' => $this->accB->id, 'package_id' => null,
            'contact_name' => 'Guest Beta', 'status' => 'pending', 'total_amount' => 2222]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** A user of this role assigned to area A only. */
    private function userIn(string $role, ?ConservationArea $area = null): User
    {
        $user = User::factory()->create(['role' => $role]);
        $user->areas()->attach(($area ?? $this->areaA)->id);

        return $user;
    }

    private function superAdmin(): User
    {
        return User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    }

    private function override(User $user, string $permission, bool $allowed, ?ConservationArea $area = null): void
    {
        PermissionOverride::create([
            'user_id' => $user->id,
            'permission_id' => Permission::where('key', $permission)->value('id'),
            'conservation_area_id' => $area?->id,
            'allowed' => $allowed,
        ]);
        app(AccessControl::class)->flush();
    }

    private function bookingPayload(array $overrides = []): array
    {
        return array_merge([
            'conservation_area_id' => $this->areaA->id,
            'accommodation_type_id' => $this->accA->id,
            'booking_type' => 'accommodation_only',
            'contact_name' => 'New Guest',
            'contact_email' => 'new@example.com',
            'contact_phone' => '+60123456789',
            'contact_nationality' => 'Malaysian',
            'check_in_date' => '2026-07-10',
            'check_out_date' => '2026-07-12',
            'num_adults' => 2,
            'num_children' => 0,
        ], $overrides);
    }

    // ---- the matrix: role x assigned / unassigned area x module ----------

    /**
     * [role, route name, record ('A' assigned, 'B' not), expected status]
     */
    public static function matrix(): array
    {
        $rows = [];
        $pages = [
            // route => [super_admin, admin, staff, viewer] for area A
            'admin.bookings.show' => ['booking', [200, 200, 200, 200]],
            'admin.bookings.reschedule.edit' => ['booking', [200, 200, 200, 403]],
            'admin.areas.show' => ['area', [200, 200, 200, 200]],
            'admin.areas.edit' => ['area', [200, 200, 403, 403]],
            'admin.packages.edit' => ['package', [200, 200, 403, 403]],
            'admin.accommodation-types.edit' => ['acc', [200, 200, 403, 403]],
            'admin.rooms.index' => ['acc', [200, 200, 200, 200]],
            'admin.areas.dashboard' => ['area', [200, 200, 200, 200]],
        ];
        $roles = ['super_admin', 'admin', 'staff', 'viewer'];
        foreach ($pages as $route => [$param, $expect]) {
            foreach ($roles as $i => $role) {
                $rows["$role $route area A"] = [$role, $route, $param, 'A', $expect[$i]];
                // Area B is never assigned: only the Super Admin gets in.
                $rows["$role $route area B"] = [$role, $route, $param, 'B', $role === 'super_admin' ? 200 : 403];
            }
        }

        $lists = [
            // route => [super_admin, admin, staff, viewer, customer]
            'admin.dashboard' => [200, 200, 200, 200, 403],
            'admin.bookings.index' => [200, 200, 200, 200, 403],
            'admin.bookings.create' => [200, 200, 200, 403, 403],
            'admin.availability-calendar' => [200, 200, 200, 200, 403],
            'admin.reports.index' => [200, 200, 403, 200, 403],
            'admin.reports.export' => [200, 200, 403, 403, 403],
            'admin.activity-log.index' => [200, 200, 403, 403, 403],
            'admin.areas.create' => [200, 403, 403, 403, 403],
            'admin.packages.create' => [200, 200, 403, 403, 403],
            'admin.activities.index' => [200, 200, 200, 200, 403],
            'admin.activities.create' => [200, 200, 403, 403, 403],
            'admin.rates.cards.index' => [200, 200, 403, 403, 403],
            'admin.rates.quotations.index' => [200, 200, 200, 200, 403],
            'admin.users.index' => [200, 403, 403, 403, 403],
            'admin.access-matrix' => [200, 403, 403, 403, 403],
            'admin.area-access' => [200, 403, 403, 403, 403],
            'admin.rooms.overview' => [200, 200, 200, 200, 403],
            'admin.payments.index' => [200, 200, 403, 403, 403],
            'admin.enquiries.index' => [200, 200, 200, 200, 403],
            'admin.backup.index' => [200, 200, 403, 403, 403],
            'admin.system-status.index' => [200, 200, 403, 403, 403],
        ];
        foreach ($lists as $route => $expect) {
            foreach (['super_admin', 'admin', 'staff', 'viewer', 'user'] as $i => $role) {
                $rows["$role $route"] = [$role, $route, null, null, $expect[$i]];
            }
        }

        return $rows;
    }

    #[DataProvider('matrix')]
    public function test_access_matrix(string $role, string $route, ?string $param, ?string $which, int $status): void
    {
        $user = $role === 'super_admin' ? $this->superAdmin() : $this->userIn($role);
        $records = [
            'booking' => ['A' => $this->bookingA, 'B' => $this->bookingB],
            'area' => ['A' => $this->areaA, 'B' => $this->areaB],
            'package' => ['A' => $this->pkgA, 'B' => $this->pkgB],
            'acc' => ['A' => $this->accA, 'B' => $this->accB],
        ];

        $url = $param ? route($route, $records[$param][$which]) : route($route);

        $this->actingAs($user)->get($url)->assertStatus($status);
    }

    // ---- lists only show assigned areas --------------------------------

    public function test_lists_only_show_the_users_areas(): void
    {
        foreach (['admin', 'staff', 'viewer'] as $role) {
            $user = $this->userIn($role);

            $this->actingAs($user)->get(route('admin.bookings.index'))
                ->assertOk()->assertSee('Guest Alpha')->assertDontSee('Guest Beta');
            $this->actingAs($user)->get(route('admin.packages.index'))
                ->assertOk()->assertSee('Alpha Trek')->assertDontSee('Beta Trek');
            $this->actingAs($user)->get(route('admin.accommodation-types.index'))
                ->assertOk()->assertSee('Alpha Chalet')->assertDontSee('Beta Chalet');
            $this->actingAs($user)->get(route('admin.areas.index'))
                ->assertOk()->assertSee('Alpha')->assertDontSee('Beta Area');
            $this->actingAs($user)->get(route('admin.availability-calendar'))
                ->assertOk()->assertSee('Alpha Chalet')->assertDontSee('Beta Chalet');
        }

        $this->actingAs($this->superAdmin())->get(route('admin.bookings.index'))
            ->assertSee('Guest Alpha')->assertSee('Guest Beta');
    }

    public function test_user_with_no_areas_sees_no_area_data(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        // The panel opens, but nothing from any area is shown or reachable.
        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()->assertDontSee('Guest Alpha')->assertDontSee('Guest Beta');
        $this->actingAs($admin)->get(route('admin.bookings.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.bookings.show', $this->bookingA))->assertForbidden();
    }

    public function test_all_areas_includes_areas_added_later(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'all_areas' => true]);
        $newArea = ConservationArea::factory()->create();
        $booking = Booking::factory()->create(['conservation_area_id' => $newArea->id]);

        $this->actingAs($admin)->get(route('admin.bookings.show', $booking))->assertOk();
    }

    // ---- tampering ------------------------------------------------------

    public function test_changing_the_id_in_the_url_is_refused(): void
    {
        $staff = $this->userIn('staff');
        $before = $this->bookingB->contact_name;

        $this->actingAs($staff)->patch(route('admin.bookings.details', $this->bookingB), [
            'contact_name' => 'Hacked', 'contact_email' => 'x@example.com', 'contact_phone' => '1', 'contact_nationality' => 'X',
        ])->assertForbidden();
        $this->actingAs($staff)->post(route('admin.bookings.note', $this->bookingB), ['admin_notes' => 'x'])->assertForbidden();
        $this->actingAs($staff)->patch(route('admin.bookings.reschedule', $this->bookingB), [])->assertForbidden();

        $admin = $this->userIn('admin');
        $this->actingAs($admin)->patch(route('admin.bookings.status', $this->bookingB), ['status' => 'cancelled', 'reason' => 'x'])->assertForbidden();
        $this->actingAs($admin)->post(route('admin.bookings.payments.store', $this->bookingB), ['type' => 'payment', 'amount' => 10, 'method' => 'cash', 'paid_on' => '2026-06-01'])->assertForbidden();
        $this->actingAs($admin)->put(route('admin.bookings.rooms', $this->bookingB), ['rooms' => []])->assertForbidden();
        $this->actingAs($admin)->patch(route('admin.areas.update', $this->areaB), ['name' => 'X', 'short_name' => 'X', 'description' => 'x'])->assertForbidden();
        $this->actingAs($admin)->delete(route('admin.packages.destroy', $this->pkgB))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.areas.cover.update', $this->areaB))->assertForbidden();

        $this->assertSame($before, $this->bookingB->fresh()->contact_name);
        $this->assertSame('pending', $this->bookingB->fresh()->status);
        $this->assertNotNull(Package::find($this->pkgB->id));
    }

    public function test_changing_the_area_in_the_form_is_refused(): void
    {
        $admin = $this->userIn('admin');

        // Another area's id in the form.
        $this->actingAs($admin)->post(route('admin.bookings.store'), $this->bookingPayload([
            'conservation_area_id' => $this->areaB->id, 'accommodation_type_id' => $this->accB->id,
        ]))->assertForbidden();
        $this->actingAs($admin)->postJson(route('admin.bookings.check'), $this->bookingPayload([
            'conservation_area_id' => $this->areaB->id, 'accommodation_type_id' => $this->accB->id,
        ]))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.packages.store'), [
            'conservation_area_id' => $this->areaB->id, 'name' => 'Sneaky', 'description' => 'x', 'duration_days' => 1,
            'min_pax' => 1, 'price_per_person' => 10,
        ])->assertForbidden();

        // Own area, but another area's accommodation.
        $this->actingAs($admin)->post(route('admin.bookings.store'), $this->bookingPayload([
            'accommodation_type_id' => $this->accB->id,
        ]))->assertSessionHasErrors('accommodation_type_id');

        // Blocking another area's accommodation.
        $this->actingAs($admin)->post(route('admin.blocked-dates.store'), [
            'target' => 'accommodation', 'accommodation_type_id' => $this->accB->id,
            'start_date' => '2026-07-01', 'end_date' => '2026-07-02', 'reason' => 'x',
        ])->assertForbidden();

        // Moving own accommodation into another area.
        $this->actingAs($admin)->put(route('admin.accommodation-types.update', $this->accA), [
            'conservation_area_id' => $this->areaB->id, 'name' => 'Moved', 'type' => 'chalet', 'description' => 'x',
            'capacity' => 2, 'total_units' => 1, 'price_per_night' => 100,
        ])->assertForbidden();

        $this->assertSame(2, Booking::count());
        $this->assertSame(0, Package::where('name', 'Sneaky')->count());
        $this->assertSame($this->areaA->id, $this->accA->fresh()->conservation_area_id);
    }

    public function test_booking_cannot_be_assigned_to_someone_without_the_area(): void
    {
        $admin = $this->userIn('admin');
        $outsider = $this->userIn('staff', $this->areaB);
        $insider = $this->userIn('staff');

        $this->actingAs($admin)->patch(route('admin.bookings.assign', $this->bookingA), ['assigned_to' => $outsider->id])
            ->assertSessionHasErrors('assigned_to');
        $this->assertNull($this->bookingA->fresh()->assigned_to);

        $this->actingAs($admin)->patch(route('admin.bookings.assign', $this->bookingA), ['assigned_to' => $insider->id])
            ->assertSessionHasNoErrors();
        $this->assertSame($insider->id, $this->bookingA->fresh()->assigned_to);
    }

    public function test_import_rows_for_other_areas_are_refused(): void
    {
        $staff = $this->userIn('staff');
        $csv = "booking_ref,conservation_area,package,accommodation_type,contact_name,contact_email,contact_phone,contact_nationality,booking_type,check_in_date,check_out_date,num_adults,num_children,subtotal,tax,total_amount,status,payment_status,payment_method,special_requests\n"
            . ",BBB,,Beta Chalet,Imported,i@example.com,1,Malaysian,accommodation_only,2026-08-01,2026-08-02,1,0,10,0,10,completed,paid,,\n";
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('import.csv', $csv);

        $this->actingAs($staff)->post(route('admin.bookings.import'), ['file' => $file])
            ->assertSessionHas('import_result', fn ($r) => $r['imported'] === 0 && str_contains($r['errors'][0] ?? '', 'do not have access'));
        $this->assertSame(0, Booking::where('contact_name', 'Imported')->count());
    }

    // ---- viewer is read only -------------------------------------------

    public function test_viewer_cannot_change_anything(): void
    {
        $viewer = $this->userIn('viewer');

        $this->actingAs($viewer)->get(route('admin.bookings.show', $this->bookingA))->assertOk()
            ->assertDontSee('Save details')->assertDontSee('Save Note')->assertDontSee('Reschedule');
        $this->actingAs($viewer)->post(route('admin.bookings.store'), $this->bookingPayload())->assertForbidden();
        $this->actingAs($viewer)->patch(route('admin.bookings.details', $this->bookingA), [
            'contact_name' => 'X', 'contact_email' => 'x@example.com', 'contact_phone' => '1', 'contact_nationality' => 'X',
        ])->assertForbidden();
        $this->actingAs($viewer)->post(route('admin.bookings.note', $this->bookingA), ['admin_notes' => 'x'])->assertForbidden();
        $this->actingAs($viewer)->patch(route('admin.bookings.status', $this->bookingA), ['status' => 'confirmed'])->assertForbidden();
        $this->actingAs($viewer)->patch(route('admin.areas.update', $this->areaA), ['name' => 'X'])->assertForbidden();
        $this->actingAs($viewer)->delete(route('admin.packages.destroy', $this->pkgA))->assertForbidden();
        $this->actingAs($viewer)->put(route('admin.rates.charges.update'), [])->assertForbidden();

        $this->assertSame('Guest Alpha', $this->bookingA->fresh()->contact_name);
        $this->assertSame('pending', $this->bookingA->fresh()->status);
    }

    // ---- finance --------------------------------------------------------

    public function test_revenue_is_shown_only_with_the_finance_permission(): void
    {
        $this->bookingA->update(['payment_status' => 'paid']);
        $this->bookingB->update(['payment_status' => 'paid']);

        // No money at all for Staff and Viewers: no totals, no booking amounts.
        foreach (['staff', 'viewer'] as $role) {
            $this->actingAs($this->userIn($role))->get(route('admin.dashboard'))->assertOk()
                ->assertDontSee('Booking value')->assertDontSee('RM 1,111')->assertSee('Financial figures are not part of your access');
        }

        // Admin: money of area A only.
        $admin = $this->userIn('admin');
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Booking value')->assertSee('RM 1,111')
            ->assertDontSee('RM 2,222')->assertDontSee('RM 3,333');

        // Taking finance away from one admin hides it at once.
        $this->override($admin, 'finance.view', false);
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertDontSee('Booking value')->assertDontSee('RM 1,111');

        // Payment changes need payments.edit.
        $this->actingAs($this->userIn('staff'))->post(route('admin.bookings.payments.store', $this->bookingA), ['type' => 'refund', 'amount' => 10, 'method' => 'cash', 'paid_on' => '2026-06-01'])->assertForbidden();
        $this->assertSame(0, \App\Models\Payment::count());
        $this->assertSame('paid', $this->bookingA->fresh()->payment_status);
    }

    // ---- per-user overrides -----------------------------------------------

    public function test_overrides_allow_or_deny_one_permission_in_one_area(): void
    {
        $staff = $this->userIn('staff');
        $staff->areas()->attach($this->areaB->id);
        app(AccessControl::class)->flush();

        // Grant status changes in area A only.
        $this->override($staff, 'bookings.approve', true, $this->areaA);
        $this->actingAs($staff)->patch(route('admin.bookings.status', $this->bookingA), ['status' => 'confirmed'])->assertSessionHasNoErrors();
        $this->assertSame('confirmed', $this->bookingA->fresh()->status);
        $this->actingAs($staff)->patch(route('admin.bookings.status', $this->bookingB), ['status' => 'confirmed'])->assertForbidden();

        // Deny viewing area B bookings.
        $this->override($staff, 'bookings.view', false, $this->areaB);
        $this->actingAs($staff)->get(route('admin.bookings.show', $this->bookingB))->assertForbidden();
        $this->actingAs($staff)->get(route('admin.bookings.show', $this->bookingA))->assertOk();
    }

    // ---- self-escalation ------------------------------------------------

    public function test_users_cannot_raise_their_own_access(): void
    {
        $admin = $this->userIn('admin');

        // No users permission at all by default.
        $this->actingAs($admin)->put(route('admin.users.update', $admin), [
            'name' => $admin->name, 'email' => $admin->email, 'role' => 'super_admin', 'all_areas' => 1,
        ])->assertForbidden();

        // Given user management, they still cannot change their own access...
        $this->override($admin, 'users.view', true);
        $this->override($admin, 'users.edit', true);
        $this->actingAs($admin)->put(route('admin.users.update', $admin), [
            'name' => 'Renamed', 'email' => $admin->email, 'role' => 'super_admin', 'all_areas' => 1,
            'areas' => [$this->areaA->id, $this->areaB->id], 'overrides' => ['*' => ['settings.edit' => 'allow']],
        ])->assertRedirect();
        $admin->refresh();
        $this->assertSame('Renamed', $admin->name, 'profile fields are saved');
        $this->assertSame('admin', $admin->role);
        $this->assertFalse($admin->all_areas);
        $this->assertSame([$this->areaA->id], $admin->areas()->pluck('conservation_areas.id')->all());
        $this->assertFalse($admin->permissionOverrides()->whereHas('permission', fn ($q) => $q->where('key', 'settings.edit'))->exists());

        // ...cannot make anyone a Super Admin, and cannot touch a Super Admin.
        $other = $this->userIn('staff');
        $this->actingAs($admin)->put(route('admin.users.update', $other), [
            'name' => $other->name, 'email' => $other->email, 'role' => 'super_admin',
        ])->assertForbidden();
        $this->assertSame('staff', $other->fresh()->role);

        $super = $this->superAdmin();
        $this->actingAs($admin)->get(route('admin.users.edit', $super))->assertForbidden();
        $this->actingAs($admin)->patch(route('admin.users.toggle-active', $super))->assertForbidden();
        $this->assertTrue($super->fresh()->is_active);
    }

    // ---- revocation and deactivation --------------------------------------

    public function test_removing_an_area_takes_effect_on_the_next_request(): void
    {
        $staff = $this->userIn('staff');
        $super = $this->superAdmin();

        $this->actingAs($staff)->get(route('admin.bookings.show', $this->bookingA))->assertOk();

        $this->actingAs($super)->put(route('admin.users.update', $staff), [
            'name' => $staff->name, 'email' => $staff->email, 'role' => 'staff', 'is_active' => 1,
            'all_areas' => 0, 'areas' => [$this->areaB->id],
        ])->assertRedirect(route('admin.users.index'));

        $this->actingAs($staff->fresh())->get(route('admin.bookings.show', $this->bookingA))->assertForbidden();
        $this->actingAs($staff->fresh())->get(route('admin.bookings.show', $this->bookingB))->assertOk();

        $log = ActivityLog::where('action', ActivityLog::ACTION_USER_AREAS_CHANGED)->sole();
        $this->assertSame(['AAA'], $log->changes['before']['areas']);
        $this->assertSame(['BBB'], $log->changes['after']['areas']);
        $this->assertSame($super->id, $log->user_id);
    }

    public function test_deactivated_account_is_signed_out_and_cannot_sign_in(): void
    {
        $staff = $this->userIn('staff');
        $staff->forceFill(['password' => bcrypt('secret-pass')])->save();
        $super = $this->superAdmin();

        // Signed in, with a stored session.
        $this->post('/login', ['email' => $staff->email, 'password' => 'secret-pass'])->assertRedirect();
        $this->assertAuthenticatedAs($staff);
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $staff->id, 'ip_address' => '1.1.1.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($super)->patch(route('admin.users.toggle-active', $staff))->assertSessionHas('success');
        $this->assertFalse($staff->fresh()->is_active);
        $this->assertNotNull($staff->fresh()->deactivated_at);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $staff->id)->count());

        // The next request with the old login is thrown out.
        $this->actingAs($staff->fresh())->get(route('admin.bookings.index'))->assertRedirect(route('login'));
        $this->assertGuest();

        // The right password no longer works.
        $this->post('/login', ['email' => $staff->email, 'password' => 'secret-pass'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseHas('activity_logs', ['action' => ActivityLog::ACTION_USER_DEACTIVATED, 'subject_id' => $staff->id, 'user_id' => $super->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => ActivityLog::ACTION_AUTH_BLOCKED, 'subject_id' => $staff->id]);

        // Reactivated, they can sign in again.
        $this->actingAs($super)->patch(route('admin.users.toggle-active', $staff));
        auth()->logout();
        $this->post('/login', ['email' => $staff->email, 'password' => 'secret-pass'])->assertRedirect();
        $this->assertAuthenticatedAs($staff->fresh());
    }

    public function test_the_last_active_super_admin_cannot_be_deactivated_or_demoted(): void
    {
        $super = $this->superAdmin();
        $other = $this->superAdmin();

        $this->actingAs($super)->patch(route('admin.users.toggle-active', $other))->assertSessionHas('success');
        $this->actingAs($super)->patch(route('admin.users.toggle-active', $super))->assertSessionHas('error');
        $this->assertTrue($super->fresh()->is_active);
    }

    // ---- audit trail ----------------------------------------------------

    public function test_sign_in_sign_out_failures_and_refusals_are_audited(): void
    {
        $staff = $this->userIn('staff');
        $staff->forceFill(['password' => bcrypt('secret-pass')])->save();

        $this->post('/login', ['email' => $staff->email, 'password' => 'wrong']);
        $this->assertDatabaseHas('activity_logs', ['action' => ActivityLog::ACTION_AUTH_FAILED]);
        $this->assertStringNotContainsString('wrong', (string) ActivityLog::where('action', ActivityLog::ACTION_AUTH_FAILED)->value('description'));

        $this->post('/login', ['email' => $staff->email, 'password' => 'secret-pass']);
        $this->assertDatabaseHas('activity_logs', ['action' => ActivityLog::ACTION_AUTH_LOGIN, 'user_id' => $staff->id]);
        $this->assertNotNull($staff->fresh()->last_login_at);

        $this->get(route('admin.bookings.show', $this->bookingB))->assertForbidden();
        $denied = ActivityLog::where('action', ActivityLog::ACTION_ACCESS_DENIED)->sole();
        $this->assertSame($staff->id, $denied->user_id);
        $this->assertStringContainsString('/admin/bookings/' . $this->bookingB->id, $denied->description);

        $this->post('/logout');
        $this->assertDatabaseHas('activity_logs', ['action' => ActivityLog::ACTION_AUTH_LOGOUT, 'user_id' => $staff->id]);
    }

    public function test_audit_entries_record_the_area_and_cannot_be_changed(): void
    {
        $admin = $this->userIn('admin');
        $this->actingAs($admin)->patch(route('admin.bookings.status', $this->bookingA), ['status' => 'confirmed']);

        $log = ActivityLog::where('action', ActivityLog::ACTION_BOOKING_STATUS_CHANGED)->sole();
        $this->assertSame($this->areaA->id, $log->conservation_area_id);

        try {
            $log->update(['description' => 'tampered']);
            $this->fail('An audit entry was changed.');
        } catch (\LogicException) {
        }
        try {
            $log->delete();
            $this->fail('An audit entry was deleted.');
        } catch (\LogicException) {
        }
        $this->assertSame('confirmed', $log->fresh()->changes['to']);
        $this->assertNotSame('tampered', $log->fresh()->description);
    }

    public function test_audit_log_shows_only_the_users_areas(): void
    {
        ActivityLog::record(ActivityLog::ACTION_BOOKING_UPDATED, $this->bookingA, 'Alpha entry');
        ActivityLog::record(ActivityLog::ACTION_BOOKING_UPDATED, $this->bookingB, 'Beta entry');
        ActivityLog::record(ActivityLog::ACTION_USER_UPDATED, null, 'Global entry');

        $this->actingAs($this->userIn('admin'))->get(route('admin.activity-log.index'))
            ->assertOk()->assertSee('Alpha entry')->assertDontSee('Beta entry')->assertDontSee('Global entry');

        $this->actingAs($this->superAdmin())->get(route('admin.activity-log.index'))
            ->assertSee('Alpha entry')->assertSee('Beta entry')->assertSee('Global entry');
    }

    public function test_role_and_permission_changes_are_audited_with_before_and_after(): void
    {
        $super = $this->superAdmin();
        $staff = $this->userIn('staff');

        $this->actingAs($super)->put(route('admin.users.update', $staff), [
            'name' => $staff->name, 'email' => $staff->email, 'role' => 'admin', 'is_active' => 1,
            'areas' => [$this->areaA->id], 'overrides' => ['*' => ['finance.view' => 'deny']],
        ])->assertRedirect();

        $role = ActivityLog::where('action', ActivityLog::ACTION_USER_ROLE_CHANGED)->sole();
        $this->assertSame(['role' => 'staff'], $role->changes['before']);
        $this->assertSame(['role' => 'admin'], $role->changes['after']);

        $perms = ActivityLog::where('action', ActivityLog::ACTION_USER_PERMISSIONS_CHANGED)->sole();
        $this->assertSame([], $perms->changes['before']['overrides']);
        $this->assertSame(['all:finance.view=deny'], $perms->changes['after']['overrides']);

        $this->assertFalse(app(AccessControl::class)->allows($staff->fresh(), 'finance.view', $this->areaA));
        $this->assertTrue(app(AccessControl::class)->allows($staff->fresh(), 'bookings.approve', $this->areaA));
    }

    public function test_user_management_pages_render(): void
    {
        $super = $this->superAdmin();
        $staff = $this->userIn('staff');
        $this->override($staff, 'bookings.approve', true, $this->areaA);

        $this->actingAs($super)->get(route('admin.users.create'))->assertOk()->assertSee('Conservation areas')->assertSee('Permission overrides');
        $this->actingAs($super)->get(route('admin.users.edit', $staff))->assertOk()
            ->assertSee('Alpha')->assertSee('1 area-specific override(s)', false);
        $this->actingAs($super)->get(route('admin.users.edit', $super))->assertOk()->assertSee('This is your own account');
        $this->actingAs($super)->get(route('admin.users.index', ['area' => $this->areaA->id]))->assertOk()->assertSee($staff->email);
        $this->actingAs($super)->get(route('admin.access-matrix'))->assertOk()->assertSee('Management / Viewer');

        // Creating a viewer for area A.
        $this->actingAs($super)->post(route('admin.users.store'), [
            'name' => 'Vera Viewer', 'email' => 'vera@example.com', 'password' => 'password123',
            'role' => 'viewer', 'is_active' => 1, 'all_areas' => 0, 'areas' => [$this->areaA->id],
        ])->assertRedirect(route('admin.users.index'));
        $vera = User::where('email', 'vera@example.com')->sole();
        $this->assertSame([$this->areaA->id], $vera->areas()->pluck('conservation_areas.id')->all());
        $this->assertDatabaseHas('activity_logs', ['action' => ActivityLog::ACTION_USER_CREATED, 'subject_id' => $vera->id]);
    }
}
