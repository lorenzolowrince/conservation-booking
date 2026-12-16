<?php

namespace App\Services\Rates;

use App\Models\RateCard;
use App\Services\PackagePriceGenerator;
use Illuminate\Support\Facades\DB;

/**
 * Loads published per-person package prices (and the add-ons on the same
 * cards) from database/seeders/data/published_rates_2026.php onto a rate
 * card, then regenerates that card's package prices for the areas.
 * Existing rows are updated, never duplicated, so it can be run again.
 */
class PublishedRates
{
    public function __construct(private PackagePriceGenerator $generator) {}

    /** @return array<string, int> area code => package prices generated */
    public function apply(RateCard $card, ?array $data = null): array
    {
        $data ??= require database_path('seeders/data/published_rates_2026.php');
        $areas = DB::table('conservation_areas')->whereIn('code', array_keys($data))->pluck('id', 'code');
        $stays = DB::table('stay_durations')->pluck('id', 'code');
        $done = [];

        DB::transaction(function () use ($card, $data, $areas, $stays, &$done) {
            foreach ($data as $code => $area) {
                $areaId = $areas[$code] ?? null;
                if (! $areaId) {
                    continue;
                }

                $roomIds = [];
                $sort = 0;
                foreach ($area['rooms'] as $roomCode => [$name, $single, $twin]) {
                    DB::table('rate_room_types')->updateOrInsert(
                        ['conservation_area_id' => $areaId, 'code' => $roomCode],
                        ['name' => $name, 'allow_single' => $single, 'allow_twin' => $twin, 'sort_order' => ++$sort, 'is_active' => true],
                    );
                    $roomIds[$roomCode] = DB::table('rate_room_types')->where('conservation_area_id', $areaId)->where('code', $roomCode)->value('id');
                }

                foreach ($area['prices'] as $market => $rooms) {
                    foreach ($rooms as $roomCode => $byStay) {
                        foreach ($byStay as $stayCode => $prices) {
                            foreach (array_combine(['SINGLE', 'TWIN', 'KID'], $prices) as $occupancy => $price) {
                                if ($price === null || ! isset($stays[$stayCode])) {
                                    continue;
                                }
                                DB::table('published_package_rates')->updateOrInsert(
                                    ['rate_card_id' => $card->id, 'conservation_area_id' => $areaId, 'market' => $market,
                                        'rate_room_type_id' => $roomIds[$roomCode], 'stay_duration_id' => $stays[$stayCode], 'occupancy' => $occupancy],
                                    ['price' => number_format($price, 2, '.', ''), 'add_tourism_tax' => $area['tourism_tax']],
                                );
                            }
                        }
                    }
                }

                foreach ($area['add_ons'] ?? [] as $addCode => [$name, $my, $intl, $unit, $minPax, $maxPax, $minDays]) {
                    DB::table('add_on_items')->updateOrInsert(
                        ['rate_card_id' => $card->id, 'conservation_area_id' => $areaId, 'code' => $addCode],
                        ['name' => $name, 'malaysian_rate' => $my, 'non_malaysian_rate' => $intl, 'unit' => $unit,
                            'min_pax' => $minPax, 'max_pax' => $maxPax, 'min_days' => $minDays, 'is_active' => true],
                    );
                }

                $done[$code] = $this->generator->generate($card->id, $areaId)['count'];
            }
        });

        return $done;
    }
}
