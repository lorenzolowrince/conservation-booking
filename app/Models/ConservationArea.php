<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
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

        if (is_file(public_path('images/' . $this->cover_image))) {
            return asset('images/' . $this->cover_image);
        }

        if (Storage::disk('public')->exists($this->cover_image)) {
            return Storage::disk('public')->url($this->cover_image);
        }

        return null;
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort_order');
    }
}
