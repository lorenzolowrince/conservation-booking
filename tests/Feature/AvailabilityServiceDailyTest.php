<?php

namespace Tests\Feature;

use App\Models\AccommodationType;
use App\Models\AvailabilityBlock;
use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\Package;
use App\Models\User;
use App\Services\AvailabilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * dailyAvailability() is a batched re-implementation of checkAvailability()
 * for single nights. This pins the two together: for every day in a busy
 * window, every party size, and every resource combination, they must agree.
 */
class AvailabilityServiceDailyTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_availability_matches_per_night_check(): void
    {
        $area = ConservationArea::factory()->create();
        $package = Package::factory()->create(['conservation_area_id' => $area->id, 'daily_capacity' => 10]);
        $uncapped = Package::factory()->create(['conservation_area_id' => $area->id, 'daily_capacity' => null]);
        $acc = AccommodationType::factory()->create(['conservation_area_id' => $area->id, 'total_units' => 3, 'capacity' => 4]);

        $from = Carbon::today()->addDays(10);
        $d = fn (int $offset) => $from->copy()->addDays($offset)->toDateString();
        $book = fn (array $attrs) => Booking::factory()->create($attrs + ['conservation_area_id' => $area->id, 'num_children' => 0]);

        // Package: overlapping multi-night stays, a back-to-back pair, and ignored statuses.
        $book(['package_id' => $package->id, 'check_in_date' => $d(1), 'check_out_date' => $d(4), 'num_adults' => 6, 'status' => 'confirmed']);
        $book(['package_id' => $package->id, 'check_in_date' => $d(2), 'check_out_date' => $d(3), 'num_adults' => 3, 'num_children' => 1, 'status' => 'pending']);
        $book(['package_id' => $package->id, 'check_in_date' => $d(4), 'check_out_date' => $d(6), 'num_adults' => 9, 'status' => 'confirmed']);
        $book(['package_id' => $package->id, 'check_in_date' => $d(1), 'check_out_date' => $d(9), 'num_adults' => 10, 'status' => 'cancelled']);
        $book(['package_id' => $package->id, 'check_in_date' => $d(-3), 'check_out_date' => $d(1), 'num_adults' => 10, 'status' => 'confirmed']);

        // Accommodation: units are ceil(pax / 4).
        $book(['accommodation_type_id' => $acc->id, 'check_in_date' => $d(5), 'check_out_date' => $d(8), 'num_adults' => 5, 'status' => 'confirmed']);
        $book(['accommodation_type_id' => $acc->id, 'check_in_date' => $d(6), 'check_out_date' => $d(7), 'num_adults' => 4, 'status' => 'pending']);

        $admin = User::factory()->create();
        AvailabilityBlock::create(['package_id' => $package->id, 'start_date' => $d(12), 'end_date' => $d(13), 'reason' => 'x', 'created_by' => $admin->id]);
        AvailabilityBlock::create(['accommodation_type_id' => $acc->id, 'start_date' => $d(15), 'end_date' => $d(15), 'reason' => 'x', 'created_by' => $admin->id]);

        $service = app(AvailabilityService::class);
        $to = $from->copy()->addDays(20);

        $combos = [
            [$package->id, null],
            [$uncapped->id, null],
            [null, $acc->id],
            [$package->id, $acc->id],
        ];

        foreach ($combos as [$packageId, $accId]) {
            foreach ([1, 2, 4, 5, 9, 11] as $pax) {
                $daily = $service->dailyAvailability($packageId, $accId, $from->copy(), $to->copy(), $pax);
                $this->assertCount(20, $daily);

                for ($day = $from->copy(); $day->lt($to); $day->addDay()) {
                    $expected = $service->checkAvailability([
                        'package_id' => $packageId,
                        'accommodation_type_id' => $accId,
                        'check_in_date' => $day->toDateString(),
                        'check_out_date' => $day->copy()->addDay()->toDateString(),
                        'num_adults' => $pax,
                        'num_children' => 0,
                    ]);
                    $actual = $daily[$day->toDateString()];
                    $where = "pkg={$packageId} acc={$accId} pax={$pax} day={$day->toDateString()}";

                    $this->assertSame($expected->available, $actual->available, $where);
                    $this->assertSame($expected->blocked, $actual->blocked, $where);
                    $this->assertEquals($expected->package, $actual->package, $where);
                    $this->assertEquals($expected->accommodation, $actual->accommodation, $where);
                }
            }
        }
    }

    public function test_calendar_endpoint_uses_a_fixed_number_of_queries(): void
    {
        $area = ConservationArea::factory()->create();
        $package = Package::factory()->create(['conservation_area_id' => $area->id, 'daily_capacity' => 10]);
        $month = now()->addMonthNoOverflow()->format('Y-m');

        \DB::enableQueryLog();
        $this->getJson("/booking/calendar?package_id={$package->id}&month={$month}&months=2&num_adults=2")->assertOk();
        $queries = count(\DB::getQueryLog());

        // Previously ~3 queries per day (180+ for two months).
        $this->assertLessThan(10, $queries);
    }
}
