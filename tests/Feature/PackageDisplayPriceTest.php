<?php

namespace Tests\Feature;

use App\Models\ConservationArea;
use App\Models\Package;
use App\Models\PackagePrice;
use App\Models\RateCard;
use App\Models\RateRoomType;
use App\Models\StayDuration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PackageDisplayPriceTest extends TestCase
{
    use RefreshDatabase;

    private function area(string $code): ConservationArea
    {
        return ConservationArea::create([
            'name' => "$code Conservation Area", 'short_name' => $code, 'code' => $code, 'slug' => strtolower($code),
            'description' => 'Rainforest.', 'location' => 'Sabah', 'is_active' => true, 'is_featured' => true,
        ]);
    }

    private function package(ConservationArea $area, int $days, float $local, float $intl): Package
    {
        return Package::create([
            'conservation_area_id' => $area->id, 'name' => "{$days}-day {$area->code} trip", 'slug' => "{$area->code}-$days",
            'description' => 'Trip.', 'duration_days' => $days, 'price_per_person' => $local,
            'price_per_person_foreigner' => $intl, 'is_active' => true,
        ]);
    }

    private function price(RateCard $card, ConservationArea $area, RateRoomType $room, StayDuration $stay, string $market, string $occupancy, float $total, ?float $override = null): void
    {
        PackagePrice::create([
            'rate_card_id' => $card->id, 'conservation_area_id' => $area->id, 'market' => $market,
            'rate_room_type_id' => $room->id, 'stay_duration_id' => $stay->id, 'occupancy' => $occupancy,
            'compulsory_fee' => 0, 'experience_amount' => 0, 'room_amount' => 0, 'subtotal' => $total,
            'subtotal_rounded' => $total, 'sst_amount' => 0, 'ttx_amount' => 0, 'final_total' => $total,
            'manual_override_total' => $override, 'override_reason' => $override ? 'Promo' : null,
        ]);
    }

    private function priced(): array
    {
        $card = RateCard::create(['name' => 'Rates', 'year' => now()->year, 'valid_from' => now()->startOfYear(),
            'valid_to' => now()->endOfYear(), 'status' => RateCard::ACTIVE]);
        $area = $this->area('DVX');
        $room = RateRoomType::create(['conservation_area_id' => $area->id, 'code' => 'STD', 'name' => 'Standard']);
        $stay3 = StayDuration::firstOrCreate(['code' => '3D2N'], ['days' => 3, 'nights' => 2, 'is_active' => true]);
        $stay4 = StayDuration::firstOrCreate(['code' => '4D3N'], ['days' => 4, 'nights' => 3, 'is_active' => true]);

        $this->price($card, $area, $room, $stay3, 'LOCAL', 'SINGLE', 1414.80);
        $this->price($card, $area, $room, $stay3, 'LOCAL', 'TWIN', 1684.80);
        $this->price($card, $area, $room, $stay3, 'LOCAL', 'KID', 885.60);   // children never set the "from" price
        $this->price($card, $area, $room, $stay3, 'INTL', 'SINGLE', 2201.60);
        $this->price($card, $area, $room, $stay4, 'LOCAL', 'SINGLE', 2000, 1888); // an override counts

        return [$area, $card];
    }

    public function test_packages_in_areas_with_visitor_rates_show_the_rate_card_price(): void
    {
        [$area] = $this->priced();
        $three = $this->package($area, 3, 1200, 1600);
        $four = $this->package($area, 4, 2800, 3500);
        $five = $this->package($area, 5, 3000, 4000); // no 5D4N prices: cheapest stay offered

        $this->assertTrue($three->priced_from_rates);
        $this->assertSame(1414.80, $three->display_price);
        $this->assertSame(2201.60, $three->display_price_foreigner);
        $this->assertSame(1888.0, $four->display_price);
        $this->assertSame(1414.80, $five->display_price);

        $this->get(route('areas.show', $area->slug))
            ->assertOk()->assertSee('RM 1,415')->assertSee('RM 2,202')->assertSee('Varies by room type')
            ->assertDontSee('RM 1,200');
    }

    public function test_other_areas_keep_the_package_price(): void
    {
        $this->priced();
        $area = $this->area('SCX');
        $pkg = $this->package($area, 2, 580, 780);

        $this->assertFalse($pkg->priced_from_rates);
        $this->assertSame(580.0, $pkg->display_price);
        $this->assertSame(780.0, $pkg->display_price_foreigner);
        $this->get(route('areas.show', $area->slug))->assertOk()->assertSee('RM 580')->assertDontSee('Varies by room type');
    }

    public function test_area_page_package_prices_follow_visitor_rates(): void
    {
        [$area] = $this->priced();
        $this->package($area, 3, 1200, 1600);

        $this->get(route('areas.show', $area->slug))->assertOk()->assertSee('RM 1,415')->assertDontSee('RM 1,200');
    }

    public function test_a_draft_card_is_not_shown(): void
    {
        [$area, $card] = $this->priced();
        $card->update(['status' => 'DRAFT']);
        $pkg = $this->package($area, 3, 1200, 1600);

        $this->assertFalse($pkg->priced_from_rates);
        $this->assertSame(1200.0, $pkg->display_price);
    }
}
