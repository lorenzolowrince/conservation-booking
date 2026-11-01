<?php

namespace App\Http\Controllers;

use App\Exceptions\AvailabilityException;
use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\Package;
use App\Services\AvailabilityResult;
use App\Services\AvailabilityService;
use App\Services\BookingCreationService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class BookingController extends Controller
{
    public function create(Request $request)
    {
        $areas = ConservationArea::active()
            ->with(['packages' => fn($q) => $q->where('is_active', true),
                    'accommodationTypes' => fn($q) => $q->where('is_active', true)])
            ->get();
        $selectedArea = null;
        $selectedPackage = null;

        if ($request->has('area')) {
            $selectedArea = ConservationArea::where('slug', $request->area)
                ->with(['packages' => fn($q) => $q->where('is_active', true),
                        'accommodationTypes' => fn($q) => $q->where('is_active', true)])
                ->first();
        }

        if ($request->has('package')) {
            $selectedPackage = Package::find($request->package);
        }

        return view('booking.create', compact('areas', 'selectedArea', 'selectedPackage'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'conservation_area_id' => 'required|exists:conservation_areas,id',
            'package_id' => 'nullable|exists:packages,id',
            'accommodation_type_id' => 'nullable|exists:accommodation_types,id',
            'booking_type' => 'required|in:package,accommodation_only,day_trip',
            'contact_name' => 'required|string|max:255',
            'contact_email' => 'required|email|max:255',
            'contact_phone' => 'required|string|max:30',
            'contact_nationality' => 'required|string|max:100',
            'check_in_date' => 'required|date|after_or_equal:today',
            'check_out_date' => 'required|date|after:check_in_date',
            'num_adults' => 'required|integer|min:1|max:20',
            'num_children' => 'required|integer|min:0|max:20',
            'special_requests' => 'nullable|string|max:1000',
        ]);

        try {
            $booking = app(BookingCreationService::class)->create($validated);
        } catch (AvailabilityException $e) {
            return back()->withInput()->withErrors(['availability' => $e->getMessage()]);
        }

        return redirect()->route('booking.confirmation', $booking->booking_ref)
            ->with('success', 'Booking submitted successfully!');
    }

    public function checkAvailability(Request $request)
    {
        $validated = $request->validate([
            'package_id' => 'nullable|exists:packages,id',
            'accommodation_type_id' => 'nullable|exists:accommodation_types,id',
            'check_in_date' => 'required|date',
            'check_out_date' => 'required|date|after:check_in_date',
            'num_adults' => 'required|integer|min:1',
            'num_children' => 'nullable|integer|min:0',
        ]);

        $result = app(AvailabilityService::class)->checkAvailability($validated);

        return response()->json($result->toArray());
    }

    /**
     * Per-day availability for the booking calendar. Each day is evaluated by
     * the same AvailabilityService the booking itself uses (one night, for the
     * requested party size), so the calendar can never disagree with the
     * rules. It is a guide only — the full stay is rechecked on submit.
     */
    public function calendar(Request $request)
    {
        $validated = $request->validate([
            'package_id' => 'nullable|required_without:accommodation_type_id|exists:packages,id',
            'accommodation_type_id' => 'nullable|exists:accommodation_types,id',
            'month' => 'required|date_format:Y-m',
            'months' => 'nullable|integer|min:1|max:2',
            'num_adults' => 'required|integer|min:1|max:20',
            'num_children' => 'nullable|integer|min:0|max:20',
        ]);

        $start = Carbon::createFromFormat('Y-m-d', $validated['month'] . '-01')->startOfDay();
        $end = $start->copy()->addMonthsNoOverflow((int) ($validated['months'] ?? 1));
        $today = today();
        $horizon = $today->copy()->addMonths(18);

        $availability = app(AvailabilityService::class);
        $days = [];

        for ($day = $start->copy()->max($today); $day->lt($end) && $day->lte($horizon); $day->addDay()) {
            $result = $availability->checkAvailability([
                'package_id' => $validated['package_id'] ?? null,
                'accommodation_type_id' => $validated['accommodation_type_id'] ?? null,
                'check_in_date' => $day->toDateString(),
                'check_out_date' => $day->copy()->addDay()->toDateString(),
                'num_adults' => $validated['num_adults'],
                'num_children' => $validated['num_children'] ?? 0,
            ]);

            $days[$day->toDateString()] = $this->calendarStatus($result);
        }

        return response()->json(['days' => $days]);
    }

    private function calendarStatus(AvailabilityResult $result): string
    {
        if ($result->blocked) {
            return 'blocked';
        }
        if (! $result->available) {
            return 'full';
        }

        // Same "limited" threshold as the admin availability calendar.
        $limited = fn(?int $remaining, ?int $total) => $total !== null && $remaining !== null
            && $remaining <= max(1, (int) ($total * 0.25));

        if ($result->package && $limited($result->package['remaining'], $result->package['capacity'])) {
            return 'limited';
        }
        if ($result->accommodation && $limited($result->accommodation['remaining_units'], $result->accommodation['total_units'])) {
            return 'limited';
        }

        return 'available';
    }

    /**
     * Price estimate for the review step, from the same calculation used when
     * the booking is stored.
     */
    public function quote(Request $request)
    {
        $validated = $request->validate([
            'package_id' => 'nullable|exists:packages,id',
            'accommodation_type_id' => 'nullable|exists:accommodation_types,id',
            'contact_nationality' => 'required|string|max:100',
            'check_in_date' => 'required|date',
            'check_out_date' => 'required|date|after:check_in_date',
            'num_adults' => 'required|integer|min:1|max:20',
        ]);

        return response()->json(app(BookingCreationService::class)->quote($validated));
    }

    public function confirmation(string $ref)
    {
        $booking = Booking::where('booking_ref', $ref)
            ->with(['conservationArea', 'package', 'accommodationType'])
            ->firstOrFail();

        return view('booking.confirmation', compact('booking'));
    }

    public function track(Request $request)
    {
        $booking = null;
        if ($request->filled('ref')) {
            $booking = Booking::where('booking_ref', $request->ref)
                ->with(['conservationArea', 'package', 'accommodationType'])
                ->first();
        }
        return view('booking.track', compact('booking'));
    }

    public function myBookings()
    {
        $bookings = auth()->user()->bookings()
            ->with('conservationArea')
            ->latest()
            ->paginate(10);
        return view('booking.my-bookings', compact('bookings'));
    }
}
