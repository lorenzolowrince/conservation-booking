<?php

namespace App\Support;

use App\Models\ConservationArea;
use App\Models\DestinationPhoto;
use App\Services\Rates\BookingPricer;
use Illuminate\Support\Collection;

/**
 * "Explore Our Destinations", ready for the story layout. In order:
 *  1. the destinations in config/site.php `destinations` that are linked to a
 *     conservation area (one whose area is inactive or missing is left out),
 *  2. every other active conservation area or restoration project, in the
 *     areas' sort order, so a newly added area shows without editing config,
 *  3. the destinations with no area (they have their own page at
 *     /destinations/{key}).
 * An area destination takes its photo, colours, description, location and
 * highlights from the area (config values win) and opens the area's page.
 * A destination with no area shows the photo uploaded in Admin > Destination
 * Photos, or else its config `image` file.
 */
final class Destinations
{
    /**
     * @return Collection<int, array{key: string, name: string, theme: ?string, summary: ?string, href: string,
     *     image: ?array{url: string, srcset: ?string, position: string}, tint: string, accent: string,
     *     enquiry: string, flagship: bool, location: ?string, highlights: list<string>, book: ?string,
     *     area: ?ConservationArea, has_page: bool}>
     */
    public static function all(): Collection
    {
        $config = collect(config('site.destinations', []));
        $areas = ConservationArea::active()
            ->with(['bookingTypes', 'accommodationTypes' => fn ($q) => $q->where('is_active', true)])
            ->get()->keyBy('slug');

        // Active areas with no config entry: shown as destinations in their own right.
        $listed = $config->pluck('area')->filter();
        $extra = $areas->reject(fn ($a) => $listed->contains($a->slug))
            ->mapWithKeys(fn ($a) => [$a->slug => ['name' => $a->short_name ?: $a->name, 'area' => $a->slug, 'enquiry' => 'conservation_trip']]);

        $uploads = DestinationPhoto::all()->keyBy('destination');

        $ordered = $config->filter(fn ($d) => ! empty($d['area']))
            ->merge($extra)
            ->merge($config->filter(fn ($d) => empty($d['area'])));

        return $ordered->map(function (array $d, string $key) use ($areas, $uploads) {
            $d += ['area' => null];
            $area = $d['area'] ? $areas->get($d['area']) : null;
            if ($d['area'] && ! $area) {
                return null;
            }

            return [
                'key' => $key,
                'name' => $d['name'],
                'theme' => $d['theme'] ?? $area?->identity['theme'],
                'summary' => $d['summary'] ?? $area?->description,
                'href' => $area ? route('areas.show', $area->slug) : route('destinations.show', $key),
                'image' => $area ? $area->cover() : self::image($uploads->get($key), $d['image'] ?? null),
                'tint' => $d['tint'] ?? $area?->identity['tint'] ?? '#16301f',
                'accent' => $d['accent'] ?? $area?->identity['accent'] ?? '#e0b07e',
                'enquiry' => $d['enquiry'] ?? 'general',
                'flagship' => (bool) ($d['flagship'] ?? false),
                'location' => $d['location'] ?? $area?->location,
                'highlights' => array_values(array_slice($d['highlights'] ?? $area?->highlights ?? [], 0, 3)),
                // Areas that take bookings online open the booking form straight away.
                'book' => $area && BookingPricer::offeredTypes($area) !== [] ? route('booking.create', ['area' => $area->slug]) : null,
                'area' => $area,
                'has_page' => ! $area,
            ];
        })->filter()->values();
    }

    /** A destination with its own page (no conservation area), or null. */
    public static function page(string $key): ?array
    {
        $d = config('site.destinations.'.$key);
        if (! is_array($d) || ! empty($d['area'])) {
            return null;
        }

        return $d + ['key' => $key, 'image_data' => self::photo($key)];
    }

    /**
     * The destinations with no conservation area, keyed by destination key.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function withoutArea(): array
    {
        return array_filter(config('site.destinations', []), fn ($d) => empty($d['area']));
    }

    /** Photo of a destination with no area: the uploaded one, else the config file. */
    public static function photo(string $key): ?array
    {
        return self::image(DestinationPhoto::firstWhere('destination', $key), config("site.destinations.$key.image"));
    }

    /** @return array{url: string, srcset: ?string, position: string, credit: ?string}|null */
    private static function image(?DestinationPhoto $upload, ?string $path): ?array
    {
        if ($upload && ResponsiveImage::exists($upload->image_key)) {
            return ['url' => ResponsiveImage::url($upload->image_key), 'srcset' => ResponsiveImage::srcset($upload->image_key),
                'position' => '50% 50%', 'credit' => $upload->credit];
        }

        return $path && is_file(public_path($path))
            ? ['url' => asset($path), 'srcset' => null, 'position' => '50% 50%', 'credit' => null]
            : null;
    }
}
