<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\AvailabilityException;
use App\Exceptions\DuplicateBookingException;
use App\Http\Controllers\Controller;
use App\Imports\BookingsImport;
use App\Models\AccommodationType;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Support\DayVisitProfile;
use App\Models\ConservationArea;
use App\Models\Package;
use App\Models\User;
use App\Services\AvailabilityService;
use App\Services\BookingMailer;
use App\Services\BookingCreationService;
use App\Services\PaymentConfirmation;
use App\Services\PaymentService;
use App\Services\ReceiptStore;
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
    /** Status filter value for the to-do list: proof of payment uploaded, not yet checked. */
    public const FILTER_TO_CHECK = 'pending_receipt';

    public function index(Request $request)
    {
        $user = $request->user();
        $query = Booking::with(['conservationArea', 'package', 'accommodationType', 'assignedTo', 'createdBy'])
            ->latest();
        $this->access()->scope($query, $user, 'bookings.view');
        $this->applyFilters($query, $request);
        $this->applyStatus($query, $request);

        $bookings = $query->paginate(20)->withQueryString();

        // Summary for the same filters, across all statuses: count and amount
        // (Booking::PAYABLE_COLUMN, the same figure as each row).
        $statsQuery = $this->access()->scope(Booking::query(), $user, 'bookings.view');
        $this->applyFilters($statsQuery, $request);
        $byStatus = (clone $statsQuery)->selectRaw('status, COUNT(*) as n, SUM(' . Booking::PAYABLE_COLUMN . ') as amount')
            ->groupBy('status')->get()->keyBy('status');
        $stats = ['total' => (int) $byStatus->sum('n'), 'total_amount' => round((float) $byStatus->sum('amount'), 2)];
        foreach (array_keys(Booking::STATUSES) as $status) {
            $stats[$status] = (int) ($byStatus[$status]->n ?? 0);
            $stats[$status . '_amount'] = round((float) ($byStatus[$status]->amount ?? 0), 2);
        }
        $stats['to_check'] = (clone $statsQuery)->receiptToCheck()->count();

        $capacityDate = $request->filled('from') ? Carbon::parse($request->from)->startOfDay() : today();
        $capacity = $this->capacityOn($capacityDate, $request->integer('area') ?: null,
            $this->access()->areaIds($user, 'bookings.view'));

        $areas = $this->access()->scope(ConservationArea::query(), $user, 'bookings.view', 'id')->orderBy('name')
            ->with(['packages' => fn ($q) => $q->orderBy('name'), 'accommodationTypes' => fn ($q) => $q->orderBy('name')])
            ->get();

        $canConfirm = $this->access()->areaIds($user, 'payments.approve') !== [];

        return view('admin.bookings.index', compact('bookings', 'stats', 'capacity', 'capacityDate', 'areas', 'canConfirm'));
    }

    private function applyStatus($query, Request $request): void
    {
        if ($request->status === self::FILTER_TO_CHECK) {
            $query->receiptToCheck();
        } elseif ($request->filled('status')) {
            $query->where('status', $request->status);
        }
    }

    /**
     * Bulk "Confirm": confirms the payment of each selected booking that is
     * still Pending and that the user may confirm; every other row is left
     * as it is and counted as skipped.
     */
    public function bulkConfirm(Request $request, PaymentConfirmation $confirmation)
    {
        $data = $request->validate(['ids' => 'required|array|min:1|max:200', 'ids.*' => 'integer']);
        $user = $request->user();
        $confirmed = [];
        $skipped = [];

        foreach (Booking::whereIn('id', $data['ids'])->orderBy('id')->get() as $booking) {
            if ($booking->status !== 'pending' || ! $user->can('payments.approve', $booking)) {
                $skipped[] = $booking->booking_ref;
                continue;
            }
            $result = $confirmation->confirm($booking, $user, true, via: 'bulk');
            $result['status_changed'] ? $confirmed[] = $booking->booking_ref : $skipped[] = $booking->booking_ref;
        }

        if ($confirmed || $skipped) {
            ActivityLog::record(ActivityLog::ACTION_BULK_CONFIRMED, null,
                'Bulk confirm: ' . count($confirmed) . ' confirmed, ' . count($skipped) . ' skipped (not pending or not allowed).',
                changes: ['confirmed' => $confirmed, 'skipped' => $skipped]);
        }

        return back()->with($confirmed ? 'success' : 'error',
            count($confirmed) . ' ' . str('booking')->plural(count($confirmed)) . ' confirmed'
            . ($skipped ? '; ' . count($skipped) . ' skipped because ' . (count($skipped) === 1 ? 'it was' : 'they were') . ' not pending (or not in your areas): ' . implode(', ', array_slice($skipped, 0, 10)) . (count($skipped) > 10 ? '…' : '') : '')
            . '.');
    }

    /** CSV of the bookings in the list (same filters): reference, name, item, amount, status, receipt, date. */
    public function export(Request $request)
    {
        $user = $request->user();
        $query = Booking::with(['conservationArea:id,short_name,name', 'package:id,name', 'accommodationType:id,name'])->latest();
        $this->access()->scope($query, $user, 'bookings.export');
        $this->applyFilters($query, $request);
        $this->applyStatus($query, $request);

        ActivityLog::record(ActivityLog::ACTION_RECORD_CREATED, null, 'Bookings and payments exported as CSV.',
            changes: ['filters' => $request->only(['search', 'status', 'source', 'area', 'type', 'resource', 'from', 'to'])]);

        // A cell starting with = + - @ would run as a formula in Excel.
        $cell = fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;

        return response()->streamDownload(function () use ($query, $cell) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 for Excel
            // Day Visit profile answers follow, one column each (blank for other bookings).
            $profileKeys = array_keys(DayVisitProfile::FIELDS);
            fputcsv($out, ['Reference', 'Name', 'Area', 'Item', 'Amount (RM)', 'Status', 'Payment status', 'Receipt uploaded', 'Receipt checked', 'Booked on', 'Check-in',
                'Adults', 'Children', ...array_map(fn ($k) => DayVisitProfile::FIELDS[$k][0], $profileKeys)]);
            $query->chunk(500, function ($bookings) use ($out, $cell, $profileKeys) {
                foreach ($bookings as $b) {
                    fputcsv($out, array_map($cell, [
                        $b->booking_ref, $b->contact_name, $b->conservationArea?->short_name ?? $b->conservationArea?->name,
                        $b->itemLabel(), number_format($b->payableAmount(), 2, '.', ''), ucfirst($b->status), ucfirst((string) $b->payment_status),
                        $b->hasReceipt() ? 'Yes' : 'No', $b->receipt_checked_at ? 'Yes' : 'No',
                        $b->created_at->toMalaysia()->format('Y-m-d'), $b->check_in_date->format('Y-m-d'),
                        $b->num_adults, $b->num_children,
                        ...array_map(fn ($k) => DayVisitProfile::display($b->visit_profile, $k) ?? '', $profileKeys),
                    ]));
                }
            });
            fclose($out);
        }, 'bookings-payments-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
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

        // A package booking that takes rooms through its room type keeps them;
        // its rooms follow the room type, not the accommodation picked here.
        if ($booking->room_count && $booking->booking_type === 'package') {
            $validated['accommodation_type_id'] = $booking->accommodation_type_id;
        }

        $availabilityParams = [
            'package_id' => $validated['package_id'] ?? null,
            'accommodation_type_id' => $validated['accommodation_type_id'] ?? null,
            'room_count' => $booking->booking_type === 'package' ? $booking->room_count : null,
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
            'status' => 'required|in:' . implode(',', array_keys(Booking::STATUSES)),
            'reason' => 'required_if:status,cancelled|nullable|string|max:500',
        ]);

        $newStatus = $request->status;
        $oldStatus = $booking->status;

        $wasInactive = ! in_array($oldStatus, Booking::ACTIVE_STATUSES, true);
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
                'room_count' => $booking->room_count,
                'exclude_booking_id' => $booking->id,
            ]);

            if (! $availability->available) {
                return back()->with('error', "Cannot reactivate this booking — {$availability->message}");
            }
        }

        if ($newStatus === 'confirmed') {
            // Confirming goes through the one confirmation path (status,
            // optional payment record, a single "confirmed" email).
            $record = $request->boolean('record_payment') && $request->user()->can('payments.approve', $booking);
            $result = app(PaymentConfirmation::class)->confirm($booking, $request->user(), $record,
                notifyGuest: $request->boolean('notify_guest', true));
            $removed = app(RoomAssignmentService::class)->revalidate($booking);

            return back()->with('success', ($result['status_changed'] ? "Booking #{$booking->booking_ref} confirmed." : "Booking #{$booking->booking_ref} was already confirmed.")
                . ($result['payment'] ? ' Payment of RM ' . number_format((float) $result['payment']->amount, 2) . ' recorded.' : '')
                . ($removed ? ' Rooms released: ' . implode(', ', $removed) . '.' : ''));
        }

        $booking->status = $newStatus;
        if ($newStatus === 'checked_in' && ! $booking->checked_in_at) {
            $booking->checked_in_at = now();
        }
        if ($newStatus === 'no_show') {
            $booking->no_show_at = now();
        }
        if ($newStatus === 'cancelled') {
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
