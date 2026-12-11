<?php

namespace App\Http\Controllers\Admin\Rates;

use App\Models\DayVisitRate;
use App\Models\VisitorCategory;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** D4: day-visit rates per area and age group, plus extra items (e.g. Visit Nursery). */
class DayVisitRateController extends RatesController
{
    public function index(Request $request)
    {
        $card = $this->card($request);
        $areas = $this->areas();
        $area = $this->area($request, $areas);

        $rates = DayVisitRate::with('visitorCategory')
            ->where('rate_card_id', $card->id)->where('conservation_area_id', $area?->id)
            ->get()
            ->sortBy(fn ($r) => [$r->visitorCategory ? 0 : 1, $r->visitorCategory?->sort_order, $r->item_name])
            ->values();

        $categories = VisitorCategory::forUsage(VisitorCategory::DAY_VISIT)->get();
        $missing = $categories->whereNotIn('id', $rates->where('item_name', 'Day Visit Entry')->pluck('visitor_category_id'));
        $sources = DayVisitRate::where('rate_card_id', $card->id)->where('conservation_area_id', '!=', $area?->id)
            ->distinct()->pluck('conservation_area_id');

        return view('admin.rates.day-visit', $this->viewData($request, $card, [
            'areas' => $areas,
            'area' => $area,
            'rates' => $rates,
            'categories' => $categories,
            'missing' => $missing,
            'copyFrom' => $areas->whereIn('id', $sources),
        ]));
    }

    public function update(Request $request)
    {
        $card = $this->card($request);
        $this->authorizeEdit($request, $card);
        $request->validate([
            'rates' => ['required', 'array'],
            'rates.*.malaysian_rate' => array_merge(['required'], Money::RULES),
            'rates.*.non_malaysian_rate' => array_merge(['required'], Money::RULES),
        ], [], ['rates.*.malaysian_rate' => 'Malaysian rate', 'rates.*.non_malaysian_rate' => 'Non-Malaysian rate']);

        $changed = DB::transaction(function () use ($request, $card) {
            $changed = 0;
            $rows = DayVisitRate::where('rate_card_id', $card->id)->whereIn('id', array_keys($request->input('rates')))->get();
            foreach ($rows as $row) {
                $in = $request->input("rates.{$row->id}");
                $changed += $this->logger->update($card->id, $row, [
                    'malaysian_rate' => Money::normalize($in['malaysian_rate']),
                    'non_malaysian_rate' => Money::normalize($in['non_malaysian_rate']),
                ]);
            }

            return $changed;
        });

        return back()->with('success', $changed ? "Saved {$changed} change(s)." : 'No changes to save.');
    }

    /** Add an age-group row or an extra item (category empty = applies to everyone). */
    public function store(Request $request)
    {
        $card = $this->card($request);
        $this->authorizeEdit($request, $card);
        $data = $request->validate([
            'area' => ['required', 'exists:conservation_areas,id'],
            'visitor_category_id' => ['nullable', Rule::exists('visitor_categories', 'id')->where('usage_type', VisitorCategory::DAY_VISIT)],
            'item_name' => ['required', 'string', 'max:120'],
            'malaysian_rate' => array_merge(['required'], Money::RULES),
            'non_malaysian_rate' => array_merge(['required'], Money::RULES),
        ]);

        $exists = DayVisitRate::where('rate_card_id', $card->id)->where('conservation_area_id', $data['area'])
            ->where('visitor_category_id', $data['visitor_category_id'] ?? null)->where('item_name', $data['item_name'])->exists();
        if ($exists) {
            return back()->withInput()->withErrors(['item_name' => 'This area already has that item for that age group.']);
        }

        $rate = DayVisitRate::create([
            'rate_card_id' => $card->id,
            'conservation_area_id' => $data['area'],
            'visitor_category_id' => $data['visitor_category_id'] ?? null,
            'item_name' => $data['item_name'],
            'malaysian_rate' => Money::normalize($data['malaysian_rate']),
            'non_malaysian_rate' => Money::normalize($data['non_malaysian_rate']),
        ]);
        $this->logger->created($card->id, $rate, "{$rate->item_name}: {$rate->malaysian_rate} / {$rate->non_malaysian_rate}");

        return back()->with('success', "Added \"{$rate->item_name}\".");
    }

    public function destroy(Request $request, DayVisitRate $dayVisitRate)
    {
        $card = $dayVisitRate->rateCard;
        $this->authorizeEdit($request, $card);
        $this->logger->deleted($card->id, $dayVisitRate, "{$dayVisitRate->item_name}: {$dayVisitRate->malaysian_rate} / {$dayVisitRate->non_malaysian_rate}");
        $dayVisitRate->delete();

        return back()->with('success', 'Rate removed.');
    }

    /** Replace this area's day-visit rates with a copy of another area's. */
    public function copy(Request $request)
    {
        $card = $this->card($request);
        $this->authorizeEdit($request, $card);
        $data = $request->validate([
            'area' => ['required', 'exists:conservation_areas,id'],
            'from_area' => ['required', 'different:area', 'exists:conservation_areas,id'],
        ]);

        $source = DayVisitRate::where('rate_card_id', $card->id)->where('conservation_area_id', $data['from_area'])->get();
        if ($source->isEmpty()) {
            return back()->with('error', 'That area has no day-visit rates to copy.');
        }

        DB::transaction(function () use ($card, $data, $source) {
            foreach (DayVisitRate::where('rate_card_id', $card->id)->where('conservation_area_id', $data['area'])->get() as $old) {
                $this->logger->deleted($card->id, $old, "{$old->item_name}: {$old->malaysian_rate} / {$old->non_malaysian_rate}");
                $old->delete();
            }
            foreach ($source as $r) {
                $new = $r->replicate()->fill(['conservation_area_id' => $data['area']]);
                $new->save();
                $this->logger->created($card->id, $new, "{$new->item_name}: {$new->malaysian_rate} / {$new->non_malaysian_rate} (copied)");
            }
        });

        return back()->with('success', "Copied {$source->count()} rate(s).");
    }
}
