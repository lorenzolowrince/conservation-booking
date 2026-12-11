<?php

namespace App\Http\Controllers\Admin\Rates;

use App\Exports\PackagePricesExport;
use App\Models\ConservationArea;
use App\Models\PackagePrice;
use App\Models\RateCard;
use App\Models\RateRoomType;
use App\Models\StayDuration;
use App\Services\PackagePriceGenerator;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

/** D7: the generated package price list: regenerate, override, export, print. */
class PackagePriceController extends RatesController
{
    public const OCCUPANCY = ['SINGLE' => 'Adult Single', 'TWIN' => 'Adult Twin-Sharing', 'KID' => 'Child (7-12)'];

    public function index(Request $request)
    {
        $card = $this->card($request);
        [$areas, $area] = $this->areaChoice($request);

        $changes = collect(session('regenerated', []))->where('conservation_area_id', $area?->id);
        $rooms = RateRoomType::where('conservation_area_id', $area?->id)->orderBy('sort_order')->get();
        $durations = StayDuration::orderBy('nights')->get();

        return view($request->boolean('print') ? 'admin.rates.package-prices-print' : 'admin.rates.package-prices',
            $this->viewData($request, $card, [
                'areas' => $areas,
                'area' => $area,
                'prices' => $this->filtered($request, $card, $area),
                'rooms' => $rooms,
                'durations' => $durations,
                'filters' => $request->only('market', 'room', 'stay'),
                'occupancy' => self::OCCUPANCY,
                'changes' => $changes->map(fn ($c) => $c + [
                    'room' => $rooms->firstWhere('id', $c['rate_room_type_id'])?->name,
                    'stay' => $durations->firstWhere('id', $c['stay_duration_id'])?->code,
                ]),
            ]));
    }

    public function regenerate(Request $request, PackagePriceGenerator $generator)
    {
        $card = $this->card($request);
        $this->authorizeEdit($request, $card);
        $area = ConservationArea::findOrFail($request->input('area'));

        $result = $generator->generate($card->id, $area->id);
        $this->logger->log($card->id, 'package_prices', $area->id, '(regenerated)', null,
            "{$result['count']} prices for {$area->code}, ".count($result['changes']).' total(s) changed');

        return redirect()->route('admin.rates.package-prices.index', ['card' => $card->id, 'area' => $area->id])
            ->with('success', "Regenerated {$result['count']} prices. ".count($result['changes']).' final total(s) changed.')
            ->with('regenerated', array_map(fn ($c) => $c + ['conservation_area_id' => $area->id], $result['changes']));
    }

    public function override(Request $request, PackagePrice $packagePrice)
    {
        $card = $packagePrice->rateCard;
        $this->authorizeEdit($request, $card);
        $data = $request->validate([
            'manual_override_total' => array_merge(['required'], Money::RULES),
            'override_reason' => ['required', 'string', 'max:255'],
        ], [], ['manual_override_total' => 'override amount', 'override_reason' => 'reason']);

        $changed = $this->logger->update($card->id, $packagePrice, [
            'manual_override_total' => Money::normalize($data['manual_override_total']),
            'override_reason' => $data['override_reason'],
        ]);

        return back()->with('success', $changed ? 'Override saved.' : 'No changes to save.');
    }

    public function clearOverride(Request $request, PackagePrice $packagePrice)
    {
        $card = $packagePrice->rateCard;
        $this->authorizeEdit($request, $card);
        $this->logger->update($card->id, $packagePrice, ['manual_override_total' => null, 'override_reason' => null]);

        return back()->with('success', 'Override removed; the generated total applies again.');
    }

    public function export(Request $request)
    {
        $card = $this->card($request);
        [, $area] = $this->areaChoice($request);
        $name = Str::slug("package-prices {$card->name} {$area?->code}").'.xlsx';

        return Excel::download(new PackagePricesExport($this->filtered($request, $card, $area), self::OCCUPANCY), $name);
    }

    private function filtered(Request $request, RateCard $card, ?ConservationArea $area)
    {
        return PackagePrice::with('roomType', 'stayDuration')
            ->where('rate_card_id', $card->id)->where('conservation_area_id', $area?->id)
            ->when($request->input('market'), fn ($q, $v) => $q->where('market', $v))
            ->when($request->input('room'), fn ($q, $v) => $q->where('rate_room_type_id', $v))
            ->when($request->input('stay'), fn ($q, $v) => $q->where('stay_duration_id', $v))
            ->get()
            ->sortBy(fn ($p) => [
                $p->market === 'LOCAL' ? 0 : 1, $p->roomType->sort_order, $p->stayDuration->nights,
                array_search($p->occupancy, array_keys(self::OCCUPANCY)),
            ])->values();
    }

    private function areaChoice(Request $request): array
    {
        $areas = $this->areas();
        $withRooms = RateRoomType::distinct()->pluck('conservation_area_id');
        $areas = $withRooms->isEmpty() ? $areas : $areas->whereIn('id', $withRooms)->values();

        return [$areas, $this->area($request, $areas)];
    }
}
