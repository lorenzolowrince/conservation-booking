<?php

namespace App\Services\Workspace;

use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\Grievance;
use App\Models\RateRoomType;
use App\Models\User;
use App\Services\AvailabilityMatrix;
use App\Services\Occupancy\OccupancyDashboard;
use App\Services\Occupancy\RoomNights;

/**
 * The area workspace (docs/area-workspace.md): what needs doing today in one
 * conservation area, links to every screen that updates it, and gaps in its
 * set-up. Every item is limited to what the person's permissions allow.
 */
class AreaWorkspace
{
    public function __construct(private RoomNights $roomNights) {}

    /**
     * To-do counts. Each: [label, count, href, tone]; tone "alert" when the
     * count needs action, "info" otherwise. Items the person cannot open are left out.
     *
     * @return list<array{label: string, count: int, href: ?string, tone: string, note?: string}>
     */
    public function todo(ConservationArea $area, User $user): array
    {
        $today = AvailabilityMatrix::today()->toDateString();
        $q = ['area' => $area->id];
        $items = [];

        if ($user->can('bookings.view', $area)) {
            $bookings = fn () => Booking::where('conservation_area_id', $area->id);
            $items[] = ['label' => 'Arriving today', 'count' => $bookings()->whereIn('status', ['pending', 'confirmed'])->whereDate('check_in_date', $today)->count(),
                'href' => '#arrivals', 'tone' => 'info'];
            $items[] = ['label' => 'Leaving today', 'count' => $bookings()->whereIn('status', Booking::ACTIVE_STATUSES)->whereDate('check_out_date', $today)->count(),
                'href' => '#arrivals', 'tone' => 'info'];
            $items[] = ['label' => 'Guests checked in', 'count' => $bookings()->where('status', 'checked_in')->count(),
                'href' => route('admin.bookings.index', $q + ['status' => 'checked_in']), 'tone' => 'info'];
            $items[] = ['label' => 'Waiting for confirmation', 'count' => $bookings()->where('status', 'pending')->count(),
                'href' => route('admin.bookings.index', $q + ['status' => 'pending']), 'tone' => 'alert'];
            $items[] = ['label' => 'Payment receipts to check', 'count' => $bookings()->receiptToCheck()->count(),
                'href' => route('admin.bookings.index', $q + ['status' => \App\Http\Controllers\Admin\BookingController::FILTER_TO_CHECK]), 'tone' => 'alert'];
            if ($user->can('payments.view', $area)) {
                $items[] = ['label' => 'Not fully paid', 'count' => $bookings()->whereIn('status', Booking::ACTIVE_STATUSES)
                    ->where('total_amount', '>', 0)->where('payment_status', '!=', 'paid')->count(),
                    'href' => route('admin.payments.index', $q), 'tone' => 'alert'];
            }
        }

        if ($user->can('grievances.view', $area)) {
            $items[] = ['label' => 'Open complaints', 'count' => Grievance::visibleTo($user)->where('conservation_area_id', $area->id)
                ->whereNotIn('status', [Grievance::RESOLVED, Grievance::CLOSED])->count(),
                'href' => route('admin.grievances.index', $q), 'tone' => 'alert'];
        }

        if ($user->can('reports.view', $area)) {
            [$near, $over] = $this->busyNights($area);
            $items[] = ['label' => 'Nearly full nights, next 30 days', 'count' => $near,
                'href' => route('admin.occupancy.index', $q + ['horizon' => 30]), 'tone' => 'info',
                'note' => 'At or above ' . OccupancyDashboard::thresholds()['near_full'] . '% of rooms booked'];
            if ($over) {
                $items[] = ['label' => 'Overbooked nights, next 30 days', 'count' => $over,
                    'href' => route('admin.occupancy.index', $q + ['horizon' => 30]), 'tone' => 'alert'];
            }
        }

        return $items;
    }

    /** Nights in the next 30 at or above the "near full" threshold, and nights overbooked. */
    private function busyNights(ConservationArea $area): array
    {
        $types = $area->accommodationTypes()->where('is_active', true)->get();
        if ($types->isEmpty()) {
            return [0, 0];
        }
        $from = AvailabilityMatrix::today();
        $grid = $this->roomNights->grid($types, $from, $from->copy()->addDays(30));
        $threshold = OccupancyDashboard::thresholds()['near_full'];

        $nights = [];
        foreach ($grid as $cells) {
            foreach ($cells as $date => $c) {
                $nights[$date]['op'] = ($nights[$date]['op'] ?? 0) + $c['operational'];
                $nights[$date]['occ'] = ($nights[$date]['occ'] ?? 0) + $c['occupied'];
                $nights[$date]['over'] = ($nights[$date]['over'] ?? 0) + $c['overbooked'];
            }
        }
        $near = collect($nights)->filter(fn ($n) => $n['op'] > 0 && $n['occ'] / $n['op'] * 100 >= $threshold)->count();
        $over = collect($nights)->filter(fn ($n) => $n['over'] > 0)->count();

        return [$near, $over];
    }

    /**
     * "Manage this area": every screen that updates the area, grouped, each
     * opening already limited to it. Only links the person may open.
     *
     * @return array<string, list<array{label: string, text: string, href: string, icon: string, edit: bool}>>
     */
    public function tiles(ConservationArea $area, User $user): array
    {
        $q = ['area' => $area->id];
        $can = fn (string $p) => $user->can($p, $area);
        $groups = [
            'Area content' => [
                [$can('areas.view'), $can('areas.edit'), 'Area details', 'Description, visitor information, contact and address',
                    $can('areas.edit') ? route('admin.areas.edit', $area) : route('admin.areas.show', $area), 'location'],
                [$can('galleries.view'), $can('galleries.edit'), 'Cover photo & gallery', 'Photos on the public area page',
                    $can('areas.edit') ? route('admin.areas.edit', $area) . '#photos' : route('admin.areas.show', $area), 'sparkles'],
                [$can('accommodation.view'), $can('accommodation.edit'), 'Accommodation', 'Room types, number of rooms, guests per room, prices',
                    route('admin.accommodation-types.index', $q), 'home'],
                [$can('units.view'), $can('units.edit'), 'Rooms / units', 'Named rooms and who is in them',
                    route('admin.rooms.overview', $q), 'clipboard-check'],
                [$can('packages.view'), $can('packages.edit'), 'Packages', 'Packages and experiences sold for this area',
                    route('admin.packages.index', $q), 'cube'],
                [$can('activities.view'), $can('activities.edit'), 'Activities', 'Activities and attractions',
                    route('admin.activities.index', $q), 'leaf'],
            ],
            'Bookings & guests' => [
                [$can('bookings.view'), $can('bookings.edit'), 'Bookings', 'Reservations, status, check-in and no-show',
                    route('admin.bookings.index', $q), 'clipboard'],
                [$can('availability.view'), $can('availability.edit'), 'Availability calendar', 'Rooms and places free, night by night',
                    route('admin.availability-calendar', ['area_id' => $area->id]), 'calendar'],
                [$can('availability.view'), $can('availability.create'), 'Blocked dates', 'Close rooms or packages for maintenance or events',
                    route('admin.blocked-dates.index', $q), 'clock'],
                [$can('payments.view'), $can('payments.edit'), 'Payments', 'Payments, refunds and amounts still due',
                    route('admin.payments.index', $q), 'currency'],
                [$can('quotations.view'), $can('quotations.edit'), 'Quotations', 'Quotations for customised tours',
                    route('admin.rates.quotations.index', $q), 'receipt'],
                [$can('grievances.view'), $can('grievances.edit'), 'Complaints', 'Grievances about this area',
                    route('admin.grievances.index', $q), 'exclamation'],
                [$user->can('enquiries.view'), $user->can('enquiries.edit'), 'Enquiries', 'From the website; shared by all areas',
                    route('admin.enquiries.index'), 'chat'],
            ],
            'Reports & records' => [
                [$can('reports.view'), false, 'Occupancy & Forecasting', 'How full the rooms are and will be',
                    route('admin.occupancy.index', $q), 'chart'],
                [$can('reports.view'), false, 'Reports & analytics', 'Bookings, guests and packages over time',
                    route('admin.reports.index', $q), 'chart'],
                [$user->can('rates.view'), $user->can('rates.edit'), 'Visitor rates', 'Rate cards; shared by all areas',
                    route('admin.rates.cards.index'), 'bank'],
                [$can('audit.view'), false, 'Audit log', 'Who changed what in this area',
                    route('admin.activity-log.index', $q), 'shield'],
            ],
        ];

        return array_filter(array_map(fn ($tiles) => array_values(array_map(
            fn ($t) => ['label' => $t[2], 'text' => $t[3], 'href' => $t[4], 'icon' => $t[5], 'edit' => $t[1]],
            array_filter($tiles, fn ($t) => $t[0]),
        )), $groups));
    }

    /**
     * Gaps in the area's set-up, each with a link to fix it (when the person
     * may edit that part).
     *
     * @return list<array{text: string, href: ?string}>
     */
    public function attention(ConservationArea $area, User $user): array
    {
        $out = [];
        $add = function (bool $gap, string $text, string $permission, string $href) use (&$out, $user, $area) {
            if ($gap && $user->can(str_replace(['.edit', '.create'], '.view', $permission), $area)) {
                $out[] = ['text' => $text, 'href' => $user->can($permission, $area) ? $href : null];
            }
        };

        $edit = route('admin.areas.edit', $area);
        $add(! $area->is_active, 'This area is not taking bookings (switched off).', 'areas.edit', $edit);
        $add(! $area->cover_image, 'No cover photo: the public page shows a plain background.', 'areas.edit', $edit . '#photos');
        $add(blank($area->description), 'No description for the public page.', 'areas.edit', $edit);
        $add(blank($area->contact_phone) && blank($area->contact_email), 'No contact phone or email on the public page.', 'areas.edit', $edit);
        $add(blank($area->visitor_info), 'No visitor information (opening hours, permits, what to bring).', 'areas.edit', $edit);

        $types = $area->accommodationTypes()->where('is_active', true)->get(['id', 'name', 'total_units', 'price_per_night']);
        foreach ($types->where('total_units', '<', 1) as $t) {
            $add(true, "{$t->name} has no rooms set, so it cannot be booked.", 'accommodation.edit', route('admin.accommodation-types.edit', $t));
        }
        $unlinked = RateRoomType::where('conservation_area_id', $area->id)->whereNull('accommodation_type_id')->orderBy('id')->pluck('name');
        $add($unlinked->isNotEmpty(), ($unlinked->count() === 1 ? 'Package room type ' : $unlinked->count() . ' package room types ')
            . 'not linked to an accommodation type, so package bookings for them do not take a room: ' . $unlinked->join(', ') . '.',
            'accommodation.edit', route('admin.accommodation-types.index', ['area' => $area->id]));
        $add($area->packages()->where('is_active', true)->doesntExist() && $types->isEmpty(),
            'Nothing to book: no active packages or accommodation.', 'packages.create', route('admin.packages.create'));

        return $out;
    }
}
