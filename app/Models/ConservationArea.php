<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Support\ResponsiveImage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class ConservationArea extends Model
{
    use HasFactory;

    protected $fillable = [
        'code', 'name', 'short_name', 'slug', 'description', 'about',
        'location', 'area_hectares', 'cover_image', 'gallery_images',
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

    public function packages(): HasMany
    {
        return $this->hasMany(Package::class)->orderBy('sort_order');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * Public URL of the cover photo, or null when the file isn't actually
     * present (so views can fall back to the illustrated placeholder rather
     * than a broken image). Looks in public/images/ first — the place to
     * commit official photos, e.g. public/images/areas/dvca.jpg — then the
     * public storage disk.
     */
    public function getCoverImageUrlAttribute(): ?string
    {
        if (! $this->cover_image) {
            return null;
        }

        // Uploaded through the admin: a set of WebP sizes (see ResponsiveImage).
        if (ResponsiveImage::isKey($this->cover_image)) {
            return ResponsiveImage::exists($this->cover_image) ? ResponsiveImage::url($this->cover_image) : null;
        }

        if (is_file(public_path('images/' . $this->cover_image))) {
            return asset('images/' . $this->cover_image);
        }

        if (Storage::disk('public')->exists($this->cover_image)) {
            return Storage::disk('public')->url($this->cover_image);
        }

        return null;
    }

    /** srcset for an uploaded cover, or null for a single hand-placed file. */
    public function getCoverImageSrcsetAttribute(): ?string
    {
        return ResponsiveImage::isKey($this->cover_image) && $this->cover_image_url
            ? ResponsiveImage::srcset($this->cover_image)
            : null;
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
     * @return array{theme: string, headline: ?string, tint: string, accent: string, palette: int}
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

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort_order');
    }
}
