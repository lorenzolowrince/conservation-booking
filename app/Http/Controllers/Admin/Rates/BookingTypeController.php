<?php

namespace App\Http\Controllers\Admin\Rates;

use App\Models\BookingType;
use App\Models\ConservationArea;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * D2: which booking types each conservation area offers. Not tied to a rate
 * card, so the change log entries have no card.
 */
class BookingTypeController extends RatesController
{
    public function index()
    {
        $areas = ConservationArea::with('bookingTypes')->orderBy('sort_order')->orderBy('name')->get();
        $types = BookingType::orderBy('id')->get();

        return view('admin.rates.booking-types', compact('areas', 'types'));
    }

    public function update(Request $request)
    {
        $request->validate(['offers' => ['array'], 'offers.*' => ['array'], 'offers.*.*' => ['in:1']]);
        $offers = $request->input('offers', []);
        $changed = 0;

        DB::transaction(function () use ($offers, &$changed) {
            foreach (ConservationArea::with('bookingTypes')->get() as $area) {
                foreach (BookingType::all() as $type) {
                    $want = isset($offers[$area->id][$type->id]);
                    $pivot = $area->bookingTypes->firstWhere('id', $type->id)?->pivot;
                    $had = (bool) ($pivot?->is_active ?? false);
                    if ($want === $had) {
                        continue;
                    }

                    if ($pivot) {
                        $area->bookingTypes()->updateExistingPivot($type->id, ['is_active' => $want]);
                    } else {
                        $area->bookingTypes()->attach($type->id, ['is_active' => true]);
                    }
                    $this->logger->log(null, 'area_booking_types', $area->id, "{$type->code} offered", $had ? 'yes' : 'no', $want ? 'yes' : 'no');
                    $changed++;
                }
            }
        });

        return back()->with('success', $changed ? "Saved {$changed} change(s)." : 'No changes to save.');
    }
}
