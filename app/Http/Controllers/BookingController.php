<?php

namespace App\Http\Controllers;

use App\Exceptions\AvailabilityException;
use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\Package;
use App\Services\AvailabilityResult;
use App\Services\AvailabilityService;
use App\Services\BookingCreationService;
use App\Services\Rates\BookingPricer;
use App\Services\Rates\BookingRateOptions;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class BookingController extends Controller
{
    public function create(Request $request)
    {
        $areas = ConservationArea::active()
            ->with(['packages' => fn($q) => $q->where('is_active', true),
                    'accommodationTypes' => fn($q) => $q->where('is_active', true),
                    'bookingTypes',
                    'rateRoomTypes' => fn($q) => $q->where('is_active', true)->orderBy('sort_order')])
            ->get();
        $rateOptions = app(BookingRateOptions::class)->forWizard();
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

        return view('booking.create', compact('areas', 'selectedArea', 'selectedPackage', 'rateOptions'));
    }

    public function store(Request $request)
    {
        $request->merge(BookingPricer::deriveCounts($request->all()));

        $validated = $request->validate([
            'conservation_area_id' => 'required|exists:conservation_areas,id',
            'package_id' => 'nullable|exists:packages,id',
            'accommodation_type_id' => 'nullable|exists:accommodation_types,id',
            'booking_type' => 'required|in:' . implode(',', BookingPricer::TYPES),
            'contact_name' => 'required|string|max:255',
            'contact_email' => 'required|email|max:255',
            'contact_phone' => 'required|string|max:30',
            'contact_nationality' => 'required|string|max:100',
            'check_in_date' => 'required|date|after_or_equal:today',
            'check_out_date' => 'required|date|' . BookingPricer::checkOutRule($request->input('booking_type')),
            'num_adults' => 'required|integer|min:1|max:20',
            'num_children' => 'required|integer|min:0|max:20',
            'special_requests' => 'nullable|string|max:1000',
        ] + BookingPricer::rules());

        BookingPricer::assertOffered((int) $validated['conservation_area_id'], $validated['booking_type']);

        try {
            $booking = app(BookingCreationService::class)->create($validated + ['source' => Booking::SOURCE_PUBLIC]);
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
     * Per-day availability for the booking calendar: one night per day, for the
     * requested party size, via AvailabilityService::dailyAvailability() (a
     * batched equivalent of checkAvailability()). It is a guide only — the full
     * stay is rechecked live and again on submit.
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
        $from = $start->copy()->max(today());
        $end = $end->min(today()->addMonths(18)->addDay());

        $results = $from->lt($end)
            ? app(AvailabilityService::class)->dailyAvailability(
                isset($validated['package_id']) ? (int) $validated['package_id'] : null,
                isset($validated['accommodation_type_id']) ? (int) $validated['accommodation_type_id'] : null,
                $from,
                $end,
                (int) $validated['num_adults'] + (int) ($validated['num_children'] ?? 0),
            )
            : [];

        return response()->json(['days' => array_map(fn ($r) => $this->calendarStatus($r), $results)]);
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
        $request->merge(BookingPricer::deriveCounts($request->all()));

        $validated = $request->validate([
            'conservation_area_id' => 'nullable|exists:conservation_areas,id',
            'booking_type' => 'nullable|in:' . implode(',', BookingPricer::TYPES),
            'package_id' => 'nullable|exists:packages,id',
            'accommodation_type_id' => 'nullable|exists:accommodation_types,id',
            'contact_nationality' => 'required|string|max:100',
            'check_in_date' => 'required|date',
            'check_out_date' => 'required|date|' . BookingPricer::checkOutRule($request->input('booking_type')),
            'num_adults' => 'required|integer|min:1|max:20',
            'num_children' => 'nullable|integer|min:0|max:20',
        ] + BookingPricer::rules());

        return response()->json(app(BookingCreationService::class)->quote($validated));
    }

    public function confirmation(string $ref)
    {
        $booking = Booking::where('booking_ref', $ref)
            ->with(['conservationArea', 'package', 'accommodationType', 'priceLines'])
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
