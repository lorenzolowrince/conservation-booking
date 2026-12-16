<?php

namespace Tests\Feature;

use App\Models\AccommodationType;
use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\Quotation;
use App\Models\RateCard;
use App\Models\User;
use App\Models\VisitorCategory;
use App\Support\Workspace;
use Database\Seeders\ConservationAreaSeeder;
use Database\Seeders\VisitorRates2026Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The area workspace (docs/area-workspace.md). */
class AreaWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private ConservationArea $danum;
    private ConservationArea $maliau;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConservationAreaSeeder::class);
        $this->seed(VisitorRates2026Seeder::class);
        $this->danum = ConservationArea::where('code', 'DVCA')->firstOrFail();
        $this->maliau = ConservationArea::where('code', 'MBCA')->firstOrFail();
        Workspace::flush();
    }

    private function userIn(string $role, ConservationArea ...$areas): User
    {
        $user = User::factory()->create(['role' => $role]);
        $user->areas()->attach(collect($areas)->pluck('id'));

        return $user;
    }

    public function test_people_with_one_area_land_on_its_workspace(): void
    {
        $admin = $this->userIn('admin', $this->danum);
        $this->actingAs($admin)->get(route('dashboard'))->assertRedirect(route('admin.areas.dashboard', $this->danum));
        $this->actingAs($admin)->get(route('admin.workspace'))->assertRedirect(route('admin.areas.dashboard', $this->danum));

        $super = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        Workspace::flush();
        $this->actingAs($super)->get(route('dashboard'))->assertRedirect(route('admin.dashboard'));
    }

    public function test_people_with_several_areas_get_the_last_one_they_opened(): void
    {
        $admin = $this->userIn('admin', $this->danum, $this->maliau);
        $this->actingAs($admin)->get(route('dashboard'))->assertRedirect(route('admin.dashboard'));
        $this->actingAs($admin)->get(route('admin.workspace'))->assertRedirect(route('admin.areas.index'));

        $this->actingAs($admin)->get(route('admin.areas.dashboard', $this->maliau))->assertOk()
            ->assertSee('Maliau Basin workspace')->assertSee('Switch area');
        Workspace::flush();
        $this->actingAs($admin)->get(route('admin.workspace'))->assertRedirect(route('admin.areas.dashboard', $this->maliau));
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Open the Danum Valley workspace');
    }

    public function test_people_without_an_area_are_told_to_ask(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee('You have not been given a conservation area yet');
        $this->actingAs($admin)->get(route('admin.areas.dashboard', $this->danum))->assertForbidden();
    }

    public function test_the_workspace_links_every_screen_and_shows_what_needs_doing(): void
    {
        AccommodationType::factory()->create(['conservation_area_id' => $this->danum->id, 'name' => 'Riverside Chalet', 'total_units' => 4, 'capacity' => 2, 'is_active' => true]);
        Booking::factory()->create(['conservation_area_id' => $this->danum->id, 'status' => 'pending', 'contact_name' => 'Guest Danum']);
        $admin = $this->userIn('admin', $this->danum);

        $page = $this->actingAs($admin)->get(route('admin.areas.dashboard', $this->danum))->assertOk();
        $page->assertSee('Danum Valley workspace')->assertSee('Today and coming up')->assertSee('Waiting for confirmation')
            ->assertSee('Manage Danum Valley')->assertSee('Accommodation')->assertSee('Blocked dates')->assertSee('Occupancy &amp; Forecasting', false)
            ->assertSee(route('admin.accommodation-types.index', ['area' => $this->danum->id]), false)
            ->assertSee(route('admin.bookings.index', ['area' => $this->danum->id]), false)
            ->assertSee('New booking')
            // Package room types from the rate card are not linked yet.
            ->assertSee('Needs attention')->assertSee('5 package room types not linked to an accommodation type, so package bookings for them do not take a room: Superior Deluxe, Deluxe, Standard, Hostel, Tented Camp (Menggaris)', false);

        // Settings for the whole system are not offered to an area administrator.
        $page->assertDontSee(route('admin.users.index'), false)->assertDontSee(route('admin.area-access'), false);
    }

    public function test_view_only_people_see_view_links_and_no_actions(): void
    {
        $viewer = $this->userIn('viewer', $this->danum);
        $page = $this->actingAs($viewer)->get(route('admin.areas.dashboard', $this->danum))->assertOk();
        $page->assertSee('Manage Danum Valley')->assertDontSee('New booking')->assertDontSee('Edit details')->assertDontSee('>Update<', false);
    }

    public function test_list_filters_stay_inside_the_persons_areas(): void
    {
        AccommodationType::factory()->create(['conservation_area_id' => $this->danum->id, 'name' => 'Riverside Chalet', 'is_active' => true]);
        AccommodationType::factory()->create(['conservation_area_id' => $this->maliau->id, 'name' => 'Agathis Dorm', 'is_active' => true]);
        $admin = $this->userIn('admin', $this->danum, $this->maliau);

        $this->actingAs($admin)->get(route('admin.accommodation-types.index', ['area' => $this->danum->id]))->assertOk()
            ->assertSee('Riverside Chalet')->assertDontSee('Agathis Dorm')->assertSee('Showing <strong>Danum Valley</strong> only', false);

        $danumOnly = $this->userIn('admin', $this->danum);
        foreach (['admin.accommodation-types.index', 'admin.packages.index', 'admin.blocked-dates.index', 'admin.rooms.overview', 'admin.rates.quotations.index'] as $route) {
            $this->actingAs($danumOnly)->get(route($route, ['area' => $this->maliau->id]))->assertForbidden();
            $this->actingAs($danumOnly)->get(route($route, ['area' => $this->danum->id]))->assertOk();
        }
    }

    public function test_quotations_list_shows_only_the_persons_areas(): void
    {
        $base = ['rate_card_id' => RateCard::firstOrFail()->id, 'visitor_category_id' => VisitorCategory::firstOrFail()->id,
            'arrival_date' => '2027-01-10', 'departure_date' => '2027-01-12', 'nights' => 2, 'subtotal' => 100, 'admin_charge_pct' => 0,
            'admin_charge' => 0, 'total_before_sst' => 100, 'sst_pct' => 0, 'sst_amount' => 0, 'ttx_amount' => 0, 'total' => 100, 'balance' => 100];
        Quotation::forceCreate($base + ['quotation_no' => 'QT-2027-0001', 'conservation_area_id' => $this->danum->id, 'client_name' => 'Danum School Trip']);
        Quotation::forceCreate($base + ['quotation_no' => 'QT-2027-0002', 'conservation_area_id' => $this->maliau->id, 'client_name' => 'Maliau Research Group']);

        $this->actingAs($this->userIn('admin', $this->danum))->get(route('admin.rates.quotations.index'))->assertOk()
            ->assertSee('Danum School Trip')->assertDontSee('Maliau Research Group');
        $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]))->get(route('admin.rates.quotations.index'))->assertOk()
            ->assertSee('Danum School Trip')->assertSee('Maliau Research Group');
    }
}
