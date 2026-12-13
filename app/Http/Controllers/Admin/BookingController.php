<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\AvailabilityException;
use App\Exceptions\DuplicateBookingException;
use App\Http\Controllers\Controller;
use App\Imports\BookingsImport;
use App\Models\AccommodationType;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\Package;
use App\Models\User;
use App\Services\AvailabilityService;
use App\Services\BookingMailer;
use App\Services\BookingCreationService;
use App\Services\PaymentService;
use App\Services\RoomAssignmentService;
use App\Services\Rates\BookingPricer;
use App\Services\Rates\BookingRateOptions;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Maatwebsite\Excel\Facades\Excel;

class BookingController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $query = Booking::with(['conservationArea', 'package', 'accommodationType', 'assignedTo', 'createdBy'])
            ->latest();
        $this->access()->scope($query, $user, 'bookings.view');
        $this->applyFilters($query, $request);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $bookings = $query->paginate(20)->withQueryString();

        // Summary for the same filters, across all statuses.
        $statsQuery = $this->access()->scope(Booking::query(), $user, 'bookings.view');
        $this->applyFilters($statsQuery, $request);
        $byStatus = $statsQuery->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $stats = [
            'total' => (int) $byStatus->sum(),
            'pending' => (int) ($byStatus['pending'] ?? 0),
            'confirmed' => (int) ($byStatus['confirmed'] ?? 0),
            'cancelled' => (int) ($byStatus['cancelled'] ?? 0),
            'completed' => (int) ($byStatus['completed'] ?? 0),
        ];

        $capacityDate = $request->filled('from') ? Carbon::parse($request->from)->startOfDay() : today();
        $capacity = $this->capacityOn($capacityDate, $request->integer('area') ?: null,
            $this->access()->areaIds($user, 'bookings.view'));

        $areas = $this->access()->scope(ConservationArea::query(), $user, 'bookings.view', 'id')->orderBy('name')
            ->with(['packages' => fn ($q) => $q->orderBy('name'), 'accommodationTypes' => fn ($q) => $q->orderBy('name')])
            ->get();

        return view('admin.bookings.index', compact('bookings', 'stats', 'capacity', 'capacityDate', 'areas'));
    }

    /** Filters shared by the list and its summary (everything except status). */
    private function applyFilters($query, Request $request): void
    {
        if ($request->filled('source')) {
            $query->where('source', $request->source);
        }

        if ($request->filled('area')) {
            $query->where('conservation_area_id', $request->area);
        }

        if ($request->filled('type')) {
            $query->where('booking_type', $request->type);
        }

        // "package:3" or "accommodation:5"
        if ($request->filled('resource') && preg_match('/^(package|accommodation):(\d+)$/', $request->resource, $m)) {
            $query->where($m[1] === 'package' ? 'package_id' : 'accommodation_type_id', (int) $m[2]);
        }

        // Stays that overlap the period (inclusive).
        if ($request->filled('from')) {
            $query->whereDate('check_out_date', '>=', $request->date('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('check_in_date', '<=', $request->date('to'));
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('booking_ref', 'like', "%{$search}%")
                  ->orWhere('contact_name', 'like', "%{$search}%")
                  ->orWhere('contact_email', 'like', "%{$search}%")
                  ->orWhere('contact_phone', 'like', "%{$search}%");
            });
        }
    }

    /**
     * Free capacity for one night, from the same availability rules used when
     * booking: accommodation units and package places.
     */
    private function capacityOn(Carbon $date, ?int $areaId, ?array $allowedAreaIds): array
    {
        // Only the areas this user may see; null means every area.
        $inScope = function ($q) use ($areaId, $allowedAreaIds) {
            if ($areaId) {
                $q->where('conservation_area_id', $areaId);
            }
            if ($allowedAreaIds !== null) {
                $q->whereIn('conservation_area_id', $allowedAreaIds ?: [0]);
            }
        };

        $availability = app(AvailabilityService::class);
        $next = $date->copy()->addDay();
        $units = ['free' => 0, 'total' => 0];
        $places = ['free' => 0, 'total' => 0];

        $accommodations = AccommodationType::where('is_active', true)->tap($inScope)->get(['id']);
        foreach ($accommodations as $acc) {
            $night = $availability->dailyAvailability(null, $acc->id, $date, $next, 0)[$date->toDateString()];
            $units['total'] += $night->accommodation['total_units'] ?? 0;
            $units['free'] += $night->blocked ? 0 : ($night->accommodation['remaining_units'] ?? 0);
        }

        $packages = Package::where('is_active', true)->whereNotNull('daily_capacity')->tap($inScope)->get(['id']);
        foreach ($packages as $pkg) {
            $night = $availability->dailyAvailability($pkg->id, null, $date, $next, 0)[$date->toDateString()];
            $places['total'] += $night->package['capacity'] ?? 0;
            $places['free'] += $night->blocked ? 0 : ($night->package['remaining'] ?? 0);
        }

        return ['units' => $units, 'places' => $places];
    }

    public function create(Request $request)
    {
        // Only the areas this user may book for.
        $areas = $this->access()->scope(ConservationArea::active(), $request->user(), 'bookings.create', 'id')
            ->with(['packages' => fn ($q) => $q->where('is_active', true),
                    'accommodationTypes' => fn ($q) => $q->where('is_active', true),
                    'bookingTypes',
                    'rateRoomTypes' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')])
            ->get();
        $staff = $this->assignableStaff();
        $rateOptions = app(BookingRateOptions::class)->forWizard();

        return view('admin.bookings.create', compact('areas', 'staff', 'rateOptions'));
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
            'check_in_date' => 'required|date',
            'check_out_date' => 'required|date|' . BookingPricer::checkOutRule($request->input('booking_type')),
            'num_adults' => 'required|integer|min:1|max:20',
            'num_children' => 'nullable|integer|min:0|max:20',
            'special_requests' => 'nullable|string|max:1000',
            'assigned_to' => 'nullable|exists:users,id',
            'channel' => 'nullable|in:' . implode(',', array_keys(Booking::CHANNELS)),
            'override' => 'nullable|boolean',
            'override_reason' => 'required_if:override,1|nullable|string|max:500',
        ] + BookingPricer::rules());

        $areaId = (int) $validated['conservation_area_id'];
        $this->authorizeArea('bookings.create', $areaId);
        $this->assertInArea($areaId, $validated['package_id'] ?? null, $validated['accommodation_type_id'] ?? null);
        $this->assertAssignable($validated['assigned_to'] ?? null, $areaId);

        BookingPricer::assertOffered($areaId, $validated['booking_type']);

        $validated['num_children'] = $validated['num_children'] ?? 0;

        $wantsOverride = $request->boolean('override');
        if ($wantsOverride && ! $request->user()->can('bookings.approve', $areaId)) {
            abort(403, 'You cannot override availability in this area.');
        }

        $validated['source'] = Booking::SOURCE_ADMIN;
        $validated['created_by'] = $request->user()->id;
        // Link to the guest's own account (if they have one), so it shows
        // under their "My bookings"; never to the staff member's account.
        $validated['user_id'] = $this->customerIdFor($validated['contact_email']);

        $service = app(BookingCreationService::class);

        try {
            $booking = $wantsOverride
                ? $service->createWithOverride($validated, $validated['override_reason'])
                : $service->create($validated);
        } catch (DuplicateBookingException $e) {
            return back()->withInput()->withErrors(['availability' => $e->adminMessage()]);
        } catch (AvailabilityException $e) {
            return back()->withInput()->withErrors(['availability' => $e->getMessage()]);
        }

        if ($request->boolean('notify_guest', true)) {
            app(BookingMailer::class)->received($booking);
        }

        return redirect()->route('admin.bookings.show', $booking)
            ->with('success', "Booking {$booking->booking_ref} created.");
    }

    /**
     * Live check for the manual booking form, before it is saved: availability
     * (the same rules as the public site), other bookings on the same
     * package/accommodation and dates, a duplicate for this guest, and the price.
     */
    public function check(Request $request)
    {
        $request->merge(BookingPricer::deriveCounts($request->all()));

        $validator = Validator::make($request->all(), [
            'conservation_area_id' => 'required|exists:conservation_areas,id',
            'booking_type' => 'required|in:' . implode(',', BookingPricer::TYPES),
            'package_id' => 'nullable|exists:packages,id',
            'accommodation_type_id' => 'nullable|exists:accommodation_types,id',
            'check_in_date' => 'required|date',
            'check_out_date' => 'required|date|' . BookingPricer::checkOutRule($request->input('booking_type')),
            'num_adults' => 'required|integer|min:1|max:20',
            'num_children' => 'nullable|integer|min:0|max:20',
            'contact_email' => 'nullable|email',
            'contact_nationality' => 'nullable|string|max:100',
        ] + BookingPricer::rules());

        if ($validator->fails()) {
            return response()->json(['ready' => false, 'errors' => $validator->errors()->all()]);
        }

        $data = $validator->validated();
        $this->authorizeArea('bookings.create', (int) $data['conservation_area_id']);
        $this->assertInArea((int) $data['conservation_area_id'], $data['package_id'] ?? null, $data['accommodation_type_id'] ?? null);
        $data['num_children'] = $data['num_children'] ?? 0;
        $data['contact_nationality'] = $data['contact_nationality'] ?? 'Malaysian';
        $packageId = $data['package_id'] ?? null;
        $accommodationId = $data['accommodation_type_id'] ?? null;

        $availability = null;
        $overlapping = [];
        if ($packageId || $accommodationId) {
            $availability = app(AvailabilityService::class)->checkAvailability($data)->toArray();
            $overlapping = Booking::activeOverlap($data['check_in_date'], $data['check_out_date'])
                ->when($packageId, fn ($q) => $q->where('package_id', $packageId))
                ->when(! $packageId, fn ($q) => $q->where('accommodation_type_id', $accommodationId))
                ->orderBy('check_in_date')->limit(10)
                ->get()
                ->map(fn (Booking $b) => [
                    'ref' => $b->booking_ref,
                    'url' => route('admin.bookings.show', $b),
                    'name' => $b->contact_name,
                    'dates' => $b->check_in_date->format('d M') . ' – ' . $b->check_out_date->format('d M Y'),
                    'pax' => $b->num_adults + $b->num_children,
                    'status' => $b->status,
                ])->all();
        }

        $duplicate = null;
        if (! empty($data['contact_email'])) {
            $existing = app(BookingCreationService::class)->findDuplicate($data);
            $duplicate = $existing ? ['ref' => $existing->booking_ref, 'url' => route('admin.bookings.show', $existing), 'status' => $existing->status] : null;
        }

        try {
            BookingPricer::assertOffered((int) $data['conservation_area_id'], $data['booking_type']);
            $quote = app(BookingCreationService::class)->quote($data);
            $quoteError = null;
        } catch (ValidationException $e) {
            $quote = null;
            $quoteError = collect($e->errors())->flatten()->first();
        }

        return response()->json([
            'ready' => true,
            'availability' => $availability,
            'overlapping' => $overlapping,
            'duplicate' => $duplicate,
            'quote' => $quote,
            'quote_error' => $quoteError,
        ]);
    }

    /** Edit the guest's details (not dates or price: use Reschedule for those). */
    public function updateDetails(Request $request, Booking $booking)
    {
        $data = $request->validate([
            'contact_name' => 'required|string|max:255',
            'contact_email' => 'required|email|max:255',
            'contact_phone' => 'required|string|max:30',
            'contact_nationality' => 'required|string|max:100',
            'special_requests' => 'nullable|string|max:1000',
            'channel' => 'nullable|in:' . implode(',', array_keys(Booking::CHANNELS)),
        ]);

        if ($booking->source !== Booking::SOURCE_ADMIN) {
            unset($data['channel']);
        }

        $before = $booking->only(array_keys($data));
        $booking->fill($data);
        $changed = array_keys($booking->getDirty());

        if (! $changed) {
            return back()->with('success', 'No changes to save.');
        }

        $booking->save();

        ActivityLog::record(
            ActivityLog::ACTION_BOOKING_UPDATED,
            $booking,
            "Booking {$booking->booking_ref} details updated (" . implode(', ', str_replace('_', ' ', $changed)) . ').',
            changes: ['before' => array_intersect_key($before, array_flip($changed)), 'after' => $booking->only($changed)],
        );

        return back()->with('success', 'Guest details updated.');
    }

    /** A package or accommodation from another area is refused. */
    private function assertInArea(int $areaId, mixed $packageId, mixed $accommodationTypeId): void
    {
        if ($packageId && (int) Package::whereKey($packageId)->value('conservation_area_id') !== $areaId) {
            throw ValidationException::withMessages(['package_id' => 'That package is not part of this conservation area.']);
        }
        if ($accommodationTypeId && (int) AccommodationType::whereKey($accommodationTypeId)->value('conservation_area_id') !== $areaId) {
            throw ValidationException::withMessages(['accommodation_type_id' => 'That accommodation is not part of this conservation area.']);
        }
    }

    /** Staff who could be given bookings: active admin-panel accounts. */
    private function assignableStaff(?int $areaId = null)
    {
        $access = $this->access();

        return User::whereIn('role', User::ADMIN_PANEL_ROLES)->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (User $u) => $areaId === null || $access->allows($u, 'bookings.view', $areaId))
            ->values();
    }

    /** A booking can only be assigned to someone who can see its area. */
    private function assertAssignable(mixed $userId, int $areaId): void
    {
        if (! $userId) {
            return;
        }
        $assignee = User::find($userId);
        if (! $assignee || ! $assignee->canAccessAdminPanel() || ! $this->access()->allows($assignee, 'bookings.view', $areaId)) {
            throw ValidationException::withMessages(['assigned_to' => 'That person does not have access to this conservation area.']);
        }
    }

    private function customerIdFor(string $email): ?int
    {
        return User::where('role', User::ROLE_USER)
            ->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($email))])
            ->value('id');
    }

    public function show(Booking $booking)
    {
        $booking->load(['conservationArea', 'package', 'accommodationType', 'priceLines', 'guests', 'user', 'assignedTo', 'createdBy', 'rooms']);

        $timeline = ActivityLog::where('subject_type', Booking::class)
            ->where('subject_id', $booking->id)
            ->latest('created_at')
            ->get();

        $staff = $this->assignableStaff($booking->conservation_area_id);

        $rooms = app(RoomAssignmentService::class);
        $roomOptions = $rooms->options($booking);
        $suggestedRooms = $booking->rooms->isEmpty() ? $rooms->suggest($booking) : [];

        $payments = $booking->payments()->with(['recordedBy', 'voidedBy'])->get();
        $paymentSummary = app(PaymentService::class)->summary($booking);

        return view('admin.bookings.show', compact('booking', 'timeline', 'staff', 'roomOptions', 'suggestedRooms', 'payments', 'paymentSummary'));
    }

    public function editReschedule(Booking $booking)
    {
        // A booking stays in its own area: only that area's options are offered.
        $areas = ConservationArea::whereKey($booking->conservation_area_id)
            ->with(['packages' => fn ($q) => $q->where('is_active', true),
                    'accommodationTypes' => fn ($q) => $q->where('is_active', true)])
            ->get();

        return view('admin.bookings.reschedule', compact('booking', 'areas'));
    }

    public function reschedule(Request $request, Booking $booking)
    {
        $validated = $request->validate([
            'package_id' => 'nullable|exists:packages,id',
            'accommodation_type_id' => 'nullable|exists:accommodation_types,id',
            'check_in_date' => 'required|date',
            'check_out_date' => 'required|date|after:check_in_date',
            'num_adults' => 'required|integer|min:1|max:20',
            'num_children' => 'nullable|integer|min:0|max:20',
        ]);
        $validated['num_children'] = $validated['num_children'] ?? 0;
        $this->assertInArea((int) $booking->conservation_area_id, $validated['package_id'] ?? null, $validated['accommodation_type_id'] ?? null);

        $availabilityParams = [
            'package_id' => $validated['package_id'] ?? null,
            'accommodation_type_id' => $validated['accommodation_type_id'] ?? null,
            'check_in_date' => $validated['check_in_date'],
            'check_out_date' => $validated['check_out_date'],
            'num_adults' => $validated['num_adults'],
            'num_children' => $validated['num_children'],
            'exclude_booking_id' => $booking->id,
        ];

        $availability = app(AvailabilityService::class);

        $precheck = $availability->checkAvailability($availabilityParams);
        if (! $precheck->available) {
            return back()->withInput()->withErrors(['availability' => $precheck->message]);
        }

        $before = [
            'package_id' => $booking->package_id,
            'accommodation_type_id' => $booking->accommodation_type_id,
            'check_in_date' => $booking->check_in_date->format('Y-m-d'),
            'check_out_date' => $booking->check_out_date->format('Y-m-d'),
            'num_adults' => $booking->num_adults,
            'num_children' => $booking->num_children,
        ];

        try {
            DB::transaction(function () use ($availability, $availabilityParams, $booking, $validated) {
                $recheck = $availability->checkAvailabilityForUpdate($availabilityParams);
                if (! $recheck->available) {
                    throw new AvailabilityException($recheck->message);
                }

                $booking->update([
                    'package_id' => $validated['package_id'] ?? null,
                    'accommodation_type_id' => $validated['accommodation_type_id'] ?? null,
                    'check_in_date' => $validated['check_in_date'],
                    'check_out_date' => $validated['check_out_date'],
                    'num_adults' => $validated['num_adults'],
                    'num_children' => $validated['num_children'],
                ]);
            });
        } catch (AvailabilityException $e) {
            return back()->withInput()->withErrors(['availability' => $e->getMessage()]);
        }

        ActivityLog::record(
            ActivityLog::ACTION_BOOKING_RESCHEDULED,
            $booking,
            "Booking {$booking->booking_ref} rescheduled.",
            changes: ['before' => $before, 'after' => $validated]
        );

        $removed = app(RoomAssignmentService::class)->revalidate($booking);

        if ($request->boolean('notify_guest', true) && in_array($booking->status, Booking::ACTIVE_STATUSES, true)) {
            app(BookingMailer::class)->changed($booking);
        }

        return redirect()->route('admin.bookings.show', $booking)->with('success', 'Booking rescheduled.'
            . ($removed ? ' These rooms no longer fit and were taken off: ' . implode(', ', $removed) . '. Please give rooms again.' : ''));
    }

    public function updateStatus(Request $request, Booking $booking)
    {
        $request->validate([
            'status' => 'required|in:pending,confirmed,cancelled,completed',
            'reason' => 'required_if:status,cancelled|nullable|string|max:500',
        ]);

        $newStatus = $request->status;
        $oldStatus = $booking->status;

        $wasInactive = in_array($oldStatus, ['cancelled', 'completed']);
        $becomingActive = in_array($newStatus, Booking::ACTIVE_STATUSES);

        if ($wasInactive && $becomingActive) {
            // The slot may have been taken by someone else since this
            // booking stopped consuming inventory -- re-verify before
            // reactivating it rather than silently overbooking.
            $availability = app(AvailabilityService::class)->checkAvailability([
                'package_id' => $booking->package_id,
                'accommodation_type_id' => $booking->accommodation_type_id,
                'check_in_date' => $booking->check_in_date->format('Y-m-d'),
                'check_out_date' => $booking->check_out_date->format('Y-m-d'),
                'num_adults' => $booking->num_adults,
                'num_children' => $booking->num_children,
                'exclude_booking_id' => $booking->id,
            ]);

            if (! $availability->available) {
                return back()->with('error', "Cannot reactivate this booking — {$availability->message}");
            }
        }

        $booking->status = $newStatus;
        if ($newStatus === 'confirmed') {
            $booking->confirmed_at = now();
        } elseif ($newStatus === 'cancelled') {
            $booking->cancelled_at = now();
            $booking->cancellation_reason = $request->reason;
        }
        $booking->save();

        ActivityLog::record(
            ActivityLog::ACTION_BOOKING_STATUS_CHANGED,
            $booking,
            "Booking {$booking->booking_ref} status changed from {$oldStatus} to {$newStatus}.",
            changes: ['from' => $oldStatus, 'to' => $newStatus],
            reason: $newStatus === 'cancelled' ? $request->reason : null,
        );

        $removed = app(RoomAssignmentService::class)->revalidate($booking);

        if ($request->boolean('notify_guest', true)) {
            app(BookingMailer::class)->statusChanged($booking, $oldStatus);
        }

        return back()->with('success', "Booking #{$booking->booking_ref} status updated to {$newStatus}."
            . ($removed ? ' Rooms released: ' . implode(', ', $removed) . '.' : ''));
    }

    public function assign(Request $request, Booking $booking)
    {
        $request->validate(['assigned_to' => 'nullable|exists:users,id']);
        $this->assertAssignable($request->assigned_to, (int) $booking->conservation_area_id);

        $oldName = $booking->assignedTo?->name ?? 'Unassigned';
        $booking->assigned_to = $request->assigned_to;
        $booking->save();
        $newName = $booking->fresh()->assignedTo?->name ?? 'Unassigned';

        ActivityLog::record(
            ActivityLog::ACTION_BOOKING_ASSIGNED,
            $booking,
            "Booking {$booking->booking_ref} reassigned from {$oldName} to {$newName}."
        );

        return back()->with('success', 'Assignment updated.');
    }

    /** Give named rooms to the booking (or take them away). */
    public function assignRooms(Request $request, Booking $booking)
    {
        $data = $request->validate([
            'rooms' => 'nullable|array',
            'rooms.*' => 'integer',
        ]);

        app(RoomAssignmentService::class)->assign($booking, $data['rooms'] ?? [], $request->user()->id);

        $names = $booking->rooms()->pluck('name')->all();

        return back()->with('success', $names ? 'Rooms saved: ' . implode(', ', $names) . '.' : 'Rooms cleared.');
    }

    public function addNote(Request $request, Booking $booking)
    {
        $request->validate(['admin_notes' => 'required|string|max:2000']);
        $booking->admin_notes = $request->admin_notes;
        $booking->save();

        return back()->with('success', 'Note saved.');
    }

    public function importForm()
    {
        return view('admin.bookings.import');
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:5120',
        ]);

        $import = new BookingsImport();
        Excel::import($import, $request->file('file'));

        return redirect()->route('admin.bookings.import.form')->with('import_result', [
            'imported' => $import->imported,
            'errors' => $import->errors,
        ]);
    }

    public function downloadTemplate()
    {
        $headers = [
            'booking_ref', 'conservation_area', 'package', 'accommodation_type',
            'contact_name', 'contact_email', 'contact_phone', 'contact_nationality',
            'booking_type', 'check_in_date', 'check_out_date', 'num_adults', 'num_children',
            'subtotal', 'tax', 'total_amount', 'status', 'payment_status',
            'payment_method', 'special_requests',
        ];

        $example = [
            '', 'DVCA', '', '', 'Jane Tan', 'jane@example.com', '+60123456789', 'Malaysian',
            'package', '2026-09-01', '2026-09-03', 2, 0,
            450, 0, 450, 'pending', 'unpaid', '', '',
        ];

        $csv = implode(',', $headers) . "\n" . implode(',', array_map(
            fn ($v) => str_contains((string) $v, ',') ? '"' . $v . '"' : $v,
            $example
        )) . "\n";

        return Response::make($csv, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="bookings-import-template.csv"',
        ]);
    }
}
