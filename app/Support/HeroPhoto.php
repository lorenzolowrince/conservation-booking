<?php

namespace App\Support;

use App\Models\ConservationArea;
use Illuminate\Support\Collection;

/** The main header photo: the homepage hero, and page headers with `photo` (x-page-header). */
final class HeroPhoto
{
    /**
     * In order of preference: public/images/hero.jpg, the photo set in
     * config/site.php, the first featured area's cover.
     *
     * @param  ?Collection<int, ConservationArea>  $featured  featured areas, if already loaded
     * @return array{src: string, srcset: ?string, portrait: ?string, credit: ?array}|null
     */
    public static function get(?Collection $featured = null): ?array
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

        $area = ($featured ?? ConservationArea::active()->get()->filter->is_featured)->first(fn ($a) => $a->cover_image_url);

        return $area
            ? ['src' => $area->cover_image_url, 'srcset' => $area->cover_image_srcset, 'portrait' => null, 'credit' => null]
            : null;
    }
}
