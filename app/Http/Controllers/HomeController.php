<?php

namespace App\Http\Controllers;

use App\Models\ConservationArea;
use App\Models\Package;
use App\Services\Rates\BookingPricer;
use App\Services\Rates\PackageDisplayPrices;
use App\Support\Destinations;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class HomeController extends Controller
{
    public function index()
    {
        $activePackages = fn ($q) => $q->where('is_active', true);

        $areas = ConservationArea::active()
            ->withCount(['packages' => $activePackages])
            ->with(['bookingTypes', 'accommodationTypes' => $activePackages])
            ->get();

        // "Plan your visit": each area with only the booking types it offers.
        $bookingChoices = $areas->map(fn ($a) => [
            'slug' => $a->slug,
            'name' => $a->short_name,
            'location' => $a->location,
            'theme' => $a->identity['theme'] ?? null,
            'summary' => Str::limit(strip_tags((string) $a->description), 170),
            'types' => BookingPricer::offeredTypes($a),
            'area' => $a, // for the photo (x-area-cover); not sent to the browser
        ])->filter(fn ($a) => $a['types'] !== [])->values();

        // "From" prices follow Visitor Rates where the area has them.
        $prices = app(PackageDisplayPrices::class);
        $areas->each(fn ($a) => $a->packages_min_price_per_person = $prices->areaFrom($a));

        [$featured, $others] = $areas->partition(fn ($a) => $a->is_featured);

        // Headline figures come from live data rather than hard-coded copy.
        $stats = [
            'areas' => $areas->count(),
            'hectares' => (int) $areas->sum('area_hectares'),
            'packages' => (int) $areas->sum('packages_count'),
        ];

        $packages = Package::with('conservationArea')
            ->where('is_active', true)
            ->whereIn('conservation_area_id', $areas->pluck('id'))
            ->get()
            ->sortBy(fn ($p) => [$p->conservationArea->sort_order, $p->sort_order])
            ->values();

        // "Explore Our Destinations", then the active areas those cards don't cover.
        $destinations = Destinations::all();
        $moreAreas = $areas->whereNotIn('slug', $destinations->pluck('area.slug')->filter())->values();

        return view('home', [
            'destinations' => $destinations,
            'moreAreas' => $moreAreas,
            'areas' => $areas,
            'bookingChoices' => $bookingChoices,
            'featured' => $featured->values(),
            'others' => $others->values(),
            'stats' => $stats,
            'wildlife' => $this->wildlife($featured),
            'packages' => $packages,
            'photos' => $this->photos($areas),
            'hero' => $this->heroImage($featured),
        ]);
    }

    public function about()
    {
        return view('about');
    }

    public function contact()
    {
        return view('contact');
    }

    /** Attribution for the licensed photos the site shows. */
    public function credits()
    {
        $areas = ConservationArea::active()->get();

        $credits = collect([['place' => 'Homepage', 'href' => route('home'), 'credit' => $this->heroImage($areas->filter->is_featured)['credit'] ?? null]])
            ->concat($areas->map(fn ($a) => ['place' => $a->short_name, 'href' => route('areas.show', $a->slug), 'credit' => $a->cover_credit]))
            ->filter(fn ($c) => $c['credit'])
            ->values();

        return view('credits', compact('credits'));
    }

    /**
     * Species named in each area's wildlife list, merged across areas
     * ("Orangutan" and "Bornean Orangutan" are one entry), most widespread first.
     *
     * @return Collection<int, array{name: string, areas: Collection}>
     */
    private function wildlife(Collection $areas): Collection
    {
        $aliases = ['saltwater crocodile' => 'estuarine crocodile', 'hornbills' => 'hornbill'];

        $species = [];
        foreach ($areas as $area) {
            foreach ($area->wildlife ?? [] as $name) {
                $key = Str::of($name)->lower()->replaceMatches('/^(bornean|various)\s+/', '')->trim()->value();
                $key = $aliases[$key] ?? $key;
                $species[$key]['names'][] = $name;
                $species[$key]['areas'][$area->id] = $area;
            }
        }

        return collect($species)
            ->map(fn ($s) => [
                // Prefer the fuller name, e.g. "Bornean Pygmy Elephant".
                'name' => collect($s['names'])->sortByDesc(fn ($n) => strlen($n))->first(),
                'areas' => collect($s['areas'])->values(),
            ])
            ->sortBy([fn ($a, $b) => $b['areas']->count() <=> $a['areas']->count(), fn ($a, $b) => $a['name'] <=> $b['name']])
            ->values();
    }

    /** Gallery photos from every area, alternating between areas. */
    private function photos(Collection $areas): Collection
    {
        $perArea = $areas->map(fn ($area) => $area->gallery->map(fn ($p) => $p + [
            'caption' => $area->short_name,
            'href' => route('areas.show', $area->slug),
        ]));

        $mixed = collect();
        for ($i = 0; $i < $perArea->max(fn ($g) => $g->count()); $i++) {
            foreach ($perArea as $gallery) {
                if (isset($gallery[$i])) {
                    $mixed->push($gallery[$i]);
                }
            }
        }

        return $mixed->take(14);
    }

    /**
     * The hero background, in order of preference: public/images/hero.jpg,
     * the photo set in config/site.php, the first featured area's cover.
     *
     * @return array{src: string, srcset: ?string, portrait: ?string, credit: ?array}|null
     */
    private function heroImage(Collection $featured): ?array
    {
        if (is_file(public_path('images/hero.jpg'))) {
            return ['src' => asset('images/hero.jpg'), 'srcset' => null, 'portrait' => null, 'credit' => null];
        }

        $photo = config('site.hero.photo');
        if ($photo && is_file(public_path($photo['fallback']))) {
            $set = fn (array $files) => collect($files)->map(fn ($w, $path) => asset($path)." {$w}w")->implode(', ');

            return [
                'src' => asset($photo['fallback']),
                'srcset' => $set($photo['landscape']),
                'portrait' => empty($photo['portrait']) ? null : $set($photo['portrait']),
                'credit' => $photo['credit'] ?? null,
            ];
        }

        $area = $featured->first(fn ($a) => $a->cover_image_url);

        return $area
            ? ['src' => $area->cover_image_url, 'srcset' => $area->cover_image_srcset, 'portrait' => null, 'credit' => null]
            : null;
    }
}
