<?php

namespace Tests\Feature;

use App\Models\AccommodationType;
use App\Models\AppSetting;
use App\Models\AvailabilityBlock;
use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\ForecastSnapshot;
use App\Models\RateRoomType;
use App\Models\User;
use App\Services\AvailabilityService;
use App\Services\Occupancy\Forecaster;
use App\Services\Occupancy\OccupancyDashboard;
use App\Services\Occupancy\RoomNights;
use App\Services\Rates\PackageRooms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Admin > Occupancy & Forecasting (docs/occupancy-forecasting.md). */
class OccupancyForecastTest extends TestCase
{
    use RefreshDatabase;

    private ConservationArea $area;

    private AccommodationType $type;

    protected function setUp(): void
    {
        parent::setUp();
        // Malaysia is UTC+8: 02:00 UTC is 10:00 on the same date there.
        Carbon::setTestNow('2027-03-10 02:00:00');
        $this->area = ConservationArea::factory()->create(['code' => 'DVCA', 'short_name' => 'Danum', 'name' => 'Danum Valley', 'is_active' => true]);
        $this->type = AccommodationType::factory()->create(['conservation_area_id' => $this->area->id, 'name' => 'Superior Deluxe',
            'total_units' => 10, 'capacity' => 2, 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function stay(string $in, string $out, string $status, int $rooms = 1, array $extra = []): Booking
    {
        return Booking::factory()->create(array_merge([
            'conservation_area_id' => $this->area->id, 'accommodation_type_id' => $this->type->id, 'booking_type' => 'accommodation_only',
            'check_in_date' => $in, 'check_out_date' => $out, 'status' => $status, 'room_count' => $rooms,
            'confirmed_at' => in_array($status, Booking::OCCUPYING_STATUSES, true) ? now() : null,
        ], $extra));
    }

    private function grid(string $from, string $to): array
    {
        return app(RoomNights::class)->grid(collect([$this->type]), Carbon::parse($from), Carbon::parse($to))[$this->type->id];
    }

    public function test_room_nights_follow_the_booking_rules(): void
    {
        $this->stay('2027-03-10', '2027-03-12', 'confirmed', 3);
        $this->stay('2027-03-10', '2027-03-11', 'checked_in', 1);
        $this->stay('2027-03-10', '2027-03-12', 'pending', 2);
        $this->stay('2027-03-10', '2027-03-12', 'cancelled', 5);
        $this->stay('2027-03-10', '2027-03-12', 'no_show', 4);
        AvailabilityBlock::create(['accommodation_type_id' => $this->type->id, 'start_date' => '2027-03-13', 'end_date' => '2027-03-13', 'reason' => 'Facility maintenance', 'created_by' => User::factory()->create()->id]);
        AvailabilityBlock::create(['accommodation_type_id' => $this->type->id, 'start_date' => '2027-03-14', 'end_date' => '2027-03-14', 'reason' => 'Private event', 'created_by' => User::factory()->create()->id]);

        $g = $this->grid('2027-03-10', '2027-03-15');

        // Confirmed and checked in count; pending is apart; cancelled and no-show do not count.
        $this->assertSame(4, $g['2027-03-10']['occupied']);
        $this->assertSame(1, $g['2027-03-10']['on_site']);
        $this->assertSame(2, $g['2027-03-10']['pending']);
        $this->assertSame(2, $g['2027-03-10']['arrivals']);
        // The check-out date is not an occupied night.
        $this->assertSame(3, $g['2027-03-11']['occupied']);
        $this->assertSame(0, $g['2027-03-12']['occupied']);
        $this->assertSame(1, $g['2027-03-12']['departures']);
        // Blocked dates take the rooms out of operation.
        $this->assertSame(0, $g['2027-03-13']['operational']);
        $this->assertSame(10, $g['2027-03-13']['maintenance']);
        $this->assertSame(10, $g['2027-03-14']['out_of_service']);

        $total = RoomNights::total(['x' => $g]);
        $this->assertSame(30, $total['operational']); // 3 open nights x 10 rooms
        $this->assertSame(7, $total['occupied']);
        $this->assertSame(23.3, $total['rate']);
    }

    public function test_occupancy_never_passes_the_operational_rooms(): void
    {
        $this->stay('2027-03-10', '2027-03-11', 'confirmed', 8);
        $this->stay('2027-03-10', '2027-03-11', 'confirmed', 5);

        $night = $this->grid('2027-03-10', '2027-03-11')['2027-03-10'];
        $this->assertSame(10, $night['occupied']);
        $this->assertSame(3, $night['overbooked']);
    }

    public function test_a_package_booking_in_a_linked_room_type_takes_rooms(): void
    {
        $room = RateRoomType::create(['conservation_area_id' => $this->area->id, 'code' => 'SUPDLX', 'name' => 'Superior Deluxe',
            'allow_single' => true, 'allow_twin' => true, 'is_active' => true, 'accommodation_type_id' => $this->type->id]);

        $data = PackageRooms::apply(['booking_type' => 'package', 'rate_room_type_id' => $room->id, 'pax_single' => 1, 'pax_twin' => 4]);
        $this->assertSame($this->type->id, $data['accommodation_type_id']);
        $this->assertSame(3, $data['room_count']); // one single room, two twin rooms

        // A room type that is not linked takes no rooms.
        $other = RateRoomType::create(['conservation_area_id' => $this->area->id, 'code' => 'HOSTEL', 'name' => 'Hostel', 'is_active' => true]);
        $this->assertArrayNotHasKey('room_count', PackageRooms::apply(['booking_type' => 'package', 'rate_room_type_id' => $other->id, 'pax_single' => 2]));

        // With 9 of 10 rooms taken, a booking for 2 more rooms is refused, 1 more is fine.
        $this->stay('2027-04-01', '2027-04-03', 'confirmed', 9, ['booking_type' => 'package']);
        $check = fn (int $rooms) => app(AvailabilityService::class)->checkAvailability([
            'accommodation_type_id' => $this->type->id, 'check_in_date' => '2027-04-01', 'check_out_date' => '2027-04-03',
            'num_adults' => 2, 'num_children' => 0, 'room_count' => $rooms,
        ]);
        $this->assertFalse($check(2)->available);
        $this->assertTrue($check(1)->available);
    }

    public function test_staff_can_mark_check_in_and_no_show(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $booking = $this->stay('2027-03-10', '2027-03-12', 'confirmed', 2);

        $this->actingAs($admin)->patch(route('admin.bookings.status', $booking), ['status' => 'checked_in', 'notify_guest' => 0])->assertRedirect();
        $this->assertSame('checked_in', $booking->fresh()->status);
        $this->assertNotNull($booking->fresh()->checked_in_at);
        $this->assertSame(2, $this->grid('2027-03-10', '2027-03-11')['2027-03-10']['on_site']);

        $late = $this->stay('2027-03-10', '2027-03-12', 'confirmed', 3);
        $this->actingAs($admin)->patch(route('admin.bookings.status', $late), ['status' => 'no_show', 'notify_guest' => 0])->assertRedirect();
        $this->assertSame('no_show', $late->fresh()->status);
        // A no-show frees its rooms.
        $this->assertSame(2, $this->grid('2027-03-10', '2027-03-11')['2027-03-10']['occupied']);
        $this->get(route('admin.bookings.show', $late))->assertOk()->assertSee('No-show');
    }

    public function test_without_history_the_forecast_is_the_confirmed_rooms_only(): void
    {
        $this->stay('2027-03-20', '2027-03-22', 'confirmed', 4);
        $this->stay('2027-03-20', '2027-03-22', 'pending', 3);

        $f = app(Forecaster::class)->forecast(collect([$this->type]), Carbon::parse('2027-03-10'), 30);

        $this->assertSame('confirmed', $f['method']);
        $this->assertFalse($f['readiness']['ready']);
        $night = $f['nights']['2027-03-20'];
        $this->assertSame(4, $night['confirmed']);
        $this->assertSame(3, $night['pending']);
        $this->assertEquals(4, $night['expected']); // pending is never added
        $this->assertEquals(4, $night['optimistic']);
    }

    public function test_with_history_the_forecast_adds_pickup_and_stays_within_capacity(): void
    {
        // A year of past nights, each with one room booked 5 days ahead.
        for ($d = 120; $d >= 1; $d--) {
            $night = Carbon::parse('2027-03-10')->subDays($d);
            $b = $this->stay($night->toDateString(), $night->copy()->addDay()->toDateString(), 'completed', 1);
            $b->forceFill(['created_at' => $night->copy()->subDays(5)->setTime(4, 0), 'confirmed_at' => $night->copy()->subDays(5)->setTime(4, 0)])->save();
        }
        $this->stay('2027-03-30', '2027-03-31', 'confirmed', 10); // already full that night

        $f = app(Forecaster::class)->forecast(collect([$this->type]), Carbon::parse('2027-03-10'), 30);

        $this->assertSame('pickup', $f['method']);
        $this->assertTrue($f['readiness']['ready']);
        // 21 days ahead: nothing confirmed yet, history says about 1 room in 10 gets picked up.
        $later = $f['nights']['2027-03-31'];
        $this->assertTrue($later['estimated']);
        $this->assertEquals(0, $later['confirmed']);
        $this->assertGreaterThan(0.4, $later['expected']);
        $this->assertLessThan(1.6, $later['expected']);
        $this->assertLessThanOrEqual($later['optimistic'] + 0.001, $later['expected']);
        // 2 days ahead, rooms have already been booked by then: no pickup is added.
        $this->assertEquals(0, $f['nights']['2027-03-12']['expected']);
        // Never above the operational rooms.
        $this->assertEquals(10, $f['nights']['2027-03-30']['expected']);
        $this->assertEquals(10, $f['nights']['2027-03-30']['high']);
    }

    public function test_snapshots_are_stored_and_accuracy_needs_enough_nights(): void
    {
        $this->stay('2027-03-15', '2027-03-16', 'confirmed', 2);
        $this->artisan('occupancy:snapshot')->assertSuccessful();
        $this->assertSame(2, (int) ForecastSnapshot::where('stay_date', '2027-03-15')->value('on_books'));
        $this->assertSame(90, ForecastSnapshot::count());

        // 40 past nights forecast at 1 room; 1 room was occupied on each.
        for ($d = 40; $d >= 1; $d--) {
            $night = Carbon::parse('2027-03-10')->subDays($d)->toDateString();
            $this->stay($night, Carbon::parse($night)->addDay()->toDateString(), 'completed', 1);
            ForecastSnapshot::create(['snapshot_date' => Carbon::parse($night)->subDays(10), 'stay_date' => $night, 'conservation_area_id' => $this->area->id,
                'accommodation_type_id' => $this->type->id, 'lead_days' => 10, 'capacity' => 10, 'on_books' => 0, 'forecast' => $d <= 20 ? 1 : 2, 'method' => 'pickup']);
        }
        $acc = app(Forecaster::class)->accuracy(collect([$this->type]), Carbon::parse('2027-03-10'));
        $lead = collect($acc['groups'])->firstWhere('label', '8–30 days ahead');
        $this->assertTrue($lead['scored']);
        $this->assertSame(40, $lead['n']);
        $this->assertSame(0.5, $lead['mae']);
        $this->assertSame(50.0, $lead['wape']);

        config(['occupancy.forecast.min_accuracy_samples' => 100]);
        $this->assertFalse(collect(app(Forecaster::class)->accuracy(collect([$this->type]), Carbon::parse('2027-03-10'))['groups'])->firstWhere('label', '8–30 days ahead')['scored']);
    }

    public function test_the_dashboard_shows_live_figures_to_permitted_users(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $this->stay('2027-03-10', '2027-03-12', 'confirmed', 4);
        $this->stay('2027-03-10', '2027-03-12', 'pending', 2);
        RateRoomType::create(['conservation_area_id' => $this->area->id, 'code' => 'DLX', 'name' => 'Deluxe', 'is_active' => true]);

        $this->actingAs($admin)->get(route('admin.occupancy.index'))->assertOk()
            ->assertSee('Occupancy tonight')->assertSee('40.0%')
            ->assertSee('4 of 10 operational rooms')
            ->assertSee('Deluxe (Danum)') // unlinked package room type is flagged
            ->assertSee('Forecast shows confirmed bookings only')
            ->assertSee('Superior Deluxe');

        foreach (['xlsx', 'pdf'] as $format) {
            $this->actingAs($admin)->get(route('admin.occupancy.export', ['format' => $format]))->assertOk();
        }
        foreach (['week', 'month', 'quarter', 'year'] as $g) {
            $this->actingAs($admin)->get(route('admin.occupancy.index', ['granularity' => $g, 'period' => '12m', 'horizon' => 365]))->assertOk();
        }
        $this->actingAs($admin)->get(route('admin.occupancy.index', ['from' => '2027-01-01', 'to' => '2027-02-15', 'h_from' => '2027-03-12', 'h_to' => '2027-05-01', 'cal' => '2027-04-01']))->assertOk();
    }

    public function test_users_only_see_their_own_areas_and_money_needs_finance(): void
    {
        $other = ConservationArea::factory()->create(['code' => 'MBCA', 'short_name' => 'Maliau', 'is_active' => true]);
        AccommodationType::factory()->create(['conservation_area_id' => $other->id, 'name' => 'Agathis Dormitory', 'total_units' => 5, 'is_active' => true]);

        $staff = User::factory()->create(['role' => 'admin']);
        $staff->areas()->attach($this->area->id);
        $page = $this->actingAs($staff)->get(route('admin.occupancy.index'))->assertOk()->assertSee('Superior Deluxe')->assertDontSee('Agathis Dormitory');
        $this->actingAs($staff)->get(route('admin.occupancy.index', ['area' => $other->id]))->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'user']))->get(route('admin.occupancy.index'))->assertStatus(403);
    }

    public function test_alert_thresholds_can_be_changed_and_are_checked(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $this->actingAs($admin)->post(route('admin.occupancy.settings'), ['high' => 75, 'near_full' => 85, 'full' => 100, 'low' => 25])
            ->assertSessionHasNoErrors();
        $this->assertSame(['high' => 75, 'near_full' => 85, 'full' => 100, 'low' => 25], OccupancyDashboard::thresholds());

        $this->actingAs($admin)->post(route('admin.occupancy.settings'), ['high' => 90, 'near_full' => 80, 'full' => 100, 'low' => 95])
            ->assertSessionHasErrors(['near_full', 'low']);
        $this->assertSame(75, AppSetting::get('occupancy.thresholds')['high']);
    }

    public function test_fully_booked_nights_raise_an_alert(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $this->stay('2027-03-15', '2027-03-19', 'confirmed', 10);

        $data = app(OccupancyDashboard::class)->build($admin, []);
        $titles = collect($data['alerts'])->pluck('title');
        $this->assertContains('Fully booked dates', $titles);
        $this->assertContains('Superior Deluxe fully booked', $titles);
    }

    public function test_linking_a_package_room_type_on_the_accommodation_form(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $room = RateRoomType::create(['conservation_area_id' => $this->area->id, 'code' => 'SUPDLX', 'name' => 'Superior Deluxe', 'is_active' => true]);
        $elsewhere = RateRoomType::create(['conservation_area_id' => ConservationArea::factory()->create()->id, 'code' => 'X', 'name' => 'Elsewhere', 'is_active' => true]);
        $form = ['conservation_area_id' => $this->area->id, 'name' => 'Superior Deluxe', 'type' => 'chalet', 'capacity' => 2, 'total_units' => 12, 'price_per_night' => 300];

        $this->actingAs($admin)->get(route('admin.accommodation-types.edit', $this->type))->assertOk()->assertSee('Package room type');
        $this->actingAs($admin)->put(route('admin.accommodation-types.update', $this->type), $form + ['rate_room_type_id' => $room->id])->assertSessionHasNoErrors();
        $this->assertSame($this->type->id, $room->fresh()->accommodation_type_id);

        $this->actingAs($admin)->put(route('admin.accommodation-types.update', $this->type), $form + ['rate_room_type_id' => $elsewhere->id])->assertSessionHasErrors('rate_room_type_id');
        $this->actingAs($admin)->put(route('admin.accommodation-types.update', $this->type), $form + ['rate_room_type_id' => ''])->assertSessionHasNoErrors();
        $this->assertNull($room->fresh()->accommodation_type_id);
    }
}
