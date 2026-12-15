<?php

namespace Tests\Feature\VisitorRates;

use App\Models\ConservationArea;
use App\Models\DayVisitRate;
use App\Models\RateCard;
use Database\Seeders\ConservationAreaSeeder;
use Database\Seeders\VisitorRates2026Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VisitorRatesSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConservationAreaSeeder::class);
        $this->seed(VisitorRates2026Seeder::class);
    }

    public function test_seeds_every_row_of_the_2026_workbook(): void
    {
        $expected = [
            'rate_cards' => 1, 'booking_types' => 3, 'area_booking_types' => 17,
            'visitor_categories' => 12, 'stay_durations' => 3, 'rate_room_types' => 5,
            'rate_items' => 14, 'package_prices' => 78, 'package_item_rates' => 75,
            'day_visit_rates' => 25, 'customised_items' => 43, 'customised_item_rates' => 252, // 124 imported + CAT F and merged cells (CustomisedTour::backfill)
            'package_components' => 9, 'child_room_rules' => 10, 'add_on_items' => 7,
        ];

        foreach ($expected as $table => $count) {
            $this->assertSame($count, DB::table($table)->count(), $table);
        }

        $card = RateCard::sole();
        $this->assertSame(RateCard::ACTIVE, $card->status);
        $this->assertSame($card->id, RateCard::activeOn('2026-06-15')?->id);
        $this->assertNull(RateCard::activeOn('2027-01-01'));
    }

    public function test_running_twice_does_not_duplicate(): void
    {
        $this->seed(VisitorRates2026Seeder::class);

        $this->assertSame(1, RateCard::count());
        $this->assertSame(78, DB::table('package_prices')->count());
    }

    public function test_links_rates_to_existing_areas_by_code(): void
    {
        $this->assertSame(7, ConservationArea::count(), 'no areas created or duplicated');

        $rate = fn (string $area, string $category) => DayVisitRate::query()
            ->whereRelation('conservationArea', 'code', $area)
            ->whereRelation('visitorCategory', 'code', $category)
            ->sole();

        $icca = $rate('ICCA', 'ADULT');
        $this->assertSame('10.00', $icca->malaysian_rate);
        $this->assertSame('20.00', $icca->non_malaysian_rate);

        $this->assertTrue($rate('SCCA', 'CHILD_0_6')->isFree());

        $danum = ConservationArea::where('code', 'DVCA')->sole();
        $this->assertSame(['CUSTOMISED', 'PACKAGE'], $danum->bookingTypes->pluck('code')->sort()->values()->all());
        $this->assertSame(['SUPDLX', 'DLX', 'STD', 'HOSTEL', 'TENT'], $danum->rateRoomTypes->pluck('code')->all());
    }
}
