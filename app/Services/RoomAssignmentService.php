<?php

namespace App\Services;

use App\Models\AccommodationUnit;
use App\Models\ActivityLog;
use App\Models\Booking;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Which named room each guest gets. The number of bookings an accommodation
 * type can take is still decided by its unit count (AvailabilityService);
 * this service only makes sure no room is given to two bookings whose dates
 * overlap.
 */
class RoomAssignmentService
{
    /**
     * Every room of the booking's accommodation type with whether it is free
     * for the booking's dates, and which booking holds it if not.
     *
     * @return Collection<int, array{unit: AccommodationUnit, assigned: bool, free: bool, held_by: ?Booking}>
     */
    public function options(Booking $booking): Collection
    {
        if (! $booking->accommodation_type_id) {
            return collect();
        }

        $units = AccommodationUnit::where('accommodation_type_id', $booking->accommodation_type_id)
            ->orderBy('sort_order')->orderBy('name')->get();
        $assigned = $booking->rooms()->pluck('accommodation_units.id')->all();
        $holders = $this->holders($booking, $units->pluck('id')->all());

        return $units->map(fn (AccommodationUnit $unit) => [
            'unit' => $unit,
            'assigned' => in_array($unit->id, $assigned, true),
            'free' => ! isset($holders[$unit->id]),
            'held_by' => $holders[$unit->id] ?? null,
        ]);
    }

    /** The first free active rooms, enough for the party (keeps rooms already given). */
    public function suggest(Booking $booking): array
    {
        $options = $this->options($booking);
        $chosen = $options->where('assigned', true)->pluck('unit.id')->all();
        $needed = $booking->roomsRequired() - count($chosen);

        foreach ($options as $o) {
            if ($needed <= 0) {
                break;
            }
            if (! $o['assigned'] && $o['free'] && $o['unit']->is_active) {
                $chosen[] = $o['unit']->id;
                $needed--;
            }
        }

        return $chosen;
    }

    /**
     * Give the booking exactly these rooms. Refused if a room belongs to
     * another accommodation type, is out of use, is taken by an overlapping
     * booking, or if more rooms are chosen than the party needs.
     */
    public function assign(Booking $booking, array $unitIds, ?int $byUserId = null): void
    {
        $unitIds = array_values(array_unique(array_map('intval', $unitIds)));

        if (! $booking->accommodation_type_id) {
            throw ValidationException::withMessages(['rooms' => 'This booking has no accommodation, so no room can be given.']);
        }
        if (! in_array($booking->status, Booking::ACTIVE_STATUSES, true) && $unitIds) {
            throw ValidationException::withMessages(['rooms' => 'Rooms can only be given to pending or confirmed bookings.']);
        }
        if (count($unitIds) > $booking->roomsRequired()) {
            throw ValidationException::withMessages(['rooms' => "This party needs {$booking->roomsRequired()} room(s); "
                . count($unitIds) . ' were chosen. To give more rooms, change the number of guests or the accommodation first.']);
        }

        $before = $booking->rooms()->pluck('name')->all();

        DB::transaction(function () use ($booking, $unitIds, $byUserId) {
            // Lock the chosen rooms so two people cannot give the same room
            // to two bookings at the same moment.
            $units = AccommodationUnit::whereIn('id', $unitIds ?: [0])->lockForUpdate()->get()->keyBy('id');
            $current = $booking->rooms()->pluck('accommodation_units.id')->all();

            foreach ($unitIds as $id) {
                $unit = $units[$id] ?? null;
                if (! $unit || (int) $unit->accommodation_type_id !== (int) $booking->accommodation_type_id) {
                    throw ValidationException::withMessages(['rooms' => 'A chosen room is not part of this booking\'s accommodation.']);
                }
                if (! $unit->is_active && ! in_array($id, $current, true)) {
                    throw ValidationException::withMessages(['rooms' => "{$unit->name} is out of use."]);
                }
            }

            $holders = $this->holders($booking, $unitIds);
            if ($holders) {
                $unitId = array_key_first($holders);
                throw ValidationException::withMessages(['rooms' => "{$units[$unitId]->name} is already given to booking "
                    . "{$holders[$unitId]->booking_ref} ({$holders[$unitId]->check_in_date->format('d M')} – {$holders[$unitId]->check_out_date->format('d M Y')})."]);
            }

            $booking->rooms()->sync(collect($unitIds)->mapWithKeys(fn ($id) => [$id => ['assigned_by' => $byUserId]])->all());
        });

        $after = $booking->rooms()->pluck('name')->all();
        if ($before !== $after) {
            ActivityLog::record(ActivityLog::ACTION_ROOMS_ASSIGNED, $booking,
                "Rooms for {$booking->booking_ref}: " . ($after ? implode(', ', $after) : 'none') . '.',
                changes: ['before' => $before, 'after' => $after]);
        }
    }

    /**
     * After dates, guests, accommodation or status change: take away rooms
     * that no longer fit (another type, now taken, more than needed, or the
     * booking is no longer active). Returns the names taken away.
     */
    public function revalidate(Booking $booking): array
    {
        $booking->refresh();
        $rooms = $booking->rooms()->get();
        if ($rooms->isEmpty()) {
            return [];
        }

        $active = in_array($booking->status, Booking::ACTIVE_STATUSES, true);
        $holders = $active ? $this->holders($booking, $rooms->pluck('id')->all()) : [];
        $keep = [];
        $removed = [];

        foreach ($rooms as $room) {
            $fits = $active
                && (int) $room->accommodation_type_id === (int) $booking->accommodation_type_id
                && ! isset($holders[$room->id])
                && count($keep) < $booking->roomsRequired();
            if ($fits) {
                $keep[] = $room->id;
            } else {
                $removed[] = $room->name;
            }
        }

        if ($removed) {
            $booking->rooms()->sync(collect($keep)->mapWithKeys(fn ($id) => [$id => ['assigned_by' => $rooms->firstWhere('id', $id)->pivot->assigned_by]])->all());
            ActivityLog::record(ActivityLog::ACTION_ROOMS_ASSIGNED, $booking,
                "Rooms taken off {$booking->booking_ref} after a change: " . implode(', ', $removed) . '.',
                changes: ['before' => $rooms->pluck('name')->all(), 'after' => $booking->rooms()->pluck('name')->all()]);
        }

        return $removed;
    }

    /**
     * Rooms (of $unitIds) held by another active booking whose dates overlap.
     *
     * @return array<int, Booking> unit id => holding booking
     */
    private function holders(Booking $booking, array $unitIds): array
    {
        if (! $unitIds) {
            return [];
        }

        $checkIn = $booking->check_in_date->toDateString();
        $checkOut = $booking->check_out_date->toDateString();

        $rows = DB::table('booking_rooms')
            ->whereIn('accommodation_unit_id', $unitIds)
            ->whereIn('booking_id', Booking::activeOverlap($checkIn, $checkOut, $booking->id)->select('id'))
            ->get(['accommodation_unit_id', 'booking_id']);

        $bookings = Booking::whereIn('id', $rows->pluck('booking_id'))->get()->keyBy('id');

        return $rows->mapWithKeys(fn ($r) => [(int) $r->accommodation_unit_id => $bookings[$r->booking_id]])->all();
    }
}
