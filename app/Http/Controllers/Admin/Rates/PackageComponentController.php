<?php

namespace App\Http\Controllers\Admin\Rates;

use App\Models\PackageComponent;
use App\Models\RateItem;
use App\Models\RateRoomType;
use App\Models\StayDuration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** D6: which items make up a package, and how many of each per person. */
class PackageComponentController extends RatesController
{
    public const BASIS_LABELS = [
        'FIXED' => 'Fixed number',
        'NIGHTS' => '× nights',
        'DAYS' => '× days',
        'NIGHTS_MINUS_1' => '× (nights − 1)',
    ];

    public function index(Request $request)
    {
        $card = $this->card($request);
        $areas = $this->areas();
        $withRooms = RateRoomType::distinct()->pluck('conservation_area_id');
        $areas = $withRooms->isEmpty() ? $areas : $areas->whereIn('id', $withRooms)->values();
        $area = $this->area($request, $areas);

        $components = PackageComponent::with('rateItem')
            ->where('rate_card_id', $card->id)->where('conservation_area_id', $area?->id)
            ->orderBy('sort_order')->get();

        return view('admin.rates.package-formula', $this->viewData($request, $card, [
            'areas' => $areas,
            'area' => $area,
            'components' => $components,
            'durations' => StayDuration::where('is_active', true)->orderBy('nights')->get(),
            'items' => $this->componentItems(),
            'bases' => self::BASIS_LABELS,
        ]));
    }

    public function update(Request $request)
    {
        $card = $this->card($request);
        $this->authorizeEdit($request, $card);
        $request->validate([
            'components' => ['required', 'array'],
            'components.*.qty_basis' => ['required', Rule::in(PackageComponent::BASES)],
            'components.*.qty_fixed' => ['nullable', 'required_if:components.*.qty_basis,FIXED', 'numeric', 'min:0', 'max:999', 'decimal:0,2'],
            'components.*.sort_order' => ['required', 'integer', 'min:0', 'max:999'],
        ], [
            'components.*.qty_fixed.required_if' => 'A fixed quantity is needed when the rule is "Fixed number".',
        ]);

        $changed = DB::transaction(function () use ($request, $card) {
            $changed = 0;
            $rows = PackageComponent::where('rate_card_id', $card->id)->whereIn('id', array_keys($request->input('components')))->get();
            foreach ($rows as $row) {
                $in = $request->input("components.{$row->id}");
                $changed += $this->logger->update($card->id, $row, [
                    'qty_basis' => $in['qty_basis'],
                    'qty_fixed' => $in['qty_basis'] === 'FIXED' ? number_format((float) $in['qty_fixed'], 2, '.', '') : null,
                    'sort_order' => (int) $in['sort_order'],
                ]);
            }

            return $changed;
        });

        return back()->with('success', $changed
            ? "Saved {$changed} change(s). Regenerate package prices to apply them."
            : 'No changes to save.');
    }

    public function store(Request $request)
    {
        $card = $this->card($request);
        $this->authorizeEdit($request, $card);
        $data = $request->validate([
            'area' => ['required', 'exists:conservation_areas,id'],
            'rate_item_id' => ['required', Rule::in($this->componentItems()->pluck('id')->all()),
                Rule::unique('package_components')->where('rate_card_id', $card->id)->where('conservation_area_id', $request->input('area'))],
            'qty_basis' => ['required', Rule::in(PackageComponent::BASES)],
            'qty_fixed' => ['nullable', 'required_if:qty_basis,FIXED', 'numeric', 'min:0', 'max:999', 'decimal:0,2'],
        ], ['rate_item_id.unique' => 'That item is already in the package.']);

        $component = PackageComponent::create([
            'rate_card_id' => $card->id,
            'conservation_area_id' => $data['area'],
            'rate_item_id' => $data['rate_item_id'],
            'qty_basis' => $data['qty_basis'],
            'qty_fixed' => $data['qty_basis'] === 'FIXED' ? $data['qty_fixed'] : null,
            'sort_order' => (int) PackageComponent::where('rate_card_id', $card->id)->where('conservation_area_id', $data['area'])->max('sort_order') + 1,
        ]);
        $this->logger->created($card->id, $component, "{$component->rateItem->name} {$component->qty_basis}");

        return back()->with('success', "Added {$component->rateItem->name}. Regenerate package prices to apply it.");
    }

    public function destroy(Request $request, PackageComponent $packageComponent)
    {
        $card = $packageComponent->rateCard;
        $this->authorizeEdit($request, $card);
        $this->logger->deleted($card->id, $packageComponent, "{$packageComponent->rateItem->name} {$packageComponent->qty_basis}");
        $packageComponent->delete();

        return back()->with('success', 'Component removed. Regenerate package prices to apply it.');
    }

    /** Room and mattress are priced by occupancy, not as components. */
    private function componentItems()
    {
        return RateItem::where('price_bucket', '!=', RateItem::ROOM)->where('is_active', true)->orderBy('id')->get();
    }
}
