<?php

namespace App\Models\Concerns;

use App\Support\ResponsiveImage;

/** A record with one optional photo in its `image` column (ResponsiveImage key or a legacy storage path). */
trait HasPhoto
{
    public function getImageUrlAttribute(): ?string
    {
        if (! $this->image) {
            return null;
        }

        return ResponsiveImage::isKey($this->image) ? ResponsiveImage::url($this->image, 1280) : asset('storage/' . ltrim($this->image, '/'));
    }

    public function getImageSrcsetAttribute(): ?string
    {
        return $this->image && ResponsiveImage::isKey($this->image) ? ResponsiveImage::srcset($this->image) : null;
    }
}
