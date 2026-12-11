@extends('layouts.admin')

@section('title', 'New Booking')
@section('page_title', 'Create Booking')

@section('content')

<div class="max-w-3xl" x-data="adminBookingForm()">
    <form action="{{ route('admin.bookings.store') }}" method="POST" class="space-y-6">
        @csrf

        @if($errors->any())
        <div class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700">
            @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
        </div>
        @endif

        <div class="bg-white rounded-xl border border-gray-200 p-6 space-y-4">
            <h2 class="font-display font-bold text-gray-900 mb-2">Booking Details</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="form-label">Conservation Area <span class="text-red-500">*</span></label>
                    <select name="conservation_area_id" x-model="areaId" @change="onAreaChange()" class="form-input" required>
                        <option value="">— Select an area —</option>
                        @foreach($areas as $area)
                        <option value="{{ $area->id }}" {{ old('conservation_area_id') == $area->id ? 'selected' : '' }}>{{ $area->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label">Booking Type <span class="text-red-500">*</span></label>
                    <select name="booking_type" x-model="bookingType" class="form-input" required>
                        @foreach(['package' => 'Package Tour', 'accommodation_only' => 'Accommodation Only', 'day_trip' => 'Day Visit', 'customised' => 'Customised Tour (quotation)'] as $value => $label)
                        <option value="{{ $value }}" x-show="offers('{{ $value }}')" :disabled="!offers('{{ $value }}')">{{ $label }}</option>
                        @endforeach
                    </select>
                    <p class="text-xs text-gray-500 mt-1" x-show="areaId">Only the types this area offers (Visitor Rates › Booking Types).</p>
                </div>
            </div>

            <div x-show="bookingType === 'package'">
                <label class="form-label">Package</label>
                <select name="package_id" class="form-input" x-model="packageId" :disabled="bookingType !== 'package'">
                    <option value="">— Select a package —</option>
                    @foreach($areas as $area)
                        @foreach($area->packages as $pkg)
                        <option value="{{ $pkg->id }}" x-show="areaId == '{{ $area->id }}'" {{ old('package_id') == $pkg->id ? 'selected' : '' }}>
                            {{ $area->short_name }} — {{ $pkg->name }}
                        </option>
                        @endforeach
                    @endforeach
                </select>
            </div>

            <div x-show="bookingType === 'package' && rooms().length">
                <label class="form-label">Room type (rate card) <span class="text-red-500">*</span></label>
                <select name="rate_room_type_id" class="form-input" x-model="roomId" :disabled="!(bookingType === 'package' && rooms().length)">
                    <option value="">— Select a room type —</option>
                    <template x-for="r in rooms()" :key="r.id"><option :value="r.id" x-text="r.name" :selected="r.id == roomId"></option></template>
                </select>
            </div>

            <div x-show="bookingType === 'accommodation_only'">
                <label class="form-label">Accommodation</label>
                <select name="accommodation_type_id" class="form-input" :disabled="bookingType !== 'accommodation_only'">
                    <option value="">— Select accommodation —</option>
                    @foreach($areas as $area)
                        @foreach($area->accommodationTypes as $acc)
                        <option value="{{ $acc->id }}" x-show="areaId == '{{ $area->id }}'" {{ old('accommodation_type_id') == $acc->id ? 'selected' : '' }}>
                            {{ $area->short_name }} — {{ $acc->name }}
                        </option>
                        @endforeach
                    @endforeach
                </select>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="form-label"><span x-text="bookingType === 'day_trip' ? 'Visit date' : 'Check-in'">Check-in</span> <span class="text-red-500">*</span></label>
                    <input type="date" name="check_in_date" class="form-input" x-model="checkIn" required>
                </div>
                <div x-show="bookingType !== 'day_trip'">
                    <label class="form-label">Check-out <span class="text-red-500">*</span></label>
                    <input type="date" name="check_out_date" class="form-input" x-model="checkOut" :disabled="bookingType === 'day_trip'">
                </div>
            </div>

            {{-- Guests: rate-card package --}}
            <div x-show="mode() === 'package'" class="grid grid-cols-2 md:grid-cols-4 gap-4">
                @foreach(['pax_single' => 'Adults, single', 'pax_twin' => 'Adults, twin sharing', 'pax_child' => 'Children 7–12', 'pax_infant' => 'Children 0–6'] as $name => $label)
                <div>
                    <label class="form-label">{{ $label }}</label>
                    <input type="number" name="{{ $name }}" class="form-input" min="0" max="20" value="{{ old($name, $name === 'pax_twin' ? 2 : 0) }}" :disabled="mode() !== 'package'">
                </div>
                @endforeach
                <p class="col-span-2 md:col-span-4 text-xs text-gray-500 -mt-2">13 and over pay the adult price. Children 0–6 are recorded as "price to be confirmed".</p>
            </div>
            <div x-show="mode() === 'package' && addOns().length" class="space-y-2">
                <label class="form-label">Add-ons</label>
                <template x-for="a in addOns()" :key="a.id">
                    <div class="flex items-center justify-between gap-3 text-sm">
                        <span x-text="`${a.name} — RM ${a.my.toFixed(2)} / RM ${a.intl.toFixed(2)} per ${a.unit === 'way' ? 'way' : 'guest'}`"></span>
                        <input type="number" :name="`addons[${a.id}]`" class="form-input w-24" min="0" max="40" :value="oldAddOns[a.id] || 0" :disabled="mode() !== 'package'"
                               :title="a.unit === 'way' ? 'Number of ways (1 or 2)' : 'Number of guests'">
                    </div>
                </template>
                <p class="text-xs text-gray-500">Quantity: guests for per-guest items, 1 or 2 ways for transfers.</p>
            </div>

            {{-- Guests: day visit --}}
            <div x-show="mode() === 'day_visit'" class="grid grid-cols-2 md:grid-cols-3 gap-4">
                @foreach($rateOptions['visitorCategories'] as $c)
                <div>
                    <label class="form-label">{{ $c['name'] }}</label>
                    <input type="number" name="visitors[{{ $c['id'] }}]" class="form-input" min="0" max="100"
                           value="{{ old("visitors.{$c['id']}", $c['code'] === 'ADULT' ? 1 : 0) }}" :disabled="mode() !== 'day_visit'">
                </div>
                @endforeach
            </div>

            {{-- Guests: everything else --}}
            <div x-show="mode() === ''" class="grid grid-cols-2 gap-4">
                <div>
                    <label class="form-label">Adults <span class="text-red-500">*</span></label>
                    <input type="number" name="num_adults" class="form-input" min="1" max="20" value="{{ old('num_adults', 1) }}" :disabled="mode() !== ''">
                </div>
                <div>
                    <label class="form-label">Children</label>
                    <input type="number" name="num_children" class="form-input" min="0" max="20" value="{{ old('num_children', 0) }}" :disabled="mode() !== ''">
                </div>
            </div>
            <p class="text-xs text-gray-500" x-show="mode()">Priced from the ACTIVE rate card covering the check-in date. The prices used are saved on the booking.</p>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 p-6 space-y-4">
            <h2 class="font-display font-bold text-gray-900 mb-2">Customer Details</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="md:col-span-2">
                    <label class="form-label">Full Name <span class="text-red-500">*</span></label>
                    <input type="text" name="contact_name" class="form-input" value="{{ old('contact_name') }}" required>
                </div>
                <div>
                    <label class="form-label">Email <span class="text-red-500">*</span></label>
                    <input type="email" name="contact_email" class="form-input" value="{{ old('contact_email') }}" required>
                </div>
                <div>
                    <label class="form-label">Phone <span class="text-red-500">*</span></label>
                    <input type="text" name="contact_phone" class="form-input" value="{{ old('contact_phone') }}" required>
                </div>
                <div>
                    <label class="form-label">Nationality <span class="text-red-500">*</span></label>
                    <input type="text" name="contact_nationality" class="form-input" value="{{ old('contact_nationality', 'Malaysian') }}" required>
                </div>
                <div>
                    <label class="form-label">Assign to Staff</label>
                    <select name="assigned_to" class="form-input">
                        <option value="">— Unassigned —</option>
                        @foreach($staff as $s)
                        <option value="{{ $s->id }}" {{ old('assigned_to', auth()->id()) == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label class="form-label">Special Requests</label>
                    <textarea name="special_requests" rows="2" class="form-input">{{ old('special_requests') }}</textarea>
                </div>
            </div>
        </div>

        @if(auth()->user()->isAdmin())
        <div class="bg-amber-50 border border-amber-200 rounded-xl p-6">
            <label class="flex items-start gap-3">
                <input type="hidden" name="override" value="0">
                <input type="checkbox" name="override" value="1" x-model="override" class="mt-1 w-4 h-4 text-amber-600 rounded">
                <div>
                    <span class="font-semibold text-amber-900 text-sm">Override availability check</span>
                    <p class="text-xs text-amber-700 mt-0.5">Only use this for a genuine operational reason (e.g. a confirmed arrangement outside the system). This is logged in the audit trail with your reason.</p>
                </div>
            </label>
            <div x-show="override" class="mt-3">
                <label class="form-label text-xs">Reason for override <span class="text-red-500">*</span></label>
                <input type="text" name="override_reason" class="form-input" value="{{ old('override_reason') }}" placeholder="Why is this booking being forced through?">
            </div>
        </div>
        @endif

        <div class="flex gap-3">
            <button type="submit" class="btn-primary">Create Booking</button>
            <a href="{{ route('admin.bookings.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</div>

@push('scripts')
<script>
function adminBookingForm() {
    const areas = @js($areas->mapWithKeys(fn ($a) => [$a->id => [
        'types' => \App\Services\Rates\BookingPricer::offeredTypes($a),
        'rooms' => $a->rateRoomTypes->map(fn ($r) => ['id' => $r->id, 'name' => $r->name])->values(),
    ]]));
    const rates = @js($rateOptions);
    return {
        areaId: @js((string) old('conservation_area_id', '')),
        bookingType: @js(old('booking_type', 'package')),
        packageId: @js((string) old('package_id', '')),
        roomId: @js((string) old('rate_room_type_id', '')),
        checkIn: @js(old('check_in_date', '')),
        checkOut: @js(old('check_out_date', '')),
        oldAddOns: @js((object) old('addons', [])),
        override: {{ old('override') ? 'true' : 'false' }},
        area() { return areas[this.areaId] || null; },
        offers(t) { return !this.area() || this.area().types.includes(t); },
        onAreaChange() {
            this.roomId = '';
            this.packageId = '';
            if (this.area() && !this.offers(this.bookingType)) this.bookingType = this.area().types[0] || 'package';
        },
        rooms() { return this.area() ? this.area().rooms : []; },
        card() {
            const day = this.checkIn || new Date().toISOString().slice(0, 10);
            return rates.cards.find((c) => c.from <= day && c.to >= day) || null;
        },
        // Same rules as the public form: rate-card pricing where the area and date have rates.
        mode() {
            if (this.bookingType === 'package' && this.rooms().length) return 'package';
            if (this.bookingType === 'day_trip' && this.card()?.dayVisit?.[this.areaId]) return 'day_visit';
            return '';
        },
        addOns() { return this.card()?.addOns?.[this.areaId] || []; },
    }
}
</script>
@endpush

@endsection
