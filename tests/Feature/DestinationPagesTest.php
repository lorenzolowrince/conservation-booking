<?php

namespace Tests\Feature;

use App\Models\AccommodationType;
use App\Models\Activity;
use App\Models\ActivityLog;
use App\Models\AddOnItem;
use App\Models\ConservationArea;
use App\Models\Package;
use App\Models\RateCard;
use App\Models\SystemUpdate;
use App\Models\User;
use App\Services\SystemStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Checkpoint 5: each destination page shows only its own records, and only
 * those an administrator has switched on. Also the Activities module and the
 * estimated completion time on the maintenance notice (Part 14).
 */
class DestinationPagesTest extends TestCase
{
    use RefreshDatabase;

    private ConservationArea $areaA;
    private ConservationArea $areaB;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2030-03-01 02:00:00'); // 10:00 Malaysia time
        Activity::flushPriceCache();

        $this->areaA = ConservationArea::factory()->create(['code' => 'AAA', 'name' => 'Alpha Area', 'short_name' => 'Alpha', 'slug' => 'alpha']);
        $this->areaB = ConservationArea::factory()->create(['code' => 'BBB', 'name' => 'Beta Area', 'short_name' => 'Beta', 'slug' => 'beta']);

        foreach (['A' => $this->areaA, 'B' => $this->areaB] as $k => $area) {
            AccommodationType::factory()->create(['conservation_area_id' => $area->id, 'name' => "Chalet $k", 'is_active' => true, 'amenities' => ["Amenity $k"]]);
            AccommodationType::factory()->create(['conservation_area_id' => $area->id, 'name' => "Closed Lodge $k", 'is_active' => false]);
            Package::factory()->create(['conservation_area_id' => $area->id, 'name' => "Trek $k", 'is_active' => true, 'exclusions' => ["Flights $k"]]);
            Package::factory()->create(['conservation_area_id' => $area->id, 'name' => "Old Trek $k", 'is_active' => false]);
            Activity::factory()->create(['conservation_area_id' => $area->id, 'name' => "Night walk $k", 'is_active' => true]);
            Activity::factory()->create(['conservation_area_id' => $area->id, 'name' => "Hidden activity $k", 'is_active' => false]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_each_destination_shows_only_its_own_active_records(): void
    {
        foreach (['A' => ['alpha', 'B'], 'B' => ['beta', 'A']] as $own => [$slug, $other]) {
            $this->get(route('areas.show', $slug))->assertOk()
                ->assertSee("Chalet $own")->assertSee("Amenity $own")->assertSee("Trek $own")->assertSee("Flights $own")->assertSee("Night walk $own")
                // Nothing of the other area...
                ->assertDontSee("Chalet $other")->assertDontSee("Trek $other")->assertDontSee("Night walk $other")->assertDontSee("Amenity $other")
                // ...and nothing switched off in this one.
                ->assertDontSee("Closed Lodge $own")->assertDontSee("Old Trek $own")->assertDontSee("Hidden activity $own");
        }
    }

    public function test_an_inactive_area_has_no_public_page(): void
    {
        $this->areaB->update(['is_active' => false]);
        $this->get(route('areas.show', 'beta'))->assertNotFound();
    }

    public function test_visitor_information_and_directions_appear_only_when_entered(): void
    {
        $this->get(route('areas.show', 'alpha'))->assertOk()->assertDontSee('Open in Google Maps')->assertDontSee('Location and directions');

        $this->areaA->update(['visitor_info' => 'Bring a raincoat.', 'directions' => 'Two hours from Lahad Datu.', 'latitude' => 4.96, 'longitude' => 117.8,
            'contact_phone' => '+60 89 000 000']);
        $this->get(route('areas.show', 'alpha'))->assertOk()->assertSee('Bring a raincoat.')->assertSee('Two hours from Lahad Datu.')
            ->assertSee('Open in Google Maps')->assertSee('+60 89 000 000');
        $this->get(route('areas.show', 'beta'))->assertOk()->assertDontSee('Bring a raincoat.')->assertDontSee('+60 89 000 000');
    }

    public function test_activity_price_comes_from_the_rate_card_add_on_when_linked(): void
    {
        $card = RateCard::create(['name' => 'Rates 2030', 'year' => 2030, 'valid_from' => '2030-01-01', 'valid_to' => '2030-12-31', 'status' => RateCard::ACTIVE]);
        AddOnItem::create(['rate_card_id' => $card->id, 'conservation_area_id' => $this->areaA->id, 'code' => 'NIGHT_WALK', 'name' => 'Night Walk',
            'malaysian_rate' => 61, 'non_malaysian_rate' => 91, 'unit' => 'pax', 'is_active' => true]);
        // Same code in another area must not be used for area A.
        AddOnItem::create(['rate_card_id' => $card->id, 'conservation_area_id' => $this->areaB->id, 'code' => 'NIGHT_WALK', 'name' => 'Night Walk',
            'malaysian_rate' => 777, 'non_malaysian_rate' => 777, 'unit' => 'pax', 'is_active' => true]);

        $activity = Activity::where('name', 'Night walk A')->first();
        $activity->update(['add_on_code' => 'NIGHT_WALK', 'price_malaysian' => 5]);

        $this->assertSame(['malaysian' => 61.0, 'non_malaysian' => 91.0, 'unit' => 'per person', 'from_rate_card' => true], $activity->price());
        $this->get(route('areas.show', 'alpha'))->assertSee('RM 61')->assertSee('RM 91 non-Malaysian')->assertDontSee('RM 777');
    }

    public function test_admin_manages_activities_only_in_assigned_areas_and_changes_are_audited(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $admin->areas()->attach($this->areaA->id);
        $activityB = Activity::where('name', 'Night walk B')->first();

        $this->actingAs($admin)->get(route('admin.activities.index'))->assertOk()->assertSee('Night walk A')->assertDontSee('Night walk B');
        $this->actingAs($admin)->get(route('admin.activities.edit', $activityB))->assertForbidden();
        $this->actingAs($admin)->put(route('admin.activities.update', $activityB), ['name' => 'Hacked'])->assertForbidden();
        $this->actingAs($admin)->delete(route('admin.activities.destroy', $activityB))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.activities.store'), ['conservation_area_id' => $this->areaB->id, 'name' => 'Sneaky'])->assertForbidden();
        $this->assertSame('Night walk B', $activityB->fresh()->name);

        $this->actingAs($admin)->post(route('admin.activities.store'), [
            'conservation_area_id' => $this->areaA->id, 'name' => 'Bird watching', 'duration_hours' => 2, 'duration_mins' => 30,
            'min_pax' => 2, 'max_pax' => 8, 'price_malaysian' => 40, 'price_unit' => 'person', 'is_active' => 1,
        ])->assertRedirect();
        $created = Activity::where('name', 'Bird watching')->firstOrFail();
        $this->assertSame(150, $created->duration_minutes);
        $this->assertSame('2 hours 30 minutes', $created->durationLabel());

        $this->actingAs($admin)->put(route('admin.activities.update', $created), ['name' => 'Bird watching', 'duration_hours' => 2, 'duration_mins' => 30,
            'min_pax' => 2, 'max_pax' => 8, 'price_malaysian' => 45, 'price_unit' => 'person', 'is_active' => 1])->assertRedirect();
        $this->assertSame(['price_malaysian' => '40.00'], ActivityLog::where('action', ActivityLog::ACTION_RECORD_UPDATED)->latest('id')->first()->changes['before']);
        $this->assertSame(2, ActivityLog::whereIn('action', [ActivityLog::ACTION_RECORD_CREATED, ActivityLog::ACTION_RECORD_UPDATED])
            ->where('conservation_area_id', $this->areaA->id)->count());

        // An add-on code from another area is refused.
        $this->actingAs($admin)->put(route('admin.activities.update', $created), ['name' => 'Bird watching', 'add_on_code' => 'NOPE'])
            ->assertSessionHasErrors('add_on_code');

        // Staff and Viewers can look but not change.
        foreach (['staff', 'viewer'] as $role) {
            $u = User::factory()->create(['role' => $role]);
            $u->areas()->attach($this->areaA->id);
            $this->actingAs($u)->get(route('admin.activities.index'))->assertOk();
            $this->actingAs($u)->get(route('admin.activities.create'))->assertForbidden();
            $this->actingAs($u)->put(route('admin.activities.update', $created), ['name' => 'x'])->assertForbidden();
        }
    }

    public function test_package_and_accommodation_changes_are_audited(): void
    {
        $super = User::factory()->create(['role' => 'super_admin']);
        $pkg = Package::where('name', 'Trek A')->first();

        $this->actingAs($super)->put(route('admin.packages.update', $pkg), [
            'name' => 'Trek A', 'description' => 'd', 'duration_days' => 2, 'min_pax' => 1, 'price_per_person' => 100,
            'inclusions' => "Meals\nGuide", 'exclusions' => "Flights\n\n  Tips  ", 'is_active' => 1,
        ])->assertRedirect();
        $this->assertSame(['Meals', 'Guide'], $pkg->fresh()->inclusions);
        $this->assertSame(['Flights', 'Tips'], $pkg->fresh()->exclusions);
        $log = ActivityLog::where('action', ActivityLog::ACTION_RECORD_UPDATED)->latest('id')->first();
        $this->assertSame($this->areaA->id, $log->conservation_area_id);
        $this->assertArrayHasKey('exclusions', $log->changes['after']);

        $acc = AccommodationType::where('name', 'Chalet A')->first();
        $this->actingAs($super)->delete(route('admin.accommodation-types.destroy', $acc))->assertRedirect();
        $this->assertTrue(ActivityLog::where('action', ActivityLog::ACTION_RECORD_DELETED)->where('description', 'like', '%Chalet A%')->exists());
    }

    public function test_maintenance_notice_shows_the_estimated_completion_time(): void
    {
        $super = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($super)->post(route('admin.system-status.maintenance.start'), ['reason' => 'Server work', 'expected_minutes' => 30])
            ->assertSessionHas('success');
        auth()->logout();

        $this->getJson('/system-status')->assertJson(['blocked' => true, 'estimate' => 'Expected to be completed by about 10:30 am (Malaysia time).']);
        $this->get(route('home'))->assertSee('Expected to be completed by about 10:30 am');

        // Past the estimate: no false promise.
        Carbon::setTestNow('2030-03-01 03:00:00');
        app()->forgetInstance(SystemStatus::class);
        $this->getJson('/system-status')->assertJson(['estimate' => 'This is taking a little longer than expected. Thank you for waiting.']);

        // No estimate given, or normal operation: nothing shown.
        SystemUpdate::query()->update(['expected_end_at' => null]);
        app()->forgetInstance(SystemStatus::class);
        $this->getJson('/system-status')->assertJson(['estimate' => null]);
    }

    public function test_deploy_command_records_an_estimate(): void
    {
        $this->artisan('system:update', ['action' => 'start', '--eta' => 10, '--note' => 'Deploying'])->assertSuccessful();
        $this->assertEquals(now()->addMinutes(10), SystemUpdate::latest('id')->first()->expected_end_at);
        $this->assertStringContainsString('10:10 am', app(SystemStatus::class)->estimateText());

        // The pre-rendered page shows it too.
        $this->assertStringContainsString('Expected to be completed by about 10:10 am', view('system.maintenance')->render());
    }
}
