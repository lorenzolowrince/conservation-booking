<?php

namespace App\Http\Controllers;

use App\Models\ConservationArea;
use App\Services\Rates\PackageDisplayPrices;

class ConservationAreaController extends Controller
{
    public function index()
    {
        // Every active area and restoration project; booking types decide whether "Book a visit" shows.
        $areas = ConservationArea::active()
            ->with(['bookingTypes', 'accommodationTypes' => fn ($q) => $q->where('is_active', true)])
            ->get();
        return view('areas.index', compact('areas'));
    }

    public function show(string $slug)
    {
        $area = ConservationArea::where('slug', $slug)->where('is_active', true)
            // Only this area's own records, and only those switched on by an administrator.
            ->with(['packages' => fn($q) => $q->where('is_active', true)->orderBy('sort_order'),
                    'accommodationTypes' => fn($q) => $q->where('is_active', true)->orderBy('price_per_night'),
                    'activities' => fn($q) => $q->where('is_active', true)->orderBy('sort_order')->orderBy('name')])
            ->firstOrFail();

        // The other main conservation areas, for "More to explore".
        $related = ConservationArea::active()
            ->where('id', '!=', $area->id)
            ->get()
            ->filter(fn ($a) => $a->is_featured)
            ->take(4)
            ->values();

        // "From" prices follow Visitor Rates where the area has them.
        $prices = app(PackageDisplayPrices::class);
        $related->each(fn ($a) => $a->packages_min_price_per_person = $prices->areaFrom($a));

        return view('areas.show', compact('area', 'related'));
    }
}
