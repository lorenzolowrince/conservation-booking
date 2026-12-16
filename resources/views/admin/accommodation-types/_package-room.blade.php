{{--
    Link a rate-card room type (the room a package guest chooses, e.g. Superior Deluxe)
    to this accommodation type, so package bookings in that room take these rooms.
    Needs $rateRooms (active RateRoomType with conservationArea name) and optional $current (linked id).
--}}
<div>
    <label for="rate_room_type_id" class="form-label">Package room type</label>
    <select id="rate_room_type_id" name="rate_room_type_id" class="form-input">
        <option value="">Not sold in packages</option>
        @foreach($rateRooms->groupBy('area_name') as $areaName => $rooms)
            <optgroup label="{{ $areaName }}">
                @foreach($rooms as $room)
                    <option value="{{ $room->id }}" @selected((string) old('rate_room_type_id', $current ?? '') === (string) $room->id)>
                        {{ $room->name }}@if($room->accommodation_type_id && $room->accommodation_type_id !== ($currentType ?? null)) (linked to another accommodation)@endif
                    </option>
                @endforeach
            </optgroup>
        @endforeach
    </select>
    <p class="text-xs text-gray-500 mt-1">
        The room a guest picks on a package booking. Pick it here and package bookings in that room take these rooms
        (one per single adult, one per two twin-sharing adults); new bookings are refused when all rooms are taken.
        Set <strong>Total Units</strong> to the real number of rooms first.
    </p>
</div>
