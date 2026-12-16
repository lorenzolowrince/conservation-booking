<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\DestinationPhoto;
use App\Models\User;
use App\Support\Destinations;
use App\Support\ResponsiveImage;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Photos for the destinations that are not a conservation area (e.g.
 * Community-Based Tourism). Conservation areas keep their cover photo on
 * the area's own edit page. These photos are not tied to an area, so
 * changing one needs the gallery permission with "All areas".
 */
class DestinationPhotoController extends Controller
{
    public function index(Request $request)
    {
        $destinations = collect(Destinations::withoutArea())->map(fn (array $d, string $key) => $d + [
            'key' => $key,
            'photo' => Destinations::photo($key),
            'record' => DestinationPhoto::firstWhere('destination', $key),
        ]);

        return view('admin.destination-photos.index', [
            'destinations' => $destinations,
            'canEdit' => $this->allowed($request->user(), 'galleries.edit'),
            'canDelete' => $this->allowed($request->user(), 'galleries.delete'),
        ]);
    }

    public function update(Request $request, string $destination)
    {
        $d = $this->destination($destination);
        abort_unless($this->allowed($request->user(), 'galleries.edit'), 403);

        $data = $request->validate([
            'photo' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:20480', 'dimensions:min_width='.ResponsiveImage::MIN_WIDTH],
            'credit' => ['nullable', 'string', 'max:200'],
        ], [
            'photo.dimensions' => 'Photos must be at least '.ResponsiveImage::MIN_WIDTH.' pixels wide so they stay sharp on large screens.',
            'photo.max' => 'Photos must be 20 MB or smaller.',
        ]);

        $record = DestinationPhoto::firstWhere('destination', $destination);
        if (! $request->hasFile('photo') && ! $record) {
            return back()->withErrors(['photo' => 'Choose a photo to upload.']);
        }

        $key = $record?->image_key;
        if ($request->hasFile('photo')) {
            try {
                $key = ResponsiveImage::store($request->file('photo'), 'destinations/'.$destination)['key'];
            } catch (RuntimeException) {
                return back()->withErrors(['photo' => 'That file could not be read as a photo.']);
            }
            if ($record) {
                ResponsiveImage::delete($record->image_key);
            }
        }

        $record = DestinationPhoto::updateOrCreate(['destination' => $destination], [
            'image_key' => $key,
            'credit' => trim((string) ($data['credit'] ?? '')) ?: null,
            'updated_by' => $request->user()->id,
        ]);

        ActivityLog::record(ActivityLog::ACTION_RECORD_UPDATED, $record,
            $request->hasFile('photo') ? "Photo of {$d['name']} uploaded." : "Photo credit of {$d['name']} changed.");

        return back()->with('success', $request->hasFile('photo') ? "Photo of {$d['name']} updated." : 'Photo credit saved.');
    }

    public function destroy(Request $request, string $destination)
    {
        $d = $this->destination($destination);
        abort_unless($this->allowed($request->user(), 'galleries.delete'), 403);

        $record = DestinationPhoto::firstWhere('destination', $destination);
        if ($record) {
            ResponsiveImage::delete($record->image_key);
            $record->delete();
            ActivityLog::record(ActivityLog::ACTION_RECORD_DELETED, null, "Photo of {$d['name']} removed.");
        }

        return back()->with('success', "Photo of {$d['name']} removed.");
    }

    /** @return array<string, mixed> */
    private function destination(string $key): array
    {
        $d = Destinations::withoutArea()[$key] ?? null;
        abort_unless($d, 404);

        return $d;
    }

    /** Not tied to an area: needs the permission everywhere ("All areas"). */
    private function allowed(User $user, string $permission): bool
    {
        return $user->can($permission) && ($user->role === User::ROLE_SUPER_ADMIN || $user->all_areas);
    }
}
