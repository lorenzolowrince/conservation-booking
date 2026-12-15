<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AvailabilityMatrix;
use App\Services\SystemStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Admin > Availability Calendar (docs/availability-calendar.md): the
 * availability dashboard for accommodations (rooms) and packages (guest
 * places), with the Quick Availability Lookup. Figures come from
 * AvailabilityMatrix, which follows the booking engine's rules.
 */
class AvailabilityCalendarController extends Controller
{
    public const PERIODS = [7, 14, 21];

    public function index(Request $request, AvailabilityMatrix $matrix)
    {
        $user = $request->user();
        $view = $request->input('view') === AvailabilityMatrix::PACKAGES ? AvailabilityMatrix::PACKAGES : AvailabilityMatrix::ACCOMMODATIONS;
        $days = in_array((int) $request->input('days'), self::PERIODS, true) ? (int) $request->input('days') : 14;
        $today = AvailabilityMatrix::today();
        $start = $this->date($request->input('start')) ?? $today->copy();
        $areas = $matrix->areas($user);
        $areaId = $areas->contains('id', (int) $request->input('area_id')) ? (int) $request->input('area_id') : null;

        $data = null;
        $error = false;
        try {
            $data = $matrix->build($user, $view, $start, $days, $areaId);
        } catch (\Throwable $e) {
            report($e);
            $error = true;
        }

        return view('admin.availability-calendar.index', [
            'view' => $view,
            'days' => $days,
            'start' => $start,
            'end' => $start->copy()->addDays($days - 1),
            'today' => $today,
            'areas' => $areas,
            'areaId' => $areaId,
            'data' => $data,
            'error' => $error,
            'lookup' => $this->lookup($request, $matrix, $view, $areaId, $today),
            'updatedAt' => now(SystemStatus::DISPLAY_TIMEZONE),
        ]);
    }

    /** Quick Availability Lookup, when the form was sent (lookup=1). */
    private function lookup(Request $request, AvailabilityMatrix $matrix, string $view, ?int $areaId, Carbon $today): ?array
    {
        if (! $request->boolean('lookup')) {
            return null;
        }

        $in = $this->date($request->input('check_in'));
        $out = $this->date($request->input('check_out'));
        $guests = (int) $request->input('guests', 2);
        $errors = [];
        if (! $in) {
            $errors[] = 'Choose a check-in date.';
        } elseif ($in->lt($today)) {
            $errors[] = 'The check-in date is in the past.';
        }
        if (! $out) {
            $errors[] = 'Choose a check-out date.';
        } elseif ($in && $out->lte($in)) {
            $errors[] = 'The check-out date must be after the check-in date.';
        } elseif ($in && $in->diffInDays($out) > 60) {
            $errors[] = 'Look up stays of 60 nights or fewer.';
        }
        if ($guests < 1 || $guests > 200) {
            $errors[] = 'Enter between 1 and 200 guests.';
        }

        $base = [
            'check_in' => $in, 'check_out' => $out, 'guests' => max(1, min(200, $guests)),
            'q' => trim((string) $request->input('q')), 'errors' => $errors, 'results' => [],
        ];
        if ($errors) {
            return $base;
        }

        try {
            $base['results'] = $matrix->lookup($request->user(), $view, $areaId, $in, $out, $base['guests'], $base['q']);
        } catch (\Throwable $e) {
            report($e);
            $base['errors'][] = 'Unable to load availability information. Please try again.';
        }

        return $base;
    }

    private function date($value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            return Carbon::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }
    }
}
