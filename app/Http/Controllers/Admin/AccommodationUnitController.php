<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccommodationType;
use App\Models\AccommodationUnit;
use App\Models\ActivityLog;
use App\Models\Booking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The named rooms of one accommodation type. The type's unit count still
 * decides availability; it can be matched to the number of rooms in use.
 */
class AccommodationUnitController extends Controller
{
    /** Room / Unit Management: every accommodation in the user's areas with its rooms. */
    public function overview(Request $request)
    {
        $filterArea = $this->areaFilter($request, 'units.view');
        $types = $this->access()->scope(AccommodationType::query(), $request->user(), 'units.view')
            ->when($filterArea, fn ($q) => $q->where('conservation_area_id', $filterArea->id))
            ->with('conservationArea:id,short_name,sort_order')
            ->withCount(['units', 'units as active_units_count' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('conservation_area_id')->orderBy('name')->get();

        return view('admin.accommodation-units.overview', compact('types', 'filterArea'));
    }

    public function index(AccommodationType $accommodationType)
    {
        $accommodationType->load('conservationArea');
        $units = $accommodationType->units()->withCount('bookings')->get();

        // Who is in each room today, and the next arrival.
        $today = today()->toDateString();
        $stays = DB::table('booking_rooms')
            ->join('bookings', 'bookings.id', '=', 'booking_rooms.booking_id')
            ->whereIn('booking_rooms.accommodation_unit_id', $units->pluck('id'))
            ->whereIn('bookings.status', Booking::ACTIVE_STATUSES)
            ->whereDate('bookings.check_out_date', '>', $today)
            ->orderBy('bookings.check_in_date')
            ->get(['booking_rooms.accommodation_unit_id', 'bookings.id', 'bookings.booking_ref', 'bookings.contact_name', 'bookings.check_in_date', 'bookings.check_out_date'])
            ->groupBy('accommodation_unit_id');

        $activeCount = $units->where('is_active', true)->count();

        return view('admin.accommodation-units.index', [
            'type' => $accommodationType,
            'units' => $units,
            'stays' => $stays,
            'activeCount' => $activeCount,
            'today' => $today,
        ]);
    }

    public function store(Request $request, AccommodationType $accommodationType)
    {
        $data = $request->validate([
            'mode' => 'required|in:single,series',
            'name' => 'required_if:mode,single|nullable|string|max:100',
            'prefix' => 'required_if:mode,series|nullable|string|max:80',
            'from' => 'required_if:mode,series|nullable|integer|min:0|max:9999',
            'to' => 'required_if:mode,series|nullable|integer|min:0|max:9999|gte:from',
            'notes' => 'nullable|string|max:255',
        ]);

        $names = $data['mode'] === 'single'
            ? [trim($data['name'])]
            : array_map(fn ($n) => trim($data['prefix']) . ' ' . $n, range((int) $data['from'], (int) $data['to']));

        if (count($names) > 200) {
            throw ValidationException::withMessages(['to' => 'Add at most 200 rooms at a time.']);
        }

        $existing = $accommodationType->units()->pluck('name')->map(fn ($n) => mb_strtolower($n))->all();
        $clash = array_values(array_filter($names, fn ($n) => in_array(mb_strtolower($n), $existing, true)));
        if ($clash) {
            throw ValidationException::withMessages(['name' => 'Already exists: ' . implode(', ', array_slice($clash, 0, 5)) . '.']);
        }

        $order = (int) $accommodationType->units()->max('sort_order');
        DB::transaction(function () use ($names, $accommodationType, $data, &$order) {
            foreach ($names as $name) {
                AccommodationUnit::create([
                    'accommodation_type_id' => $accommodationType->id,
                    'name' => $name,
                    'notes' => $data['notes'] ?? null,
                    'sort_order' => ++$order,
                ]);
            }
        });

        ActivityLog::record(ActivityLog::ACTION_RECORD_CREATED, $accommodationType,
            count($names) . " room(s) added to {$accommodationType->name}: " . mb_strimwidth(implode(', ', $names), 0, 150, '…'),
            changes: ['after' => $names]);

        return back()->with('success', count($names) === 1 ? "Room \"{$names[0]}\" added." : count($names) . ' rooms added.');
    }

    public function update(Request $request, AccommodationUnit $unit)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100',
                Rule::unique('accommodation_units', 'name')->where('accommodation_type_id', $unit->accommodation_type_id)->ignore($unit->id)],
            'notes' => 'nullable|string|max:255',
            'is_active' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0|max:100000',
        ]);
        $data['is_active'] = $request->boolean('is_active');
        $data['sort_order'] = $data['sort_order'] ?? $unit->sort_order;

        $before = $unit->only(array_keys($data));
        $unit->update($data);
        $changed = array_keys($unit->getChanges());
        $changed = array_values(array_diff($changed, ['updated_at']));

        if ($changed) {
            ActivityLog::record(ActivityLog::ACTION_RECORD_UPDATED, $unit,
                "Room {$unit->name} ({$unit->accommodationType->name}) updated.",
                changes: ['before' => array_intersect_key($before, array_flip($changed)), 'after' => $unit->only($changed)]);
        }

        return back()->with('success', "Room \"{$unit->name}\" saved.");
    }

    public function destroy(AccommodationUnit $unit)
    {
        if ($unit->bookings()->exists()) {
            return back()->with('error', "\"{$unit->name}\" has been given to bookings, so it is kept for the record. Mark it out of use instead.");
        }

        ActivityLog::record(ActivityLog::ACTION_RECORD_DELETED, $unit,
            "Room {$unit->name} ({$unit->accommodationType->name}) deleted.", changes: ['before' => $unit->only(['name', 'notes'])]);
        $unit->delete();

        return back()->with('success', 'Room deleted.');
    }

    /** Set the unit count (used for availability) to the number of rooms in use. */
    public function matchCount(AccommodationType $accommodationType)
    {
        $active = $accommodationType->units()->where('is_active', true)->count();
        if ($active < 1) {
            return back()->with('error', 'Add at least one room in use first.');
        }

        $before = (int) $accommodationType->total_units;
        if ($before !== $active) {
            $accommodationType->update(['total_units' => $active]);
            ActivityLog::record(ActivityLog::ACTION_RECORD_UPDATED, $accommodationType,
                "Units of {$accommodationType->name} set to {$active} to match its rooms in use.",
                changes: ['before' => ['total_units' => $before], 'after' => ['total_units' => $active]]);
        }

        return back()->with('success', "{$accommodationType->name} now takes bookings for {$active} unit(s) at a time.");
    }
}
