<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Support\ResponsiveImage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class ConservationArea extends Model
{
    use HasFactory;

    protected $fillable = [
        'code', 'name', 'short_name', 'slug', 'description', 'about',
        'location', 'contact_phone', 'contact_email', 'address', 'visitor_info', 'directions', 'latitude', 'longitude', 'area_hectares', 'cover_image', 'gallery_images',
        'highlights', 'wildlife', 'best_time_to_visit', 'difficulty_level',
        'is_active', 'sort_order',
    ];

    protected $casts = [
        'gallery_images' => 'array',
        'highlights' => 'array',
        'wildlife' => 'array',
        'is_active' => 'boolean',
    ];

    public function accommodationTypes(): HasMany
    {
        return $this->hasMany(AccommodationType::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    public function packages(): HasMany
    {
        return $this->hasMany(Package::class)->orderBy('sort_order');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /** Booking types this area offers (Visitor Rates). Check the pivot's is_active. */
    public function bookingTypes(): BelongsToMany
    {
        return $this->belongsToMany(BookingType::class, 'area_booking_types')->withPivot('is_active');
    }

    public function rateRoomTypes(): HasMany
    {
        return $this->hasMany(RateRoomType::class)->orderBy('sort_order');
    }

    public function dayVisitRates(): HasMany
    {
        return $this->hasMany(DayVisitRate::class);
    }

    /**
     * The cover photo, resolved once: an admin upload (WebP sizes, see
     * ResponsiveImage), a file placed by hand in public/images/ or on the
     * public disk, or the area's default photo from config/areas.php.
     * Null when there is none, so views can fall back to a plain panel.
     *
     * @return array{url: string, srcset: ?string, position: string, credit: ?array}|null
     */
    public function cover(): ?array
    {
        if (! $this->coverResolved) {
            $this->coverCache = $this->resolveCover();
            $this->coverResolved = true;
        }

        return $this->coverCache;
    }

    private ?array $coverCache = null;

    private bool $coverResolved = false;

    private function resolveCover(): ?array
    {
        $position = $this->identity['photo']['position'] ?? '50% 50%';
        $image = $this->cover_image;

        if ($image && ResponsiveImage::isKey($image) && ResponsiveImage::exists($image)) {
            return ['url' => ResponsiveImage::url($image), 'srcset' => ResponsiveImage::srcset($image), 'position' => '50% 50%', 'credit' => null];
        }
        if ($image && ! ResponsiveImage::isKey($image)) {
            if (is_file(public_path('images/'.$image))) {
                return ['url' => asset('images/'.$image), 'srcset' => null, 'position' => '50% 50%', 'credit' => null];
            }
            if (Storage::disk('public')->exists($image)) {
                return ['url' => Storage::disk('public')->url($image), 'srcset' => null, 'position' => '50% 50%', 'credit' => null];
            }
        }

        $photo = $this->identity['photo'] ?? null;
        if ($photo && is_file(public_path($photo['src'].'-'.$photo['widths'][0].'.webp'))) {
            $widths = $photo['widths'];
            $mid = collect($widths)->first(fn ($w) => $w >= 1280) ?? end($widths);

            return [
                'url' => asset("{$photo['src']}-{$mid}.webp"),
                'srcset' => collect($widths)->map(fn ($w) => asset("{$photo['src']}-{$w}.webp")." {$w}w")->implode(', '),
                'position' => $position,
                'credit' => $photo['credit'] ?? null,
            ];
        }

        return null;
    }

    /** Public URL of the cover photo (see cover()), or null. */
    public function getCoverImageUrlAttribute(): ?string
    {
        return $this->cover()['url'] ?? null;
    }

    public function getCoverImageSrcsetAttribute(): ?string
    {
        return $this->cover()['srcset'] ?? null;
    }

    /** Attribution for a licensed default photo; null for the area's own photos. */
    public function getCoverCreditAttribute(): ?array
    {
        return $this->cover()['credit'] ?? null;
    }

    /**
     * Gallery photos ready for views: src, srcset, alt, width, height.
     * gallery_images holds [{key, alt, width, height}, …] in display order.
     *
     * @return \Illuminate\Support\Collection<int, array{key: string, src: string, srcset: string, large: string, alt: string, width: int, height: int}>
     */
    public function getGalleryAttribute(): Collection
    {
        return collect($this->gallery_images ?? [])
            ->filter(fn ($p) => is_array($p) && ResponsiveImage::isKey($p['key'] ?? null))
            ->map(fn ($p) => [
                'key' => $p['key'],
                'src' => ResponsiveImage::url($p['key']),
                'srcset' => ResponsiveImage::srcset($p['key']),
                'large' => ResponsiveImage::url($p['key'], 1920),
                'alt' => (string) ($p['alt'] ?? ''),
                'width' => (int) ($p['width'] ?? 4),
                'height' => (int) ($p['height'] ?? 3),
            ])
            ->values();
    }

    /**
     * Visual identity from config/areas.php (theme, headline, colours).
     *
     * @return array{theme: string, headline: ?string, tint: string, accent: string, photo?: array}
     */
    public function getIdentityAttribute(): array
    {
        return array_merge(config('areas.default'), config('areas.identity.'.strtoupper((string) $this->code), []));
    }

    /** One of the five main conservation areas (vs. a rehabilitation project). */
    public function getIsFeaturedAttribute(): bool
    {
        return in_array(strtoupper((string) $this->code), config('areas.featured', []), true);
    }

    /** A map link for the stored coordinates, or null. */
    public function getMapUrlAttribute(): ?string
    {
        if ($this->latitude === null || $this->longitude === null) {
            return null;
        }

        return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($this->latitude . ',' . $this->longitude);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort_order');
    }
}
