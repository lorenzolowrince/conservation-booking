<?php

namespace App\Services\Rates;

use App\Models\ConservationArea;
use App\Models\Package;
use App\Models\PackagePrice;
use App\Models\RateCard;
use Illuminate\Support\Carbon;

/**
 * The "from" prices the website shows for packages.
 *
 * Where an area has Package Prices on the rate card in use today (Visitor
 * Rates), the website shows the cheapest adult price for the package's stay
 * length, the same figure the booking form charges. Otherwise it falls back to
 * the price typed on the package in Packages & Experiences.
 */
class PackageDisplayPrices
{
    private bool $cardLoaded = false;

    private ?RateCard $card = null;

    /** @var array<int, array<int, array{LOCAL?: float, INTL?: float}>> area id => stay days => market => price */
    private array $byArea = [];

    /** The card in use today, else the next ACTIVE card to start. */
    public function card(): ?RateCard
    {
        if (! $this->cardLoaded) {
            $today = Carbon::today();
            $this->card = RateCard::activeOn($today)
                ?? RateCard::where('status', RateCard::ACTIVE)->whereDate('valid_from', '>', $today)->orderBy('valid_from')->first();
            $this->cardLoaded = true;
        }

        return $this->card;
    }

    /** @return array{local: ?float, intl: ?float, from_rates: bool} */
    public function for(Package $package): array
    {
        $stays = $this->areaPrices((int) $package->conservation_area_id);
        if ($stays !== []) {
            // Prefer the stay that matches the package (3 days = 3D2N); else the cheapest stay offered.
            $pick = fn (string $market) => $stays[(int) $package->duration_days][$market]
                ?? collect($stays)->pluck($market)->filter()->min();

            return ['local' => $pick('LOCAL'), 'intl' => $pick('INTL'), 'from_rates' => true];
        }

        return [
            'local' => $package->price_per_person === null ? null : (float) $package->price_per_person,
            'intl' => $package->price_per_person_foreigner === null ? null : (float) $package->price_per_person_foreigner,
            'from_rates' => false,
        ];
    }

    /** The lowest Malaysian price among the area's active packages. */
    public function areaFrom(ConservationArea $area): ?float
    {
        $packages = $area->relationLoaded('packages')
            ? $area->packages->where('is_active', true)
            : $area->packages()->where('is_active', true)->get();

        return $packages->map(fn (Package $p) => $this->for($p)['local'])->filter()->min();
    }

    private function areaPrices(int $areaId): array
    {
        if (array_key_exists($areaId, $this->byArea)) {
            return $this->byArea[$areaId];
        }

        $prices = [];
        if ($card = $this->card()) {
            $rows = PackagePrice::query()
                ->join('stay_durations', 'stay_durations.id', '=', 'package_prices.stay_duration_id')
                ->join('rate_room_types', 'rate_room_types.id', '=', 'package_prices.rate_room_type_id')
                ->where('package_prices.rate_card_id', $card->id)
                ->where('package_prices.conservation_area_id', $areaId)
                ->whereIn('package_prices.occupancy', ['SINGLE', 'TWIN'])
                ->where('rate_room_types.is_active', true)
                ->where('stay_durations.is_active', true)
                ->get(['stay_durations.days', 'package_prices.market', 'package_prices.final_total', 'package_prices.manual_override_total']);

            foreach ($rows as $row) {
                $value = (float) $row->payable();
                $current = $prices[(int) $row->days][$row->market] ?? null;
                if ($current === null || $value < $current) {
                    $prices[(int) $row->days][$row->market] = $value;
                }
            }
        }

        return $this->byArea[$areaId] = $prices;
    }
}
