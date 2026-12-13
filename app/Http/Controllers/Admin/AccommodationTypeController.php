<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\RecordHelpers;
use App\Models\AccommodationType;
use App\Models\ActivityLog;
use App\Models\ConservationArea;
use Illuminate\Http\Request;

class AccommodationTypeController extends Controller
{
    use RecordHelpers;

    private const AUDITED = ['conservation_area_id', 'name', 'type', 'description', 'capacity', 'total_units',
        'price_per_night', 'price_per_night_foreigner', 'amenities', 'image', 'is_active'];

    public const TYPES = ['chalet', 'suite', 'lodge', 'guesthouse', 'hostel', 'dormitory', 'camp', 'camping'];

    public function index()
    {
        $accommodationTypes = $this->access()->scope(AccommodationType::query(), auth()->user(), 'accommodation.view')
            ->with('conservationArea')->withCount('units')
            ->orderBy('conservation_area_id')
            ->orderBy('name')
            ->paginate(20);

        return view('admin.accommodation-types.index', compact('accommodationTypes'));
    }

    public function create()
    {
        $areas = $this->access()->scope(ConservationArea::active(), auth()->user(), 'accommodation.create', 'id')->get();
        $types = self::TYPES;

        return view('admin.accommodation-types.create', compact('areas', 'types'));
    }

    public function store(Request $request)
    {
        $validated = $this->validated($request);
        $this->authorizeArea('accommodation.create', (int) $validated['conservation_area_id']);
        $type = new AccommodationType($validated);
        $this->applyPhoto($request, $type, 'accommodation/' . $type->conservation_area_id);
        $type->save();
        ActivityLog::record(ActivityLog::ACTION_RECORD_CREATED, $type, "Accommodation \"{$type->name}\" created.",
            changes: ['after' => $type->only(self::AUDITED)]);

        return redirect()->route('admin.accommodation-types.index')->with('success', 'Accommodation type created.');
    }

    public function edit(AccommodationType $accommodationType)
    {
        $areas = $this->access()->scope(ConservationArea::active(), auth()->user(), 'accommodation.edit', 'id')->get();
        $types = self::TYPES;

        return view('admin.accommodation-types.edit', compact('accommodationType', 'areas', 'types'));
    }

    public function update(Request $request, AccommodationType $accommodationType)
    {
        $validated = $this->validated($request);
        // Moving it to another area needs the same right in that area too.
        $this->authorizeArea('accommodation.edit', (int) $validated['conservation_area_id']);
        $before = $accommodationType->only(self::AUDITED);
        $accommodationType->fill($validated);
        $this->applyPhoto($request, $accommodationType, 'accommodation/' . $accommodationType->conservation_area_id);
        $accommodationType->save();
        $this->auditUpdate($accommodationType, $before, "Accommodation \"{$accommodationType->name}\" updated.");

        return redirect()->route('admin.accommodation-types.index')->with('success', 'Accommodation type updated.');
    }

    public function destroy(AccommodationType $accommodationType)
    {
        if ($accommodationType->bookings()->exists()) {
            return back()->with('error', '"' . $accommodationType->name . '" has existing bookings and cannot be deleted.');
        }

        ActivityLog::record(ActivityLog::ACTION_RECORD_DELETED, $accommodationType, "Accommodation \"{$accommodationType->name}\" deleted.",
            changes: ['before' => $accommodationType->only(self::AUDITED)]);
        $accommodationType->delete();

        return redirect()->route('admin.accommodation-types.index')->with('success', 'Accommodation type deleted.');
    }

    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'conservation_area_id' => 'required|exists:conservation_areas,id',
            'name' => 'required|string|max:255',
            'type' => 'required|in:' . implode(',', self::TYPES),
            'description' => 'nullable|string',
            'capacity' => 'required|integer|min:1',
            'total_units' => 'required|integer|min:1',
            'price_per_night' => 'required|numeric|min:0',
            'price_per_night_foreigner' => 'nullable|numeric|min:0',
            'amenities' => 'nullable|string',
            'is_active' => 'boolean',
        ] + $this->photoRules(), $this->photoMessages());

        $validated['is_active'] = $request->boolean('is_active');
        unset($validated['photo'], $validated['remove_photo']);

        $validated['amenities'] = collect(explode("\n", (string) $request->input('amenities')))
            ->map(fn ($line) => trim($line))
            ->filter()
            ->values()
            ->all();

        return $validated;
    }
}
