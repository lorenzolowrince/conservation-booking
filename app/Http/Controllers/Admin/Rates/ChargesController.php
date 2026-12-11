<?php

namespace App\Http\Controllers\Admin\Rates;

use App\Models\PackageComponent;
use App\Services\PackagePriceGenerator;
use App\Support\Money;
use Illuminate\Http\Request;

/** D3: the card's name, validity, admin charge, SST, rounding and tourism tax. */
class ChargesController extends RatesController
{
    public function edit(Request $request)
    {
        $card = $this->card($request);

        return view('admin.rates.charges', $this->viewData($request, $card));
    }

    public function update(Request $request, PackagePriceGenerator $generator)
    {
        $card = $this->card($request);
        $this->authorizeEdit($request, $card);

        $pct = ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'];
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'valid_from' => ['required', 'date'],
            'valid_to' => ['required', 'date', 'after_or_equal:valid_from'],
            'admin_charge_pct' => $pct,
            'sst_pct' => $pct,
            'round_up_to' => array_merge(['required'], Money::RULES),
            'ttx_per_night_intl' => array_merge(['required'], Money::RULES),
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        foreach (['admin_charge_pct', 'sst_pct', 'round_up_to', 'ttx_per_night_intl'] as $field) {
            $data[$field] = Money::normalize($data[$field]);
        }

        $changed = $this->logger->update($card->id, $card, $data);

        if ($request->boolean('regenerate')) {
            $changes = [];
            $areas = PackageComponent::where('rate_card_id', $card->id)->distinct()->pluck('conservation_area_id');
            foreach ($areas as $areaId) {
                $changes = array_merge($changes, array_map(
                    fn ($c) => $c + ['conservation_area_id' => $areaId],
                    $generator->generate($card->id, $areaId)['changes'],
                ));
            }

            return redirect()->route('admin.rates.package-prices.index', ['card' => $card->id])
                ->with('success', "Saved {$changed} change(s) and regenerated package prices.")
                ->with('regenerated', $changes);
        }

        return back()->with('success', $changed
            ? "Saved {$changed} change(s). Regenerate package prices to apply them."
            : 'No changes to save.');
    }
}
