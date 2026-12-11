<?php

namespace App\Http\Controllers\Admin\Rates;

use App\Models\CustomisedItem;
use App\Models\CustomisedItemRate;
use App\Models\VisitorCategory;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** D9: customised-tour item rates per visitor category (CAT A-F). Blank = not offered. */
class CustomisedRateController extends RatesController
{
    public const SECTIONS = [
        'Accommodation', 'Conservation Contribution', 'Dining', 'Community Stewardship', 'Logistics',
        'Optional Activity', 'User Charges', 'Services', 'Facilities Rental',
    ];

    public function index(Request $request)
    {
        $card = $this->card($request);
        $areas = $this->areas();
        $withItems = CustomisedItem::where('rate_card_id', $card->id)->distinct()->pluck('conservation_area_id');
        $area = $this->area($request, $withItems->isEmpty() ? $areas : $areas->sortByDesc(fn ($a) => $withItems->contains($a->id))->values());

        $items = CustomisedItem::with('rates')->where('rate_card_id', $card->id)->where('conservation_area_id', $area?->id)
            ->orderBy('sort_order')->orderBy('id')->get();

        return view('admin.rates.customised', $this->viewData($request, $card, [
            'areas' => $areas,
            'area' => $area,
            'sections' => $items->groupBy('section')->sortBy(fn ($v, $section) => $this->sectionOrder($section)),
            'categories' => VisitorCategory::forUsage(VisitorCategory::CUSTOMISED)->get(),
            'sectionNames' => collect(self::SECTIONS)->merge($items->pluck('section'))->unique()->values(),
        ]));
    }

    public function update(Request $request)
    {
        $card = $this->card($request);
        $this->authorizeEdit($request, $card);
        $request->validate([
            'items' => ['required', 'array'],
            'items.*.name' => ['required', 'string', 'max:120'],
            'items.*.unit' => ['required', 'string', 'max:30'],
            'rates' => ['array'],
            'rates.*.*' => array_merge(['nullable'], Money::RULES),
        ], [], ['items.*.name' => 'item name', 'items.*.unit' => 'unit', 'rates.*.*' => 'rate']);

        $categories = VisitorCategory::forUsage(VisitorCategory::CUSTOMISED)->pluck('id')->all();

        $changed = DB::transaction(function () use ($request, $card, $categories) {
            $changed = 0;
            $items = CustomisedItem::with('rates')->where('rate_card_id', $card->id)
                ->whereIn('id', array_keys($request->input('items')))->get();

            foreach ($items as $item) {
                $in = $request->input("items.{$item->id}");
                $changed += $this->logger->update($card->id, $item, [
                    'name' => $in['name'],
                    'unit' => $in['unit'],
                    'is_active' => (bool) ($in['is_active'] ?? false),
                ]);

                foreach ($categories as $catId) {
                    $value = Money::normalize($request->input("rates.{$item->id}.{$catId}"));
                    $rate = $item->rates->firstWhere('visitor_category_id', $catId);

                    if ($value === null && $rate) {
                        $this->logger->deleted($card->id, $rate, "{$item->name}: {$rate->rate}");
                        $rate->delete();
                        $changed++;
                    } elseif ($value !== null && ! $rate) {
                        $rate = CustomisedItemRate::create(['customised_item_id' => $item->id, 'visitor_category_id' => $catId, 'rate' => $value]);
                        $this->logger->created($card->id, $rate, "{$item->name}: {$value}");
                        $changed++;
                    } elseif ($rate) {
                        $changed += $this->logger->update($card->id, $rate, ['rate' => $value]);
                    }
                }
            }

            return $changed;
        });

        return back()->with('success', $changed ? "Saved {$changed} change(s)." : 'No changes to save.');
    }

    public function store(Request $request)
    {
        $card = $this->card($request);
        $this->authorizeEdit($request, $card);
        $data = $request->validate([
            'area' => ['required', 'exists:conservation_areas,id'],
            'section' => ['required', 'string', 'max:60'],
            'name' => ['required', 'string', 'max:120'],
            'unit' => ['required', 'string', 'max:30'],
        ]);

        $item = CustomisedItem::create([
            'rate_card_id' => $card->id,
            'conservation_area_id' => $data['area'],
            'section' => $data['section'],
            'name' => $data['name'],
            'unit' => $data['unit'],
            'sort_order' => (int) CustomisedItem::where('rate_card_id', $card->id)->where('conservation_area_id', $data['area'])->max('sort_order') + 1,
        ]);
        $this->logger->created($card->id, $item, "{$item->section}: {$item->name} ({$item->unit})");

        return back()->with('success', "Added \"{$item->name}\". Enter its rates in the table.");
    }

    private function sectionOrder(string $section): int
    {
        $i = array_search($section, self::SECTIONS, true);

        return $i === false ? 99 : $i;
    }
}
