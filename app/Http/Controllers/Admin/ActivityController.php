<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\ActivityLog;
use App\Models\AddOnItem;
use App\Models\ConservationArea;
use App\Models\RateCard;
use App\Support\ResponsiveImage;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Activities Management: activities and attractions per conservation area. */
class ActivityController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $areas = $this->access()->areas($user, 'activities.view');
        $areaId = $request->integer('area') ?: null;
        if ($areaId && ! $areas->contains('id', $areaId)) {
            abort(403, 'You do not have access to this conservation area.');
        }

        $activities = $this->access()->scope(Activity::query(), $user, 'activities.view')
            ->when($areaId, fn ($q) => $q->where('conservation_area_id', $areaId))
            ->with('conservationArea:id,short_name,sort_order')
            ->orderBy('conservation_area_id')->orderBy('sort_order')->orderBy('name')
            ->paginate(30)->withQueryString();

        return view('admin.activities.index', compact('activities', 'areas'));
    }

    public function create(Request $request)
    {
        $areas = $this->access()->scope(ConservationArea::query()->orderBy('sort_order'), $request->user(), 'activities.create', 'id')->get();

        return view('admin.activities.form', [
            'activity' => new Activity(['is_active' => true, 'conservation_area_id' => $request->integer('area') ?: null]),
            'areas' => $areas,
            'addOns' => $this->addOns($areas->pluck('id')->all()),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, null);
        $this->authorizeArea('activities.create', (int) $data['conservation_area_id']);

        $data['slug'] = $this->uniqueSlug($data['name'], (int) $data['conservation_area_id']);
        $activity = new Activity($data);
        $this->applyPhoto($request, $activity);
        $activity->save();

        ActivityLog::record(ActivityLog::ACTION_RECORD_CREATED, $activity,
            "Activity \"{$activity->name}\" added.", changes: ['after' => $this->snapshot($activity)]);

        return redirect()->route('admin.activities.index', ['area' => $activity->conservation_area_id])->with('success', "Activity \"{$activity->name}\" added.");
    }

    public function edit(Activity $activity)
    {
        $areas = ConservationArea::whereKey($activity->conservation_area_id)->get();

        return view('admin.activities.form', [
            'activity' => $activity,
            'areas' => $areas,
            'addOns' => $this->addOns([$activity->conservation_area_id]),
        ]);
    }

    public function update(Request $request, Activity $activity)
    {
        $data = $this->validated($request, $activity);
        $before = $this->snapshot($activity);

        $activity->fill($data);
        if ($activity->isDirty('name')) {
            $activity->slug = $this->uniqueSlug($activity->name, $activity->conservation_area_id, $activity->id);
        }
        $this->applyPhoto($request, $activity);
        $activity->save();

        $after = $this->snapshot($activity);
        $changed = array_keys(array_diff_assoc(array_map('strval', $after), array_map('strval', $before)));
        if ($changed) {
            ActivityLog::record(ActivityLog::ACTION_RECORD_UPDATED, $activity, "Activity \"{$activity->name}\" updated.",
                changes: ['before' => array_intersect_key($before, array_flip($changed)), 'after' => array_intersect_key($after, array_flip($changed))]);
        }

        return redirect()->route('admin.activities.index', ['area' => $activity->conservation_area_id])->with('success', "Activity \"{$activity->name}\" saved.");
    }

    public function destroy(Activity $activity)
    {
        ActivityLog::record(ActivityLog::ACTION_RECORD_DELETED, $activity,
            "Activity \"{$activity->name}\" deleted.", changes: ['before' => $this->snapshot($activity)]);
        ResponsiveImage::delete($activity->image);
        $activity->delete();

        return back()->with('success', 'Activity deleted.');
    }

    // ---- helpers ------------------------------------------------------

    private function validated(Request $request, ?Activity $activity): array
    {
        $areaId = $activity?->conservation_area_id ?? $request->integer('conservation_area_id');

        $data = $request->validate([
            'conservation_area_id' => $activity ? 'prohibited' : 'required|integer|exists:conservation_areas,id',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:5000',
            'duration_hours' => 'nullable|integer|min:0|max:240',
            'duration_mins' => 'nullable|integer|min:0|max:59',
            'schedule' => 'nullable|string|max:255',
            'min_pax' => 'nullable|integer|min:1|max:1000',
            'max_pax' => 'nullable|integer|min:1|max:1000|gte:min_pax',
            'add_on_code' => ['nullable', 'string', 'max:50',
                Rule::exists('add_on_items', 'code')->where('conservation_area_id', $areaId)],
            'price_malaysian' => 'nullable|numeric|min:0|max:1000000',
            'price_non_malaysian' => 'nullable|numeric|min:0|max:1000000',
            'price_unit' => ['nullable', Rule::in(array_keys(Activity::UNITS))],
            'photo' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:20480', 'dimensions:min_width=640'],
            'image_alt' => 'nullable|string|max:200',
            'remove_photo' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0|max:9999',
        ], [
            'add_on_code.exists' => 'That rate-card add-on does not belong to this conservation area.',
            'photo.dimensions' => 'Photos must be at least 640 pixels wide.',
            'max_pax.gte' => 'The maximum group size cannot be smaller than the minimum.',
        ]);

        $minutes = (int) ($data['duration_hours'] ?? 0) * 60 + (int) ($data['duration_mins'] ?? 0);
        $data['duration_minutes'] = $minutes ?: null;
        $data['is_active'] = $request->boolean('is_active');
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        unset($data['duration_hours'], $data['duration_mins'], $data['photo'], $data['remove_photo']);

        return $data;
    }

    private function applyPhoto(Request $request, Activity $activity): void
    {
        if ($request->hasFile('photo')) {
            try {
                $image = ResponsiveImage::store($request->file('photo'), 'activities/' . $activity->conservation_area_id);
            } catch (RuntimeException) {
                throw \Illuminate\Validation\ValidationException::withMessages(['photo' => 'That file could not be read as a photo.']);
            }
            ResponsiveImage::delete($activity->getOriginal('image'));
            $activity->image = $image['key'];
        } elseif ($request->boolean('remove_photo') && $activity->image) {
            ResponsiveImage::delete($activity->image);
            $activity->image = null;
        }
    }

    private function uniqueSlug(string $name, int $areaId, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'activity';
        $slug = $base;
        for ($i = 2; Activity::where('conservation_area_id', $areaId)->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /** Add-ons on the card active today (else the newest card) of these areas, for the price link. */
    private function addOns(array $areaIds)
    {
        $card = RateCard::activeOn(now()) ?? RateCard::orderByDesc('valid_from')->first();
        if (! $card) {
            return collect();
        }

        return AddOnItem::where('rate_card_id', $card->id)->whereIn('conservation_area_id', $areaIds)
            ->orderBy('conservation_area_id')->orderBy('name')->get();
    }

    private function snapshot(Activity $a): array
    {
        return $a->only(['conservation_area_id', 'name', 'description', 'duration_minutes', 'schedule', 'min_pax', 'max_pax',
            'add_on_code', 'price_malaysian', 'price_non_malaysian', 'price_unit', 'image', 'image_alt', 'is_active', 'sort_order']);
    }
}
