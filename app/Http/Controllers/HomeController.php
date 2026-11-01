<?php

namespace App\Http\Controllers;

use App\Models\ConservationArea;

class HomeController extends Controller
{
    public function index()
    {
        $activePackages = fn($q) => $q->where('is_active', true);

        $areas = ConservationArea::active()
            ->withCount(['packages' => $activePackages])
            ->withMin(['packages' => $activePackages], 'price_per_person')
            ->get();

        // Headline figures come from live data rather than hard-coded copy.
        $stats = [
            'areas' => $areas->count(),
            'hectares' => (int) $areas->sum('area_hectares'),
            'packages' => (int) $areas->sum('packages_count'),
        ];

        return view('home', compact('areas', 'stats'));
    }

    public function about()
    {
        return view('about');
    }

    public function contact()
    {
        return view('contact');
    }
}
