<?php

namespace App\Http\Controllers\Admin\Rates;

use App\Models\ChildRoomRule;
use App\Models\ConservationArea;
use App\Models\PackageItemRate;
use App\Models\RateCard;
use App\Models\RateItem;
use App\Models\RateRoomType;
use App\Models\StayDuration;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * D5: package item rates for one area and market. Room rates per room type
 * and stay length (with the child room rule), and the other items with
 * their room-type / stay-length specific overrides.
 */
class PackageItemRateController extends RatesController
{
    public const MARKETS = ['LOCAL' => 'Malaysian (Local)', 'INTL' => 'International'];

    public function index(Request $request)
    {
        $card = $this->card($request);
        $areas = $this->packageAreas();
        $area = $this->area($request, $areas);
        $market = $this->market($request);
        $roomItem = RateItem::where('code', 'ROOM')->first();

        $rates = PackageItemRate::with('rateItem', 'roomType', 'stayDuration')
            ->where('rate_card_id', $card->id)->where('conservation_area_id', $area?->id)->where('market', $market)
            ->get();

        $roomRates = [];
        foreach ($rates->where('rate_item_id', $roomItem?->id) as $r) {
            $roomRates[$r->rate_room_type_id][$r->stay_duration_id] = $r;
        }

        // Other items, grouped; each item's general row first, then its overrides.
        $items = RateItem::where('code', '!=', 'ROOM')->orderBy('id')->get();
        $groups = [];
        foreach ($items as $item) {
            $rows = $rates->where('rate_item_id', $item->id)
                ->sortBy(fn ($r) => [$r->rate_room_type_id !== null, $r->stay_duration_id !== null, $r->roomType?->sort_order, $r->stay_duration_id])
                ->values();
            $groups[$item->item_group][] = ['item' => $item, 'rows' => $rows];
        }

        return view('admin.rates.package-rates', $this->viewData($request, $card, [
            'areas' => $areas,
            'area' => $area,
            'market' => $market,
            'markets' => self::MARKETS,
            'rooms' => RateRoomType::where('conservation_area_id', $area?->id)->orderBy('sort_order')->get(),
            'durations' => StayDuration::orderBy('nights')->get(),
            'roomRates' => $roomRates,
            'childRules' => ChildRoomRule::where('rate_card_id', $card->id)->where('conservation_area_id', $area?->id)
                ->where('market', $market)->pluck('basis', 'rate_room_type_id'),
            'groups' => $groups,
            'items' => $items,
        ]));
    }

    public function update(Request $request)
    {
        $card = $this->card($request);
        $this->authorizeEdit($request, $card);
        $area = ConservationArea::findOrFail($request->input('area'));
        $market = $this->market($request);

        $money = array_merge(['nullable'], Money::RULES);
        $request->validate([
            'room' => ['array'],
            'room.*.*.adult' => $money,
            'room.*.*.child' => $money,
            'child_rule' => ['array'],
            'child_rule.*' => ['required', Rule::in(ChildRoomRule::BASES)],
            'rates' => ['array'],
            'rates.*.adult_rate' => array_merge(['required'], Money::RULES),
            'rates.*.child_rate' => array_merge(['required'], Money::RULES),
        ], [], [
            'room.*.*.adult' => 'adult room rate', 'room.*.*.child' => 'child room rate',
            'rates.*.adult_rate' => 'adult rate', 'rates.*.child_rate' => 'child rate',
        ]);

        $changed = DB::transaction(function () use ($request, $card, $area, $market) {
            $changed = 0;
            $roomItem = RateItem::where('code', 'ROOM')->firstOrFail();
            $rooms = RateRoomType::where('conservation_area_id', $area->id)->pluck('id')->all();
            $durations = StayDuration::pluck('id')->all();

            foreach ($request->input('room', []) as $roomId => $byDuration) {
                if (! in_array((int) $roomId, $rooms, true)) {
                    continue;
                }
                foreach ($byDuration as $durId => $in) {
                    if (! in_array((int) $durId, $durations, true)) {
                        continue;
                    }
                    $adult = Money::normalize($in['adult'] ?? null);
                    $child = Money::normalize($in['child'] ?? null);
                    $row = PackageItemRate::firstWhere([
                        'rate_card_id' => $card->id, 'conservation_area_id' => $area->id, 'market' => $market,
                        'rate_item_id' => $roomItem->id, 'rate_room_type_id' => $roomId, 'stay_duration_id' => $durId,
                    ]);

                    if ($adult === null && $child === null) {
                        if ($row) { // both cells cleared: the room is not sold for this stay length
                            $this->logger->deleted($card->id, $row, "Room {$row->adult_rate} / {$row->child_rate}");
                            $row->delete();
                            $changed++;
                        }

                        continue;
                    }

                    if ($row) {
                        $changed += $this->logger->update($card->id, $row, ['adult_rate' => $adult ?? '0.00', 'child_rate' => $child ?? '0.00']);
                    } else {
                        $row = PackageItemRate::create([
                            'rate_card_id' => $card->id, 'conservation_area_id' => $area->id, 'market' => $market,
                            'rate_item_id' => $roomItem->id, 'rate_room_type_id' => $roomId, 'stay_duration_id' => $durId,
                            'adult_rate' => $adult ?? '0.00', 'child_rate' => $child ?? '0.00',
                        ]);
                        $this->logger->created($card->id, $row, "Room {$row->adult_rate} / {$row->child_rate}");
                        $changed++;
                    }
                }
            }

            foreach ($request->input('child_rule', []) as $roomId => $basis) {
                if (! in_array((int) $roomId, $rooms, true)) {
                    continue;
                }
                $rule = ChildRoomRule::firstOrNew([
                    'rate_card_id' => $card->id, 'conservation_area_id' => $area->id,
                    'market' => $market, 'rate_room_type_id' => $roomId,
                ]);
                if (! $rule->exists) {
                    $rule->fill(['basis' => $basis])->save();
                    $this->logger->created($card->id, $rule, "Child room charge {$basis}");
                    $changed++;
                } else {
                    $changed += $this->logger->update($card->id, $rule, ['basis' => $basis]);
                }
            }

            $ids = array_keys($request->input('rates', []));
            foreach ($this->scope($card, $area->id, $market)->whereIn('id', $ids)->get() as $row) {
                $in = $request->input("rates.{$row->id}");
                $changed += $this->logger->update($card->id, $row, [
                    'adult_rate' => Money::normalize($in['adult_rate']),
                    'child_rate' => Money::normalize($in['child_rate']),
                ]);
            }

            return $changed;
        });

        return back()->with('success', $changed
            ? "Saved {$changed} change(s). Regenerate package prices to apply them."
            : 'No changes to save.');
    }

    /** Add a general rate or a room-type / stay-length override for an item. */
    public function store(Request $request)
    {
        $card = $this->card($request);
        $this->authorizeEdit($request, $card);
        $market = $this->market($request);
        $data = $request->validate([
            'area' => ['required', 'exists:conservation_areas,id'],
            'rate_item_id' => ['required', Rule::exists('rate_items', 'id')->whereNot('code', 'ROOM')],
            'rate_room_type_id' => ['nullable', Rule::exists('rate_room_types', 'id')->where('conservation_area_id', $request->input('area'))],
            'stay_duration_id' => ['nullable', 'exists:stay_durations,id'],
            'adult_rate' => array_merge(['required'], Money::RULES),
            'child_rate' => array_merge(['required'], Money::RULES),
        ]);

        $key = [
            'rate_card_id' => $card->id, 'conservation_area_id' => $data['area'], 'market' => $market,
            'rate_item_id' => $data['rate_item_id'],
            'rate_room_type_id' => $data['rate_room_type_id'] ?? null,
            'stay_duration_id' => $data['stay_duration_id'] ?? null,
        ];
        if (PackageItemRate::where($key)->exists()) {
            return back()->withInput()->withErrors(['rate_item_id' => 'That item already has a rate for this room type and stay length. Edit it in the table.']);
        }

        $row = PackageItemRate::create($key + [
            'adult_rate' => Money::normalize($data['adult_rate']),
            'child_rate' => Money::normalize($data['child_rate']),
        ]);
        $this->logger->created($card->id, $row, "{$market} {$row->rateItem->name}: {$row->adult_rate} / {$row->child_rate}");

        return back()->with('success', "Added a rate for {$row->rateItem->name}. Regenerate package prices to apply it.");
    }

    public function destroy(Request $request, PackageItemRate $packageItemRate)
    {
        $card = $packageItemRate->rateCard;
        $this->authorizeEdit($request, $card);
        $this->logger->deleted($card->id, $packageItemRate, "{$packageItemRate->market} {$packageItemRate->rateItem->name}: {$packageItemRate->adult_rate} / {$packageItemRate->child_rate}");
        $packageItemRate->delete();

        return back()->with('success', 'Rate removed. Regenerate package prices to apply it.');
    }

    /** Raise (or lower) every adult and child rate of this area and market by a percentage. */
    public function increase(Request $request)
    {
        $card = $this->card($request);
        $this->authorizeEdit($request, $card);
        $market = $this->market($request);
        $data = $request->validate([
            'area' => ['required', 'exists:conservation_areas,id'],
            'increase_pct' => ['required', 'numeric', 'min:-50', 'max:100', 'decimal:0,2', 'not_in:0'],
        ]);

        $count = DB::transaction(function () use ($card, $data, $market) {
            $rows = $this->scope($card, $data['area'], $market)->get();
            foreach ($rows as $row) {
                $this->logger->update($card->id, $row, [
                    'adult_rate' => Money::increase($row->adult_rate, $data['increase_pct']),
                    'child_rate' => Money::increase($row->child_rate, $data['increase_pct']),
                ]);
            }

            return $rows->count();
        });

        return back()->with('success', "Changed {$count} rate row(s) by {$data['increase_pct']}%. Regenerate package prices to apply them.");
    }

    private function scope(RateCard $card, $areaId, string $market)
    {
        return PackageItemRate::where('rate_card_id', $card->id)->where('conservation_area_id', $areaId)->where('market', $market);
    }

    private function market(Request $request): string
    {
        return array_key_exists($request->input('market'), self::MARKETS) ? $request->input('market') : 'LOCAL';
    }

    /** Areas with package room types; all areas if none have any yet. */
    private function packageAreas()
    {
        $areas = $this->areas();
        $withRooms = RateRoomType::distinct()->pluck('conservation_area_id');

        return $withRooms->isEmpty() ? $areas : $areas->whereIn('id', $withRooms)->values();
    }
}
