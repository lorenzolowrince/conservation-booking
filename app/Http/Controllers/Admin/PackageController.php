<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ConservationArea;
use App\Http\Controllers\Concerns\RecordHelpers;
use App\Models\ActivityLog;
use App\Models\Package;
use Illuminate\Http\Request;

class PackageController extends Controller
{
    use RecordHelpers;

    public function index(Request $request)
    {
        $filterArea = $this->areaFilter($request, 'packages.view');
        $packages = $this->access()->scope(Package::query(), auth()->user(), 'packages.view')
            ->when($filterArea, fn ($q) => $q->where('conservation_area_id', $filterArea->id))
            ->with('conservationArea')
            ->orderBy('conservation_area_id')
            ->orderBy('sort_order')
            ->paginate(20)->withQueryString();
        return view('admin.packages.index', compact('packages', 'filterArea'));
    }

    public function create()
    {
        $areas = $this->access()->scope(ConservationArea::active(), auth()->user(), 'packages.create', 'id')->get();
        return view('admin.packages.create', compact('areas'));
    }

    public function store(Request $request)
    {
        $validated = $this->validated($request, true);
        $this->authorizeArea('packages.create', (int) $validated['conservation_area_id']);

        $validated['slug'] = \Str::slug($validated['name']);
        $package = new Package($validated);
        $this->applyPhoto($request, $package, 'packages/' . $package->conservation_area_id);
        $package->save();
        ActivityLog::record(ActivityLog::ACTION_RECORD_CREATED, $package, "Package \"{$package->name}\" created.",
            changes: ['after' => $package->only(self::AUDITED)]);

        return redirect()->route('admin.packages.index')->with('success', 'Package created.');
    }

    public function edit(Package $package)
    {
        $areas = ConservationArea::whereKey($package->conservation_area_id)->get();
        return view('admin.packages.edit', compact('package', 'areas'));
    }

    public function update(Request $request, Package $package)
    {
        $validated = $this->validated($request, false);
        $before = $package->only(self::AUDITED);

        $package->fill($validated);
        $this->applyPhoto($request, $package, 'packages/' . $package->conservation_area_id);
        $package->save();
        $this->auditUpdate($package, $before, "Package \"{$package->name}\" updated.");

        return redirect()->route('admin.packages.index')->with('success', 'Package updated.');
    }

    public function destroy(Package $package)
    {
        ActivityLog::record(ActivityLog::ACTION_RECORD_DELETED, $package, "Package \"{$package->name}\" deleted.",
            changes: ['before' => $package->only(self::AUDITED)]);
        $package->delete();

        return redirect()->route('admin.packages.index')->with('success', 'Package deleted.');
    }

    private const AUDITED = ['conservation_area_id', 'name', 'description', 'duration_days', 'min_pax', 'max_pax', 'daily_capacity',
        'price_per_person', 'price_per_person_foreigner', 'inclusions', 'exclusions', 'image', 'is_active'];

    private function validated(Request $request, bool $creating): array
    {
        $validated = $request->validate([
            'conservation_area_id' => $creating ? 'required|exists:conservation_areas,id' : 'prohibited',
            'name' => 'required|string|max:255',
            'description' => 'required|string',
            'duration_days' => 'required|integer|min:1',
            'min_pax' => 'required|integer|min:1',
            'max_pax' => 'nullable|integer|min:1',
            'daily_capacity' => 'nullable|integer|min:1',
            'price_per_person' => 'required|numeric|min:0',
            'price_per_person_foreigner' => 'nullable|numeric|min:0',
            'inclusions' => 'nullable|string|max:5000',
            'exclusions' => 'nullable|string|max:5000',
            'is_active' => 'boolean',
        ] + $this->photoRules(), $this->photoMessages());

        foreach (['inclusions', 'exclusions'] as $list) {
            $validated[$list] = collect(preg_split('/\R/', (string) ($validated[$list] ?? '')))
                ->map(fn ($line) => trim($line))->filter()->values()->all();
        }
        unset($validated['photo'], $validated['remove_photo']);

        return $validated;
    }
}
