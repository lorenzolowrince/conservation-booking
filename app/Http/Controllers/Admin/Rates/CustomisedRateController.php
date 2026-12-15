<?php

namespace App\Http\Controllers\Admin\Rates;

use App\Models\CustomisedItem;
use App\Models\CustomisedItemRate;
use App\Models\CustomisedVisitorType;
use App\Models\VisitorCategory;
use App\Support\CustomisedTour;
use App\Support\Money;
use Illuminate\Validation\Rule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * D9: customised-tour item rates per visitor category (CAT A-F). Blank = not
 * offered. Also each item's settings (how it is offered and counted on the
 * booking form), the visitor types, and copying an area's items to another
 * area (docs/customised-tours.md).
 */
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
            'items' => $items,
            'visitorTypes' => CustomisedVisitorType::orderBy('sort_order')->orderBy('id')->get(),
            'copyFrom' => $areas->whereIn('id', $withItems)->where('id', '!=', $area?->id)->values(),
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
        ] + $this->defaultSettings($data['section'], $data['name'], $data['unit']));
        $this->logger->created($card->id, $item, "{$item->section}: {$item->name} ({$item->unit})");

        return back()->with('success', "Added \"{$item->name}\". Enter its rates in the table.");
    }

    /** How each item is offered and counted on the booking form. */
    public function settings(Request $request)
    {
        $card = $this->card($request);
        $this->authorizeEdit($request, $card);
        $request->validate([
            'settings' => ['required', 'array'],
            'settings.*.category' => ['required', Rule::in(array_keys(CustomisedTour::CATEGORIES))],
            'settings.*.charge_basis' => ['required', Rule::in(array_keys(CustomisedTour::BASES))],
            'settings.*.cost_type' => ['required', Rule::in(array_keys(CustomisedTour::COST_TYPES))],
            'settings.*.meal_code' => ['nullable', Rule::in(array_keys(CustomisedTour::MEALS))],
            'settings.*.customised_visitor_type_id' => ['nullable', 'exists:customised_visitor_types,id'],
        ], [], ['settings.*.category' => 'category', 'settings.*.charge_basis' => 'charged', 'settings.*.cost_type' => 'cost type']);

        $changed = DB::transaction(function () use ($request, $card) {
            $changed = 0;
            foreach (CustomisedItem::where('rate_card_id', $card->id)->whereIn('id', array_keys($request->input('settings')))->get() as $item) {
                $in = $request->input("settings.{$item->id}");
                $changed += $this->logger->update($card->id, $item, [
                    'category' => $in['category'],
                    'charge_basis' => $in['charge_basis'],
                    'cost_type' => $in['cost_type'],
                    'meal_code' => $in['category'] === 'MEAL' ? ($in['meal_code'] ?? null) : null,
                    'basic_lodging' => (bool) ($in['basic_lodging'] ?? false),
                    'customised_visitor_type_id' => $in['customised_visitor_type_id'] ?? null,
                    'is_public' => (bool) ($in['is_public'] ?? false),
                    'settings_reviewed' => true,
                ]);
            }

            return $changed;
        });

        return back()->with('success', $changed ? "Saved {$changed} change(s)." : 'No changes to save.');
    }

    /** Copy every item, with its rates and settings, from another area on the same card. */
    public function copy(Request $request)
    {
        $card = $this->card($request);
        $this->authorizeEdit($request, $card);
        $data = $request->validate([
            'area' => ['required', 'exists:conservation_areas,id'],
            'from_area' => ['required', 'different:area', 'exists:conservation_areas,id'],
        ]);

        if (CustomisedItem::where('rate_card_id', $card->id)->where('conservation_area_id', $data['area'])->exists()) {
            return back()->with('error', 'This area already has customised-tour items on this card. Edit them in the table instead.');
        }
        $source = CustomisedItem::with('rates')->where('rate_card_id', $card->id)->where('conservation_area_id', $data['from_area'])->orderBy('sort_order')->get();
        if ($source->isEmpty()) {
            return back()->with('error', 'That area has no customised-tour items to copy.');
        }

        DB::transaction(function () use ($card, $data, $source) {
            foreach ($source as $item) {
                $new = $item->replicate()->fill(['conservation_area_id' => $data['area']]);
                $new->save();
                $this->logger->created($card->id, $new, "{$new->section}: {$new->name} ({$new->unit}) (copied)");
                foreach ($item->rates as $rate) {
                    $copy = $rate->replicate()->fill(['customised_item_id' => $new->id]);
                    $copy->save();
                }
            }
        });

        return redirect()->route('admin.rates.customised.index', ['card' => $card->id, 'area' => $data['area']])
            ->with('success', "Copied {$source->count()} item(s) with their rates. Check the rates for this area before guests book.");
    }

    /** Add a visitor type (shared by every area and card). */
    public function storeVisitorType(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120', 'unique:customised_visitor_types,name']]);
        $type = CustomisedVisitorType::create([
            'name' => $data['name'],
            'code' => $this->uniqueCode($data['name']),
            'sort_order' => (int) CustomisedVisitorType::max('sort_order') + 1,
        ]);
        $this->logger->created(null, $type, $type->name);

        return back()->with('success', "Added visitor type \"{$type->name}\".");
    }

    /** Rename visitor types or switch them on and off. */
    public function updateVisitorTypes(Request $request)
    {
        $request->validate(['types' => ['required', 'array'], 'types.*.name' => ['required', 'string', 'max:120']], [], ['types.*.name' => 'visitor type']);
        $changed = 0;
        foreach (CustomisedVisitorType::whereIn('id', array_keys($request->input('types')))->get() as $type) {
            $in = $request->input("types.{$type->id}");
            $changed += $this->logger->update(null, $type, ['name' => $in['name'], 'is_active' => (bool) ($in['is_active'] ?? false)]);
        }

        return back()->with('success', $changed ? "Saved {$changed} change(s)." : 'No changes to save.');
    }

    private function defaultSettings(string $section, string $name, string $unit): array
    {
        $s = CustomisedTour::settingsFor($section, $name, $unit);

        return [
            'category' => $s['category'], 'charge_basis' => $s['charge_basis'], 'cost_type' => $s['cost_type'],
            'meal_code' => $s['meal_code'], 'basic_lodging' => $s['basic_lodging'], 'is_public' => $s['is_public'],
            'customised_visitor_type_id' => $s['visitor_type_code'] ? CustomisedVisitorType::where('code', $s['visitor_type_code'])->value('id') : null,
            'settings_reviewed' => true,
        ];
    }

    private function uniqueCode(string $name): string
    {
        $base = substr(strtoupper(preg_replace('/[^A-Za-z0-9]+/', '_', $name)), 0, 24) ?: 'TYPE';
        $code = trim($base, '_');
        for ($i = 2; CustomisedVisitorType::where('code', $code)->exists(); $i++) {
            $code = trim($base, '_').'_'.$i;
        }

        return $code;
    }

    private function sectionOrder(string $section): int
    {
        $i = array_search($section, self::SECTIONS, true);

        return $i === false ? 99 : $i;
    }
}
