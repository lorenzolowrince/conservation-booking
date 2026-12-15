<?php

namespace Tests\Feature;

use App\Models\AccommodationType;
use App\Models\AvailabilityBlock;
use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\Package;
use App\Models\User;
use App\Services\AvailabilityMatrix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AvailabilityCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'all_areas' => true]);
    }

    private function booking(array $attrs): Booking
    {
        return Booking::factory()->create($attrs + ['num_children' => 0, 'status' => 'confirmed']);
    }

    /** The row for one resource from AvailabilityMatrix::build(). */
    private function row(string $view, int $id, string $start, int $days = 7, ?User $user = null): array
    {
        $data = app(AvailabilityMatrix::class)->build($user ?? $this->admin(), $view, Carbon::parse($start), $days, null);

        return collect($data['rows'])->firstWhere('id', $id);
    }

    public function test_calendar_shows_used_and_available_rooms_for_a_known_booking(): void
    {
        $area = ConservationArea::factory()->create();
        $acc = AccommodationType::factory()->create(['conservation_area_id' => $area->id, 'name' => 'Grid Test Chalet', 'total_units' => 3, 'capacity' => 2]);
        $this->booking(['conservation_area_id' => $area->id, 'accommodation_type_id' => $acc->id, 'check_in_date' => '2027-09-05', 'check_out_date' => '2027-09-08', 'num_adults' => 2]);

        $response = $this->actingAs($this->admin())->get(route('admin.availability-calendar', ['view' => 'accommodations', 'start' => '2027-09-05', 'days' => 7]));

        $response->assertOk()
            ->assertSee('Grid Test Chalet')
            ->assertSee('1 / 3')
            ->assertSee('2 Available')
            ->assertSee('5 September 2027 – 11 September 2027')
            ->assertSee('Availability is calculated based on confirmed and pending reservations, inventory restrictions and booking dates.');
    }

    public function test_blocked_dates_show_as_blocked_with_the_reason(): void
    {
        $admin = $this->admin();
        $area = ConservationArea::factory()->create();
        $acc = AccommodationType::factory()->create(['conservation_area_id' => $area->id, 'name' => 'Blocked Chalet']);
        AvailabilityBlock::create(['accommodation_type_id' => $acc->id, 'start_date' => '2027-10-01', 'end_date' => '2027-10-03', 'reason' => 'Roof repairs', 'created_by' => $admin->id]);

        $row = $this->row('accommodations', $acc->id, '2027-10-01', 7, $admin);
        $this->assertSame(['blocked', 'blocked', 'blocked', 'available'], array_slice(array_column($row['cells'], 'status'), 0, 4));
        $this->assertSame('Roof repairs', $row['cells'][0]['block_reason']);

        $this->actingAs($admin)->get(route('admin.availability-calendar', ['start' => '2027-10-01', 'days' => 7]))
            ->assertOk()
            ->assertSee('1 October: Blocked.', false)
            ->assertSee('Roof repairs');
    }

    public function test_status_thresholds(): void
    {
        $d = Carbon::parse('2027-01-01');
        $status = fn (?int $total, int $used, bool $blocked = false, bool $pkg = false) => AvailabilityMatrix::cell($d, $total, $used, $blocked, $pkg)['status'];

        $this->assertSame('available', $status(10, 7));   // 30% left
        $this->assertSame('limited', $status(10, 8));     // 20% left
        $this->assertSame('limited', $status(4, 3));      // exactly 25% left
        $this->assertSame('available', $status(3, 2));    // 1 of 3 (33%) left
        $this->assertSame('full', $status(10, 10));
        $this->assertSame('full', $status(10, 12));       // over-booked still shows full
        $this->assertSame('blocked', $status(10, 0, true));
        $this->assertSame('unlimited', $status(null, 40, false, true));
        $this->assertSame('none', $status(0, 0));

        $cell = AvailabilityMatrix::cell($d, 10, 8, false, false);
        $this->assertSame(2, $cell['remaining']);
        $this->assertSame(80, $cell['occupancy']);
        $this->assertSame('Only 2 rooms remaining. Consider checking alternative dates.', AvailabilityMatrix::message($cell, false));
    }

    public function test_pending_takes_rooms_cancelled_does_not_and_a_family_of_four_takes_two_rooms(): void
    {
        $area = ConservationArea::factory()->create();
        $acc = AccommodationType::factory()->create(['conservation_area_id' => $area->id, 'total_units' => 5, 'capacity' => 2]);
        $base = ['conservation_area_id' => $area->id, 'accommodation_type_id' => $acc->id, 'check_in_date' => '2027-05-01', 'check_out_date' => '2027-05-03'];
        $this->booking($base + ['num_adults' => 2, 'num_children' => 2, 'status' => 'confirmed']); // 2 rooms
        $this->booking($base + ['num_adults' => 1, 'status' => 'pending']);                          // 1 room
        $this->booking($base + ['num_adults' => 2, 'status' => 'cancelled']);                        // released

        $row = $this->row('accommodations', $acc->id, '2027-05-01');
        $first = $row['cells'][0];

        $this->assertSame(3, $first['used']);
        $this->assertSame(2, $first['confirmed_used']);
        $this->assertSame(1, $first['pending_used']);
        $this->assertSame(1, $first['pending']);
        $this->assertSame(2, $first['remaining']);
        // Check-out day is free again.
        $this->assertSame(0, $row['cells'][2]['used']);
    }

    public function test_packages_count_guests_and_unlimited_packages_are_never_full(): void
    {
        $area = ConservationArea::factory()->create();
        $limited = Package::factory()->create(['conservation_area_id' => $area->id, 'daily_capacity' => 10]);
        $open = Package::factory()->create(['conservation_area_id' => $area->id, 'daily_capacity' => null]);
        foreach ([$limited, $open] as $p) {
            $this->booking(['conservation_area_id' => $area->id, 'package_id' => $p->id, 'accommodation_type_id' => null, 'check_in_date' => '2027-06-01', 'check_out_date' => '2027-06-03', 'num_adults' => 6, 'num_children' => 2]);
        }

        $cell = $this->row('packages', $limited->id, '2027-06-01')['cells'][0];
        $this->assertSame(8, $cell['used']);
        $this->assertSame('limited', $cell['status']);

        $row = $this->row('packages', $open->id, '2027-06-01');
        $this->assertTrue($row['unlimited']);
        $this->assertSame('unlimited', $row['cells'][0]['status']);
        $this->assertSame(8, $row['cells'][0]['used']);
    }

    public function test_default_start_is_today_in_malaysia_and_the_navigation_moves_by_the_period(): void
    {
        // 18:00 UTC on 10 March is 02:00 on 11 March in Malaysia.
        Carbon::setTestNow('2027-03-10 18:00:00');
        AccommodationType::factory()->create(['name' => 'Today Lodge']);

        $response = $this->actingAs($this->admin())->get(route('admin.availability-calendar'));

        $response->assertOk()
            ->assertSee('11 March 2027 – 24 March 2027')
            ->assertSee('TODAY')
            ->assertSee('start=2027-02-25', false)   // previous 14 days
            ->assertSee('start=2027-03-25', false);  // next 14 days
    }

    public function test_staff_only_see_their_own_areas(): void
    {
        $mine = ConservationArea::factory()->create();
        $other = ConservationArea::factory()->create();
        AccommodationType::factory()->create(['conservation_area_id' => $mine->id, 'name' => 'My Lodge']);
        AccommodationType::factory()->create(['conservation_area_id' => $other->id, 'name' => 'Other Lodge']);
        $staff = User::factory()->create(['role' => 'staff']);
        $staff->areas()->attach($mine->id);

        $this->actingAs($staff)->get(route('admin.availability-calendar'))
            ->assertOk()->assertSee('My Lodge')->assertDontSee('Other Lodge');

        // Asking for another area is ignored.
        $this->actingAs($staff)->get(route('admin.availability-calendar', ['area_id' => $other->id]))
            ->assertOk()->assertDontSee('Other Lodge');
    }

    public function test_empty_state(): void
    {
        $this->actingAs($this->admin())->get(route('admin.availability-calendar', ['view' => 'packages']))
            ->assertOk()->assertSee('No accommodation or package availability records found.');
    }

    public function test_lookup_checks_the_whole_stay_and_links_to_a_prefilled_booking(): void
    {
        Carbon::setTestNow('2027-04-01 04:00:00');
        $area = ConservationArea::factory()->create();
        $acc = AccommodationType::factory()->create(['conservation_area_id' => $area->id, 'name' => 'Lookup Lodge', 'total_units' => 2, 'capacity' => 2]);
        // One room taken on 10 April, another on 11 April: a room is still free each night.
        $this->booking(['conservation_area_id' => $area->id, 'accommodation_type_id' => $acc->id, 'check_in_date' => '2027-04-10', 'check_out_date' => '2027-04-11', 'num_adults' => 2]);
        $this->booking(['conservation_area_id' => $area->id, 'accommodation_type_id' => $acc->id, 'check_in_date' => '2027-04-11', 'check_out_date' => '2027-04-12', 'num_adults' => 2]);

        $result = app(AvailabilityMatrix::class)->lookup($this->admin(), 'accommodations', null, Carbon::parse('2027-04-10'), Carbon::parse('2027-04-12'), 2)[0];
        $this->assertTrue($result['available']);
        $this->assertSame(1, $result['remaining']);
        $this->assertStringContainsString('check_in_date=2027-04-10', $result['create_url']);
        $this->assertStringContainsString('accommodation_type_id='.$acc->id, $result['create_url']);

        // 4 guests need 2 rooms: not possible on those nights.
        $this->actingAs($this->admin())->get(route('admin.availability-calendar', ['lookup' => 1, 'check_in' => '2027-04-10', 'check_out' => '2027-04-12', 'guests' => 4]))
            ->assertOk()
            ->assertSee('Needs 2 rooms')
            ->assertSee('No suitable accommodation is available for the selected dates. Please try alternative dates or another conservation area.');
    }

    public function test_lookup_rejects_bad_dates(): void
    {
        Carbon::setTestNow('2027-04-01 04:00:00');

        $this->actingAs($this->admin())->get(route('admin.availability-calendar', ['lookup' => 1, 'check_in' => '2027-03-20', 'check_out' => '2027-03-22', 'guests' => 2]))
            ->assertOk()->assertSee('The check-in date is in the past.');
        $this->actingAs($this->admin())->get(route('admin.availability-calendar', ['lookup' => 1, 'check_in' => '2027-04-05', 'check_out' => '2027-04-05', 'guests' => 2]))
            ->assertOk()->assertSee('The check-out date must be after the check-in date.');
    }

    public function test_new_booking_form_is_prefilled_from_the_lookup(): void
    {
        $area = ConservationArea::factory()->create();
        $acc = AccommodationType::factory()->create(['conservation_area_id' => $area->id]);

        $this->actingAs($this->admin())->get(route('admin.bookings.create', [
            'conservation_area_id' => $area->id, 'booking_type' => 'accommodation_only', 'accommodation_type_id' => $acc->id,
            'check_in_date' => '2027-08-01', 'check_out_date' => '2027-08-03', 'num_adults' => 3,
        ]))->assertOk()->assertSee('2027-08-01')->assertSee('2027-08-03');
    }
}
