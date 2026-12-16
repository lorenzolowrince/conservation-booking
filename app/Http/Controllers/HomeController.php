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
            'chapters' => $this->conservationChapters($areas, $featured, $destinations),
        ]);
    }

    /**
     * "Protecting Borneo's natural heritage": the conservation story in
     * chapters. Every figure is computed from the areas' own records (sizes,
     * wildlife lists, active packages); nothing is typed in by hand. Each
     * chapter's photo is an area cover, so a new upload in admin shows here.
     *
     * @return list<array{key: string, eyebrow: string, title: string, text: string,
     *     stat: ?array{value: string, label: string}, area: ?ConservationArea, link: ?array{label: string, href: string}}>
     */
    private function conservationChapters(Collection $areas, Collection $featured, Collection $destinations): array
    {
        $bySlug = $areas->keyBy('slug');
        $named = fn (array $slugs) => collect($slugs)->map(fn ($s) => $bySlug->get($s))->filter();
        $list = fn (Collection $items) => $items->count() > 1
            ? $items->slice(0, -1)->implode(', ') . ' and ' . $items->last()
            : (string) $items->first();
        $restoring = $areas->filter(fn ($a) => preg_match('/restor|rehabilit/i', $a->identity['theme'] ?? ''));
        $species = $this->wildlife($featured)->count();
        $protected = (int) $featured->sum('area_hectares');
        $restored = (int) $restoring->sum('area_hectares');
        $packages = (int) $areas->sum('packages_count');
        $community = $destinations->firstWhere('key', 'community-based-tourism');
        $research = $areas->filter(fn ($a) => collect($a->highlights ?? [])->contains(fn ($h) => str_contains(strtolower($h), 'research')));
        $photo = fn (string ...$slugs) => $named($slugs)->first(fn ($a) => $a->cover());

        $chapters = [
            [
                'key' => 'biodiversity',
                'eyebrow' => 'Biodiversity',
                'title' => 'Home to some of Borneo’s rarest wildlife',
                'text' => 'Pygmy elephants, orangutans, clouded leopards and hornbills share these forests. Our guides know where to look; sightings are never guaranteed, because wildlife is wild.',
                'stat' => $species ? ['value' => (string) $species, 'label' => 'species recorded across our conservation areas'] : null,
                'area' => $photo('maliau-basin', 'danum-valley'),
                'link' => ['label' => 'Meet the wildlife', 'href' => '#wildlife'],
            ],
            [
                'key' => 'conservation',
                'eyebrow' => 'Forest conservation',
                'title' => 'Ancient rainforest, kept standing',
                'text' => 'From the lowland dipterocarp forest of Danum Valley to the sunken plateau of Maliau Basin and the Imbak Canyon, Yayasan Sabah’s Conservation Division keeps these places as forest, river and coast.',
                'stat' => $protected ? ['value' => number_format($protected), 'label' => 'hectares protected across ' . $featured->count() . ' conservation areas'] : null,
                'area' => $photo('danum-valley'),
                'link' => ['label' => 'All conservation areas', 'href' => route('areas.index')],
            ],
            [
                'key' => 'restoration',
                'eyebrow' => 'Environmental protection',
                'title' => 'Restoring what was lost',
                'text' => ($restoring->isNotEmpty() ? $list($restoring->pluck('short_name')) . ' replant' . ($restoring->count() === 1 ? 's' : '') : 'Our rehabilitation projects replant')
                    . ' logged-over rainforest with native tree species, and welcome visitors to plant trees, visit the nurseries and see the forest return.',
                'stat' => $restored ? ['value' => number_format($restored), 'label' => 'hectares under rehabilitation'] : null,
                'area' => $photo('infapro', 'inikea'),
                'link' => ($first = $restoring->first()) ? ['label' => 'Visit ' . $first->short_name, 'href' => route('areas.show', $first->slug)] : null,
            ],
            [
                'key' => 'community',
                'eyebrow' => 'Community engagement',
                'title' => 'Alongside the people who live here',
                'text' => 'Sabah’s communities live alongside its forests, rivers and coast. Community-based tourism shares their food, traditions and crafts, so that your visit also benefits the communities you meet.',
                'stat' => null,
                'area' => $photo('silam-coast'),
                'link' => $community ? ['label' => 'Community-Based Tourism', 'href' => $community['href']] : null,
            ],
            [
                'key' => 'tourism',
                'eyebrow' => 'Sustainable tourism',
                'title' => 'Travel that gives back',
                'text' => 'Visits are guided and limited in size' . ($research->isNotEmpty() ? ', with research and education programmes at ' . $list($research->pluck('short_name')) : '')
                    . '. Every booking contributes to protecting these wild places.',
                'stat' => $packages ? ['value' => (string) $packages, 'label' => 'programmes you can book online'] : null,
                'area' => $photo('inikea', 'silam-coast', 'danum-valley'),
                'link' => ['label' => 'Book a visit', 'href' => route('booking.create')],
            ],
        ];

        return $chapters;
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
