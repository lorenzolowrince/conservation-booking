<?php

namespace Tests\Feature\VisitorRates;

use App\Models\ConservationArea;
use App\Models\PackageItemRate;
use App\Models\PackagePrice;
use App\Models\RateCard;
use App\Models\RateRoomType;
use App\Services\PackagePriceGenerator;
use Database\Seeders\ConservationAreaSeeder;
use Database\Seeders\VisitorRates2026Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PackagePriceGeneratorTest extends TestCase
{
    use RefreshDatabase;

    private const AMOUNTS = [
        'compulsory_fee', 'experience_amount', 'room_amount', 'subtotal',
        'subtotal_rounded', 'sst_amount', 'ttx_amount', 'final_total',
    ];

    private RateCard $card;

    private ConservationArea $danum;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConservationAreaSeeder::class);
        $this->seed(VisitorRates2026Seeder::class);
        $this->card = RateCard::sole();
        $this->danum = ConservationArea::where('code', 'DVCA')->sole();
    }

    private function generate(): array
    {
        return app(PackagePriceGenerator::class)->generate($this->card->id, $this->danum->id);
    }

    private function price(string $market, string $room, string $stay, string $occupancy): PackagePrice
    {
        return PackagePrice::query()
            ->where('rate_card_id', $this->card->id)
            ->where('market', $market)
            ->where('occupancy', $occupancy)
            ->whereRelation('roomType', 'code', $room)
            ->whereRelation('stayDuration', 'code', $stay)
            ->sole();
    }

    /**
     * E1: compulsory, experience, room, pre-tax rounded, SST, TTX, final. Tourism
     * tax is per room (the workbook charged it per guest): twin sharers pay half,
     * a child on a mattress in the adults' room none.
     */
    public static function excelRows(): array
    {
        return [
            ['LOCAL', 'SUPDLX', '3D2N', 'SINGLE', '35.00', '1278.90', '604.80', '1920.00', '153.60', '0.00', '2073.60'],
            ['LOCAL', 'DLX', '4D3N', 'TWIN', '35.00', '1803.90', '379.58', '2220.00', '177.60', '0.00', '2397.60'],
            ['LOCAL', 'STD', '5D4N', 'KID', '15.00', '1489.95', '315.00', '1820.00', '145.60', '0.00', '1965.60'],
            ['LOCAL', 'HOSTEL', '3D2N', 'SINGLE', '35.00', '1184.40', '197.40', '1420.00', '113.60', '0.00', '1533.60'],
            ['LOCAL', 'TENT', '4D3N', 'KID', '15.00', '1061.55', '37.80', '1120.00', '89.60', '0.00', '1209.60'],
            ['INTL', 'SUPDLX', '3D2N', 'SINGLE', '60.00', '1967.70', '1400.70', '3430.00', '274.40', '20.00', '3724.40'],
            ['INTL', 'DLX', '4D3N', 'TWIN', '60.00', '2741.55', '782.78', '3590.00', '287.20', '15.00', '3892.20'],
            ['INTL', 'STD', '5D4N', 'KID', '60.00', '2310.00', '520.80', '2900.00', '232.00', '0.00', '3132.00'],
            ['INTL', 'HOSTEL', '3D2N', 'SINGLE', '60.00', '1857.45', '287.70', '2210.00', '176.80', '20.00', '2406.80'],
            ['INTL', 'TENT', '4D3N', 'KID', '60.00', '1778.70', '132.30', '1980.00', '158.40', '30.00', '2168.40'],
        ];
    }

    #[DataProvider('excelRows')]
    public function test_generator_reproduces_the_excel(string $market, string $room, string $stay, string $occ,
        string $compulsory, string $experience, string $roomAmount, string $rounded, string $sst, string $ttx, string $final): void
    {
        PackagePrice::query()->delete(); // prove the values come from the generator, not the seed
        $this->generate();

        $p = $this->price($market, $room, $stay, $occ);
        $this->assertSame(
            [$compulsory, $experience, $roomAmount, $rounded, $sst, $ttx, $final],
            [$p->compulsory_fee, $p->experience_amount, $p->room_amount, $p->subtotal_rounded, $p->sst_amount, $p->ttx_amount, $p->final_total],
        );
    }

    public function test_regenerating_gives_exactly_the_seeded_78_rows(): void
    {
        $snapshot = fn () => PackagePrice::orderBy('id')->get()
            ->mapWithKeys(fn ($p) => ["{$p->market}|{$p->rate_room_type_id}|{$p->stay_duration_id}|{$p->occupancy}" => $p->only(self::AMOUNTS)])
            ->sortKeys()->all();

        $seeded = $snapshot();
        $this->assertCount(78, $seeded);

        $result = $this->generate();

        $this->assertSame(78, $result['count']);
        $this->assertSame([], $result['changes']);
        $this->assertSame($seeded, $snapshot());
    }

    public function test_hostel_and_tented_camp_have_no_twin_sharing(): void
    {
        $this->generate();

        $twinRooms = PackagePrice::where('occupancy', 'TWIN')->with('roomType')->get()->pluck('roomType.code')->unique()->sort()->values()->all();
        $this->assertSame(['DLX', 'STD', 'SUPDLX'], $twinRooms);
    }

    /** E2: a rate change flows through to the price list. */
    public function test_breakfast_change_propagates(): void
    {
        PackageItemRate::where('market', 'LOCAL')
            ->whereRelation('rateItem', 'code', 'BREAKFAST')
            ->whereNull('rate_room_type_id')
            ->sole()
            ->update(['adult_rate' => 60]);

        $result = $this->generate();

        $this->assertSame('2084.40', $this->price('LOCAL', 'SUPDLX', '3D2N', 'SINGLE')->final_total);
        // The Tented Camp has its own Breakfast rate, so its prices must not move.
        $this->assertSame('1414.80', $this->price('LOCAL', 'TENT', '3D2N', 'SINGLE')->final_total);
        $this->assertNotEmpty($result['changes']);
        $this->assertContains('2073.60', array_column($result['changes'], 'old_total'));
    }

    public function test_manual_override_survives_regeneration(): void
    {
        $this->price('LOCAL', 'SUPDLX', '3D2N', 'SINGLE')
            ->update(['manual_override_total' => 2000, 'override_reason' => 'Launch promotion']);

        $this->generate();

        $p = $this->price('LOCAL', 'SUPDLX', '3D2N', 'SINGLE');
        $this->assertSame('2000.00', $p->manual_override_total);
        $this->assertSame('Launch promotion', $p->override_reason);
        $this->assertSame('2073.60', $p->final_total);
        $this->assertSame('2000.00', $p->payable());
    }

    public function test_inactive_room_type_prices_are_removed(): void
    {
        RateRoomType::where('code', 'TENT')->update(['is_active' => false]);

        $result = $this->generate();

        $this->assertSame(66, $result['count']);
        $this->assertSame(66, PackagePrice::count());
    }

    public function test_charge_settings_are_used(): void
    {
        $this->card->update(['sst_pct' => 6, 'round_up_to' => 1, 'ttx_per_night_intl' => 15]);

        $this->generate();

        // LOCAL SUPDLX 3D2N SINGLE: subtotal 1918.70 -> rounded up to RM1 = 1919.00; SST 6% = 115.14.
        $p = $this->price('LOCAL', 'SUPDLX', '3D2N', 'SINGLE');
        $this->assertSame(['1919.00', '115.14', '2034.14'], [$p->subtotal_rounded, $p->sst_amount, $p->final_total]);
        $this->assertSame('30.00', $this->price('INTL', 'SUPDLX', '3D2N', 'SINGLE')->ttx_amount);
    }

    public function test_artisan_command_accepts_area_code(): void
    {
        PackagePrice::query()->delete();

        $this->artisan('rates:generate', ['rateCardId' => $this->card->id, 'area' => 'DVCA', '--force' => true])
            ->expectsOutputToContain('Generated 78 package prices for DVCA')
            ->assertSuccessful();

        $this->assertSame(78, PackagePrice::count());
    }

    public function test_artisan_command_asks_before_changing_an_active_card(): void
    {
        $this->artisan('rates:generate', ['rateCardId' => $this->card->id, 'area' => $this->danum->id])
            ->expectsConfirmation('"Visitor Rates 2026" is ACTIVE: guests are booking at these prices. Regenerate anyway?', 'no')
            ->assertFailed();
    }
}
