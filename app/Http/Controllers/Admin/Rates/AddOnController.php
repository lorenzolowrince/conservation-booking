<?php

namespace App\Http\Controllers\Admin\Rates;

use App\Models\AddOnItem;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** D8: add-ons sold with packages, and the transfer schedule note shown to guests. */
class AddOnController extends RatesController
{
    // trip: one price for the group (choose it or not); day: one price per day, for the group.
    public const UNITS = ['pax' => 'per person', 'way' => 'per way', 'trip' => 'per trip (whole group)', 'day' => 'per day (whole group)'];

    public function index(Request $request)
    {
        $card = $this->card($request);
        $areas = $this->areas();
        $withAddOns = AddOnItem::where('rate_card_id', $card->id)->distinct()->pluck('conservation_area_id');
        $area = $this->area($request, $withAddOns->isEmpty() ? $areas : $areas->sortByDesc(fn ($a) => $withAddOns->contains($a->id))->values());

        return view('admin.rates.add-ons', $this->viewData($request, $card, [
            'areas' => $areas,
            'area' => $area,
            'addOns' => AddOnItem::where('rate_card_id', $card->id)->where('conservation_area_id', $area?->id)->orderBy('id')->get(),
            'units' => self::UNITS,
        ]));
    }

    public function update(Request $request)
    {
        $card = $this->card($request);
        $this->authorizeEdit($request, $card);
        $request->validate(array_merge($this->rowRules('addons.*.'), [
            'addons' => ['array'],
            'transfer_schedule_note' => ['nullable', 'string', 'max:2000'],
        ]), [], $this->attributeNames('addons.*.'));

        $changed = DB::transaction(function () use ($request, $card) {
            $changed = $this->logger->update($card->id, $card, ['transfer_schedule_note' => $request->input('transfer_schedule_note')]);
            $rows = AddOnItem::where('rate_card_id', $card->id)->whereIn('id', array_keys($request->input('addons', [])))->get();
            foreach ($rows as $row) {
                $changed += $this->logger->update($card->id, $row, $this->values($request->input("addons.{$row->id}")));
            }

            return $changed;
        });

        return back()->with('success', $changed ? "Saved {$changed} change(s)." : 'No changes to save.');
    }

    public function store(Request $request)
    {
        $card = $this->card($request);
        $this->authorizeEdit($request, $card);
        $data = $request->validate(['area' => ['required', 'exists:conservation_areas,id']] + $this->rowRules(''), [], $this->attributeNames(''));

        $base = Str::upper(Str::limit(Str::slug($data['name'], '_'), 26, ''));
        $code = $base;
        for ($i = 2; AddOnItem::where('rate_card_id', $card->id)->where('conservation_area_id', $data['area'])->where('code', $code)->exists(); $i++) {
            $code = "{$base}_{$i}";
        }

        $addOn = AddOnItem::create(['rate_card_id' => $card->id, 'conservation_area_id' => $data['area'], 'code' => $code]
            + $this->values($data + ['is_active' => true]));
        $this->logger->created($card->id, $addOn, "{$addOn->name}: {$addOn->malaysian_rate} / {$addOn->non_malaysian_rate} per {$addOn->unit}");

        return back()->with('success', "Added \"{$addOn->name}\".");
    }

    private function rowRules(string $prefix): array
    {
        $count = ['nullable', 'integer', 'min:1', 'max:255'];

        return [
            "{$prefix}name" => ['required', 'string', 'max:120'],
            "{$prefix}unit" => ['required', Rule::in(array_keys(self::UNITS))],
            "{$prefix}malaysian_rate" => array_merge(['required'], Money::RULES),
            "{$prefix}non_malaysian_rate" => array_merge(['required'], Money::RULES),
            "{$prefix}min_pax" => $count,
            "{$prefix}max_pax" => array_merge($count, $prefix === '' ? ['gte:min_pax'] : []),
            "{$prefix}min_days" => $count,
        ];
    }

    private function attributeNames(string $prefix): array
    {
        return [
            "{$prefix}malaysian_rate" => 'Malaysian rate', "{$prefix}non_malaysian_rate" => 'International rate',
            "{$prefix}min_pax" => 'min pax', "{$prefix}max_pax" => 'max pax', "{$prefix}min_days" => 'min days',
        ];
    }

    private function values(array $in): array
    {
        $count = fn ($v) => $v === null || $v === '' ? null : (int) $v;

        return [
            'name' => $in['name'],
            'unit' => $in['unit'],
            'malaysian_rate' => Money::normalize($in['malaysian_rate']),
            'non_malaysian_rate' => Money::normalize($in['non_malaysian_rate']),
            'min_pax' => $count($in['min_pax'] ?? null),
            'max_pax' => $count($in['max_pax'] ?? null),
            'min_days' => $count($in['min_days'] ?? null),
            'is_active' => (bool) ($in['is_active'] ?? false),
        ];
    }
}
