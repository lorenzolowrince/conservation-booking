<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ConservationArea;
use App\Support\ResponsiveImage;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Cover photo and gallery for a conservation area. Uses the existing
 * cover_image / gallery_images columns; every upload is converted to
 * WebP sizes by ResponsiveImage.
 */
class AreaPhotoController extends Controller
{
    private const MAX_GALLERY = 24;

    private function rules(): array
    {
        return ['required', 'image', 'mimes:jpeg,png,webp', 'max:20480', 'dimensions:min_width='.ResponsiveImage::MIN_WIDTH];
    }

    private function messages(): array
    {
        return [
            'dimensions' => 'Photos must be at least '.ResponsiveImage::MIN_WIDTH.' pixels wide so they stay sharp on large screens.',
            'max' => 'Photos must be 20 MB or smaller.',
        ];
    }

    private function directory(ConservationArea $area): string
    {
        return 'areas/'.strtolower($area->code);
    }

    public function updateCover(Request $request, ConservationArea $area)
    {
        $request->validate(['cover' => $this->rules()], $this->messages());

        try {
            $image = ResponsiveImage::store($request->file('cover'), $this->directory($area));
        } catch (RuntimeException) {
            return back()->withErrors(['cover' => 'That file could not be read as a photo.']);
        }

        ResponsiveImage::delete($area->cover_image);
        $area->update(['cover_image' => $image['key']]);

        return back()->with('success', 'Cover photo updated.');
    }

    public function destroyCover(ConservationArea $area)
    {
        ResponsiveImage::delete($area->cover_image);
        $area->update(['cover_image' => null]);

        return back()->with('success', 'Cover photo removed.');
    }

    public function storeGallery(Request $request, ConservationArea $area)
    {
        $existing = $area->gallery_images ?? [];
        $room = self::MAX_GALLERY - count($existing);

        $request->validate([
            'photos' => ['required', 'array', 'min:1', 'max:'.max($room, 0)],
            'photos.*' => $this->rules(),
            'alt' => ['nullable', 'string', 'max:200'],
        ], $this->messages() + [
            'photos.max' => 'A gallery holds up to '.self::MAX_GALLERY.' photos.',
        ]);

        foreach ($request->file('photos') as $file) {
            try {
                $image = ResponsiveImage::store($file, $this->directory($area).'/gallery');
            } catch (RuntimeException) {
                continue;
            }
            $existing[] = [
                'key' => $image['key'],
                'alt' => (string) $request->input('alt', ''),
                'width' => $image['width'],
                'height' => $image['height'],
            ];
        }

        $area->update(['gallery_images' => array_values($existing)]);

        return back()->with('success', 'Photos added. Describe each one below so screen-reader users know what it shows.');
    }

    /** Save alt text and order for every gallery photo at once. */
    public function updateGallery(Request $request, ConservationArea $area)
    {
        $data = $request->validate([
            'photos' => ['array'],
            'photos.*.key' => ['required', 'string'],
            'photos.*.alt' => ['nullable', 'string', 'max:200'],
        ]);

        $byKey = collect($area->gallery_images ?? [])->keyBy('key');

        $ordered = collect($data['photos'] ?? [])
            ->filter(fn ($p) => $byKey->has($p['key']))
            ->map(fn ($p) => array_merge($byKey[$p['key']], ['alt' => (string) ($p['alt'] ?? '')]))
            ->values();

        // Keep anything the form didn't mention (e.g. added in another tab).
        $rest = $byKey->except($ordered->pluck('key'))->values();

        $area->update(['gallery_images' => $ordered->concat($rest)->all()]);

        return back()->with('success', 'Gallery saved.');
    }

    public function destroyGalleryPhoto(Request $request, ConservationArea $area)
    {
        $key = (string) $request->validate(['key' => ['required', 'string']])['key'];
        $photos = collect($area->gallery_images ?? []);

        if (! $photos->contains('key', $key)) {
            return back()->with('error', 'That photo is no longer in the gallery.');
        }

        ResponsiveImage::delete($key);
        $area->update(['gallery_images' => $photos->reject(fn ($p) => ($p['key'] ?? null) === $key)->values()->all()]);

        return back()->with('success', 'Photo removed.');
    }
}
