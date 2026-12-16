<?php

namespace Tests\Feature\VisitorRates;

use App\Models\AddOnItem;
use App\Models\ConservationArea;
use App\Models\PackagePrice;
use App\Models\RateCard;
use App\Models\RateRoomType;
use App\Services\PackagePriceGenerator;
use App\Services\Rates\PublishedRates;
use App\Services\Rates\RateCardCloner;
use Database\Seeders\ConservationAreaSeeder;
use Database\Seeders\VisitorRates2026Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Maliau Basin and Imbak Canyon priced from their published rate cards (docs/visitor-rates.md). */
class PublishedRatesTest extends TestCase
{
    use RefreshDatabase;

    private RateCard $card;
    private ConservationArea $maliau;
    private ConservationArea $imbak;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-01 09:00:00');
        $this->seed(ConservationAreaSeeder::class);
        $this->seed(VisitorRates2026Seeder::class);
        $this->card = RateCard::firstOrFail();
        $this->maliau = ConservationArea::where('code', 'MBCA')->firstOrFail();
        $this->imbak = ConservationArea::where('code', 'ICCA')->firstOrFail();
        app(PublishedRates::class)->apply($this->card);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function room(ConservationArea $area, string $code): RateRoomType
    {
        return RateRoomType::where('conservation_area_id', $area->id)->where('code', $code)->firstOrFail();
    }

    private function quote(ConservationArea $area, string $room, array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->getJson(route('booking.quote', array_merge([
            'conservation_area_id' => $area->id, 'booking_type' => 'package',
            'rate_room_type_id' => $this->room($area, $room)->id,
            'check_in_date' => '2026-07-10', 'check_out_date' => '2026-07-12', // 3D2N
            'pax_single' => 0, 'pax_twin' => 2, 'pax_child' => 0, 'pax_infant' => 0,
            'contact_nationality' => 'Malaysian',
        ], $extra)));
    }

    public function test_every_published_price_is_loaded_with_sst_and_tourism_tax(): void
    {
        $this->assertSame(84, PackagePrice::where('conservation_area_id', $this->maliau->id)->count());
        $this->assertSame(90, PackagePrice::where('conservation_area_id', $this->imbak->id)->count());

        $price = fn (ConservationArea $a, string $market, string $room, string $occ) => PackagePrice::where([
            'rate_card_id' => $this->card->id, 'conservation_area_id' => $a->id, 'market' => $market,
            'rate_room_type_id' => $this->room($a, $room)->id, 'stay_duration_id' => DB::table('stay_durations')->where('code', '3D2N')->value('id'),
            'occupancy' => $occ,
        ])->firstOrFail();

        // Maliau Master Room 3D2N single, Malaysian: 2,050 + 8% SST.
        $p = $price($this->maliau, 'LOCAL', 'MASTER', 'SINGLE');
        $this->assertEquals([2050, 164, 0, 2214], [(float) $p->subtotal, (float) $p->sst_amount, (float) $p->ttx_amount, (float) $p->final_total]);
        // Non-Malaysian alone in the room adds tourism tax RM10 x 2 nights at Maliau.
        $p = $price($this->maliau, 'INTL', 'MASTER', 'SINGLE');
        $this->assertEquals([2450, 196, 20, 2666], [(float) $p->subtotal, (float) $p->sst_amount, (float) $p->ttx_amount, (float) $p->final_total]);
        // Tourism tax is per room: two sharing pay half each, a child sharing pays none.
        $this->assertEquals(10, (float) $price($this->maliau, 'INTL', 'MASTER', 'TWIN')->ttx_amount);
        $this->assertEquals(0, (float) $price($this->maliau, 'INTL', 'MASTER', 'KID')->ttx_amount);
        // The Imbak card has no tourism tax.
        $p = $price($this->imbak, 'INTL', 'CAMP', 'SINGLE');
        $this->assertEquals([1082, 86.56, 0, 1168.56], [(float) $p->subtotal, (float) $p->sst_amount, (float) $p->ttx_amount, (float) $p->final_total]);
        // Dormitories have one per-person price: no twin or child row.
        $this->assertFalse(PackagePrice::where('rate_room_type_id', $this->room($this->maliau, 'HOSTEL')->id)->whereIn('occupancy', ['TWIN', 'KID'])->exists());

        // Running it again changes nothing.
        app(PublishedRates::class)->apply($this->card);
        $this->assertSame(84, PackagePrice::where('conservation_area_id', $this->maliau->id)->count());
    }

    public function test_bookings_are_priced_from_the_published_card(): void
    {
        // 2 adults twin sharing, Maliau Deluxe Room (Chalet) 3D2N: 2 x (1,400 + 112) = 3,024.
        $this->quote($this->maliau, 'DELUXE')->assertOk()
            ->assertJson(['method' => 'rate_card', 'total' => 3024])
            ->assertJsonPath('lines.0.unit_price', 1512);

        // A dormitory is booked per person, not twin sharing.
        $this->quote($this->maliau, 'HOSTEL')->assertStatus(422);
        $this->quote($this->maliau, 'HOSTEL', ['pax_single' => 2, 'pax_twin' => 0])->assertOk()
            ->assertJsonPath('lines.0.unit_price', 1242); // 1,150 + 8%
    }

    public function test_per_trip_and_per_day_add_ons(): void
    {
        $transfer = AddOnItem::where('conservation_area_id', $this->imbak->id)->where('code', 'PRIV_4WD')->firstOrFail();
        $ranger = AddOnItem::where('conservation_area_id', $this->imbak->id)->where('code', 'PRIVATE_RANGER')->firstOrFail();

        // Imbak Standard Resthouse twin 3D2N: 2 x (1,530 + 122.40) = 3,304.80; + 4WD return 700 + ranger 2 days 500.
        $this->quote($this->imbak, 'STD_RH', ['addons' => [$transfer->id => 1, $ranger->id => 2]])->assertOk()
            ->assertJson(['total' => 4504.8])
            ->assertJsonFragment(['description' => 'Private 4WD Transfer, return Kg Imbak – ICSC (max 4 guests) (per trip)', 'amount' => 700])
            ->assertJsonFragment(['description' => 'Private Ranger (per day, for the group) (per day)', 'amount' => 500]);

        $this->quote($this->imbak, 'STD_RH', ['addons' => [$transfer->id => 2]])->assertStatus(422);
        $this->quote($this->imbak, 'STD_RH', ['addons' => [$ranger->id => 1]])->assertStatus(422);  // minimum 2 days
        $this->quote($this->imbak, 'STD_RH', ['addons' => [$ranger->id => 4]])->assertStatus(422);  // a 3-day stay
    }

    public function test_cloning_a_card_keeps_the_published_prices(): void
    {
        $copy = app(RateCardCloner::class)->clone($this->card, ['name' => 'Visitor Rates 2027', 'year' => 2027,
            'valid_from' => '2027-01-01', 'valid_to' => '2027-12-31'], 0);

        $this->assertSame(84, PackagePrice::where('rate_card_id', $copy->id)->where('conservation_area_id', $this->maliau->id)->count());
        $this->assertContains($this->imbak->id, PackagePriceGenerator::pricedAreas($copy->id)->all());
    }

    public function test_area_pages_show_trekking_prices_terms_and_the_filming_page(): void
    {
        $this->get(route('areas.show', $this->maliau->slug))->assertOk()
            ->assertSee('Trekking package: Lost World of Sabah')->assertSee('RM 2,990')
            ->assertSee('Payment and cancellation policy')->assertSee('50% non-refundable')
            ->assertSee('Insurance for trekking packages')->assertSee(route('filming'));

        $this->get(route('areas.show', $this->imbak->slug))->assertOk()
            ->assertDontSee('Lost World of Sabah')->assertSee(route('filming'));

        $this->get(route('filming'))->assertOk()->assertSee('Documentary film')->assertSee('RM 50,000 per film')
            ->assertSee('damai.secretariat@gmail.com')->assertDontSee('2024');
    }
}
