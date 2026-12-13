<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ConservationArea;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AreaController extends Controller
{
    use \App\Http\Controllers\Concerns\RecordHelpers;

    public function index()
    {
        $areas = $this->access()->scope(ConservationArea::query(), auth()->user(), 'areas.view', 'id')
            ->withCount(['bookings', 'packages', 'accommodationTypes'])
            ->orderBy('sort_order')
            ->get();
        return view('admin.areas.index', compact('areas'));
    }

    public function create()
    {
        return view('admin.areas.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:10|unique:conservation_areas,code',
            'name' => 'required|string|max:255',
            'short_name' => 'required|string|max:255',
            'description' => 'required|string',
            'about' => 'nullable|string',
            'location' => 'required|string|max:255',
            'area_hectares' => 'nullable|integer|min:0',
            'best_time_to_visit' => 'nullable|string|max:100',
            'difficulty_level' => 'required|in:easy,moderate,challenging',
            'is_active' => 'boolean',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        $validated['is_active'] = $request->boolean('is_active');
        $validated['sort_order'] = $validated['sort_order'] ?? 0;
        $validated['slug'] = Str::slug($validated['name']);

        // Ensure slug uniqueness
        $slug = $validated['slug'];
        $count = 1;
        while (ConservationArea::where('slug', $validated['slug'])->exists()) {
            $validated['slug'] = $slug . '-' . $count++;
        }

        $area = ConservationArea::create($validated);

        return redirect()->route('admin.areas.show', $area)
            ->with('success', 'Conservation area created successfully.');
    }

    public function show(ConservationArea $area)
    {
        $area->load(['packages', 'accommodationTypes', 'bookings' => fn($q) => $q->latest()->take(5)]);
        return view('admin.areas.show', compact('area'));
    }

    public function edit(ConservationArea $area)
    {
        return view('admin.areas.edit', compact('area'));
    }

    public function update(Request $request, ConservationArea $area)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'short_name' => 'required|string|max:255',
            'description' => 'required|string',
            'about' => 'nullable|string',
            'location' => 'required|string|max:255',
            'contact_phone' => 'nullable|string|max:50',
            'contact_email' => 'nullable|email|max:255',
            'address' => 'nullable|string|max:1000',
            'visitor_info' => 'nullable|string|max:5000',
            'directions' => 'nullable|string|max:5000',
            'latitude' => 'nullable|numeric|between:-90,90|required_with:longitude',
            'longitude' => 'nullable|numeric|between:-180,180|required_with:latitude',
            'highlights' => 'nullable|string|max:5000',
            'wildlife' => 'nullable|string|max:5000',
            'area_hectares' => 'nullable|integer|min:0',
            'best_time_to_visit' => 'nullable|string|max:100',
            'difficulty_level' => 'required|in:easy,moderate,challenging',
            'is_active' => 'boolean',
            'sort_order' => 'integer|min:0',
        ]);

        foreach (['highlights', 'wildlife'] as $list) {
            $validated[$list] = collect(preg_split('/\R/', (string) ($validated[$list] ?? '')))
                ->map(fn ($line) => trim($line))->filter()->values()->all() ?: null;
        }

        $before = $area->only(array_keys($validated));
        $area->update($validated);
        $this->auditUpdate($area, $before, "Conservation area {$area->short_name} updated.");

        return redirect()->route('admin.areas.show', $area)
            ->with('success', 'Conservation area updated.');
    }

    public function destroy(ConservationArea $area)
    {
        if ($area->bookings()->exists()) {
            return back()->with('error', 'Cannot delete "' . $area->short_name . '" — it has existing bookings.');
        }

        $area->delete();

        return redirect()->route('admin.areas.index')
            ->with('success', '"' . $area->short_name . '" has been deleted.');
    }
}
