@extends('layouts.app')

@section('title', 'Book a Conservation Experience — Yayasan Sabah')

@php
    // Prefill: old() input wins (after a failed submit), then the query string
    // (area pages and the homepage quick search link here with ?area=&check_in=…).
    $isDate = fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
    $bookingTypes = \App\Services\Rates\BookingPricer::TYPES;
    $type = old('booking_type', request()->query('type', 'package'));
    $count = fn($v, $max = 20) => max(0, min($max, (int) $v));

    $initial = [
        'areaId' => (string) old('conservation_area_id', $selectedArea?->id ?? ''),
        'type' => in_array($type, $bookingTypes, true) ? $type : 'package',
        'packageId' => (string) old('package_id', $selectedPackage?->id ?? ''),
        'accommodationId' => (string) old('accommodation_type_id', ''),
        'roomId' => (string) old('rate_room_type_id', ''),
        'checkIn' => $isDate(old('check_in_date', request()->query('check_in'))),
        'checkOut' => $isDate(old('check_out_date', request()->query('check_out'))),
        'adults' => max(1, min(200, (int) old('num_adults', request()->query('adults', 1)))),
        'children' => max(0, min(200, (int) old('num_children', request()->query('children', 0)))),
        // Rate-card packages: guests by room occupancy and age.
        'paxSingle' => $count(old('pax_single', 0)),
        'paxTwin' => $count(old('pax_twin', 2)),
        'paxChild' => $count(old('pax_child', 0)),
        'paxInfant' => $count(old('pax_infant', 0)),
        // Day visits: guests per visitor category; add-ons: quantity per item.
        'visitors' => (object) collect($rateOptions['visitorCategories'])->mapWithKeys(fn($c) => [
            $c['id'] => $count(old("visitors.{$c['id']}", $c['code'] === 'ADULT' ? 1 : 0), 100),
        ])->all(),
        'addons' => (object) collect(old('addons', []))->map(fn($v) => $count($v, 40))->all(),
        // Customised tours (docs/customised-tours.md): the group and the components chosen.
        'tour' => [
            'group_name' => (string) old('tour.group_name', ''),
            // The guest list: category and adults / children come from each guest's MyKad or passport.
            'guests' => collect(old('tour.guests', []))->filter(fn($g) => is_array($g))->take(\App\Services\Rates\TourGuests::MAX)->values()
                ->map(fn($g, $i) => [
                    'key' => $i + 1,
                    'name' => (string) ($g['name'] ?? ''), 'origin' => ($g['origin'] ?? '') === 'INTL' ? 'INTL' : 'LOCAL',
                    'id_no' => (string) ($g['id_no'] ?? ''), 'nationality' => (string) ($g['nationality'] ?? ''),
                    'dob' => $isDate($g['dob'] ?? ''), 'gender' => in_array($g['gender'] ?? '', ['M', 'F'], true) ? $g['gender'] : '',
                    'type' => (string) ($g['type'] ?? ''), 'stay' => (string) ($g['stay'] ?? ''),
                    'document' => (string) ($g['document'] ?? ''), 'doc_name' => (string) ($g['doc_name'] ?? ''),
                ])->all(),
            'accommodation_item_id' => (string) old('tour.accommodation_item_id', ''),
            'units' => (object) collect(is_array(old('tour.units')) ? old('tour.units') : [])->map(fn($v) => max(1, min(200, (int) $v)))->all(),
            'rooms' => old('tour.rooms') === null || old('tour.rooms') === '' ? '' : max(1, min(200, (int) old('tour.rooms'))),
            'extras' => (object) collect(old('tour.extras', []))->map(fn($v) => $count($v, 200))->all(),
            'meals' => (object) collect(old('tour.meals', []))->map(fn($v) => array_values(array_intersect(['B', 'L', 'D', 'TEA', 'OWN'], (array) $v)))->all(),
            'guide_item_id' => (string) old('tour.guide_item_id', ''),
            'items' => (object) collect(old('tour.items', []))->map(fn($v) => $count($v, 999))->all(),
        ],
    ];

    // Open on the first step that has a server-side error; otherwise skip
    // past whatever was already chosen on the way in.
    $stepFields = [
        1 => ['conservation_area_id'],
        2 => ['booking_type', 'package_id', 'accommodation_type_id', 'rate_room_type_id'],
        3 => ['check_in_date', 'check_out_date', 'num_adults', 'num_children', 'availability', 'pax_', 'visitors', 'addons', 'tour'],
        4 => ['contact_name', 'contact_email', 'contact_phone', 'contact_nationality', 'special_requests', 'visit_profile'],
    ];
    $startStep = null;
    foreach ($stepFields as $n => $fields) {
        if (collect($errors->keys())->contains(fn($k) => Str::startsWith($k, $fields))) { $startStep = $n; break; }
    }
    // A day visit or customised tour picked on the homepage has nothing more to
    // choose on step 2, so it opens on the dates. Packages and stays still need
    // the package / accommodation chosen on step 2.
    $offeredHere = ($a = $areas->firstWhere('id', (int) $initial['areaId'])) ? \App\Services\Rates\BookingPricer::offeredTypes($a) : [];
    $typeChosen = request()->filled('type') && in_array($initial['type'], $offeredHere, true);
    $startStep ??= $errors->any() ? 5 : match (true) {
        ! $initial['areaId'] => 1,
        (bool) $initial['packageId'] => 3,
        $typeChosen && in_array($initial['type'], ['day_trip', 'customised'], true) => 3,
        default => 2,
    };

    // Display data for the summary panel (labels only — no business rules).
    $catalog = $areas->mapWithKeys(fn($a) => [$a->id => [
        'name' => $a->short_name,
        'code' => $a->code,
        'location' => $a->location,
        'packages' => $a->packages->mapWithKeys(fn($p) => [$p->id => [
            'name' => $p->name, 'duration' => $p->duration_days, 'min' => $p->min_pax, 'max' => $p->max_pax,
        ]]),
        'accommodations' => $a->accommodationTypes->mapWithKeys(fn($t) => [$t->id => [
            'name' => $t->name, 'type' => $t->type, 'capacity' => $t->capacity,
        ]]),
        'types' => \App\Services\Rates\BookingPricer::offeredTypes($a),
        // Room types priced on the rate card (Package Tours by room and occupancy).
        'rooms' => $a->rateRoomTypes->mapWithKeys(fn($r) => [$r->id => [
            'name' => $r->name, 'single' => $r->allow_single, 'twin' => $r->allow_twin, 'order' => $r->sort_order,
        ]]),
    ]]);

    $steps = [1 => 'Area', 2 => 'Experience', 3 => 'Dates', 4 => 'Details', 5 => 'Review'];
    $typeLabels = collect(\App\Services\Rates\BookingPricer::TYPE_INFO)->map(fn($t) => $t['label'])->all();
    $nationalities = ['Malaysian', 'Singaporean', 'Australian', 'British', 'American', 'Japanese', 'Other'];
    // Server-side errors on the guest list, by "<n>.<field>", shown under each guest.
    $guestErrors = collect($errors->getMessages())->filter(fn($m, $k) => Str::startsWith($k, 'tour.guests.'))
        ->mapWithKeys(fn($m, $k) => [Str::after($k, 'tour.guests.') => $m[0]])->all();
    $initial['guestErrors'] = (object) $guestErrors;
@endphp

@section('content')

{{-- Page header --}}
<x-page-header title="Plan your conservation visit" align="left" :overlap="true"
               lead="Five short steps. Availability is checked live, and nothing is charged until our team confirms your booking.">
    <nav aria-label="Breadcrumb" class="text-sm text-forest-200 mb-4">
        <a href="{{ route('home') }}" class="hover:text-white">Home</a>
        <span class="mx-1.5 text-forest-400" aria-hidden="true">/</span>
        <span class="text-white" aria-current="page">Book a visit</span>
    </nav>
</x-page-header>

<div class="container-page -mt-28 sm:-mt-32 pb-20 relative"
     x-data="bookingWizard(@js($initial), @js($catalog), {{ $startStep }}, @js($rateOptions))">

    <form action="{{ route('booking.store') }}" method="POST" novalidate data-no-busy x-ref="form"
          @submit="onSubmit($event)" @keydown.enter="onEnter($event)">
        @csrf

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

            {{-- ================= Main column ================= --}}
            <div class="lg:col-span-8 space-y-6">

                {{-- Progress --}}
                <div class="panel p-4 sm:p-5" x-cloak>
                    <div class="flex items-center justify-between sm:hidden mb-3 text-sm">
                        <span class="font-semibold text-gray-900" x-text="stepLabels[step]"></span>
                        <span class="text-gray-500">Step <span x-text="step"></span> of 5</span>
                    </div>
                    <div class="sm:hidden h-1.5 bg-gray-100 rounded-full overflow-hidden">
                        <div class="h-full bg-forest-600 rounded-full transition-all duration-500" :style="`width: ${step * 20}%`"></div>
                    </div>
                    <ol class="hidden sm:flex items-center gap-2" aria-label="Booking progress">
                        @foreach($steps as $n => $label)
                        <li class="flex items-center gap-2 {{ $n < 5 ? 'flex-1' : '' }}">
                            <button type="button" @click="goTo({{ $n }})" :disabled="{{ $n }} > maxStep"
                                    :aria-current="step === {{ $n }} ? 'step' : null"
                                    class="flex items-center gap-2 group disabled:cursor-not-allowed">
                                <span class="w-8 h-8 rounded-full flex items-center justify-center text-sm font-semibold transition-colors shrink-0"
                                      :class="step === {{ $n }} ? 'bg-forest-700 text-white ring-4 ring-forest-100'
                                             : ({{ $n }} < step || {{ $n }} <= maxStep ? 'bg-forest-100 text-forest-800 group-hover:bg-forest-200' : 'bg-gray-100 text-gray-500')">
                                    <template x-if="{{ $n }} < step"><x-icon name="check" class="w-4 h-4" /></template>
                                    <template x-if="{{ $n }} >= step"><span>{{ $n }}</span></template>
                                </span>
                                <span class="text-sm font-medium whitespace-nowrap hidden md:inline"
                                      :class="step === {{ $n }} ? 'text-gray-900' : 'text-gray-500'">{{ $label }}</span>
                            </button>
                            @if($n < 5)
                            <span class="flex-1 h-px min-w-4" :class="{{ $n }} < step ? 'bg-forest-400' : 'bg-gray-200'"></span>
                            @endif
                        </li>
                        @endforeach
                    </ol>
                </div>

                {{-- Server-side errors --}}
                @if($errors->any())
                <div class="rounded-2xl border border-red-200 bg-red-50 p-4 flex gap-3" role="alert">
                    <x-icon name="exclamation" class="w-5 h-5 text-red-600 mt-0.5" />
                    <div>
                        <div class="font-semibold text-red-800 text-sm">We couldn't submit your booking yet</div>
                        <ul class="text-red-700 text-sm mt-1 space-y-0.5">
                            @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
                @endif

                {{-- ---------- Step 1: Destination ---------- --}}
                <section class="panel p-5 sm:p-7" x-show="step === 1" x-ref="step1" @if($startStep !== 1) data-pre-hidden @endif aria-labelledby="step1-title">
                    <h2 id="step1-title" tabindex="-1" class="text-xl font-display font-bold text-gray-900 outline-none">Where would you like to go?</h2>
                    <p class="text-sm text-gray-500 mt-1 mb-6">Choose one of Yayasan Sabah's conservation areas.</p>

                    <fieldset>
                        <legend class="sr-only">Conservation area</legend>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            @foreach($areas as $area)
                            <label class="choice-card flex gap-4 items-center p-3">
                                <input type="radio" name="conservation_area_id" value="{{ $area->id }}" class="sr-only"
                                       x-model="areaId" @change="onAreaChange()" required
                                       {{ $initial['areaId'] === (string) $area->id ? 'checked' : '' }}>
                                @if($area->cover_image_url)
                                <img src="{{ $area->cover_image_url }}" alt="" loading="lazy" class="w-16 h-16 rounded-xl object-cover shrink-0">
                                @else
                                <span class="w-16 h-16 rounded-xl shrink-0 bg-gradient-to-br from-forest-800 to-forest-600 flex items-center justify-center text-white/90 text-[11px] font-bold tracking-wide">{{ $area->code }}</span>
                                @endif
                                <span class="min-w-0 flex-1">
                                    <span class="block font-semibold text-gray-900 leading-snug">{{ $area->short_name }}</span>
                                    <span class="block text-xs text-gray-500 truncate mt-0.5">{{ $area->location }}</span>
                                    <span class="flex flex-wrap gap-1.5 mt-1.5">
                                        @if($area->difficulty_level)
                                        <span class="badge bg-gray-100 text-gray-600 capitalize">{{ $area->difficulty_level }}</span>
                                        @endif
                                        <span class="badge bg-forest-50 text-forest-700">{{ $area->packages->count() }} {{ Str::plural('package', $area->packages->count()) }}</span>
                                    </span>
                                </span>
                                <span class="w-5 h-5 rounded-full border-2 border-gray-300 shrink-0 flex items-center justify-center"
                                      :class="areaId === '{{ $area->id }}' && 'border-forest-600 bg-forest-600'">
                                    <x-icon name="check" class="w-3 h-3 text-white" />
                                </span>
                            </label>
                            @endforeach
                        </div>
                        @error('conservation_area_id')<p class="form-error">{{ $message }}</p>@enderror
                        <p class="form-error" x-show="stepError === 1" x-text="stepErrorText" x-cloak></p>
                    </fieldset>
                </section>

                {{-- ---------- Step 2: Experience ---------- --}}
                <section class="panel p-5 sm:p-7" x-show="step === 2" x-ref="step2" @if($startStep !== 2) data-pre-hidden @endif aria-labelledby="step2-title">
                    <h2 id="step2-title" tabindex="-1" class="text-xl font-display font-bold text-gray-900 outline-none">Choose your experience</h2>
                    <p class="text-sm text-gray-500 mt-1 mb-6">
                        <span x-show="areaId" x-cloak>At <span class="font-medium text-gray-700" x-text="area?.name"></span>.</span>
                        Pick how you'd like to visit.
                    </p>

                    <fieldset class="mb-7">
                        <legend class="form-label">Booking type</legend>
                        <div class="grid grid-cols-1 gap-3" :class="offeredTypes().length === 3 ? 'sm:grid-cols-3' : 'sm:grid-cols-2'">
                            @foreach(\App\Services\Rates\BookingPricer::TYPE_INFO as $value => $meta)
                            <label class="choice-card" x-show="offers('{{ $value }}')">
                                <input type="radio" name="booking_type" value="{{ $value }}" class="sr-only" x-model="type" @change="onTypeChange()"
                                       {{ $initial['type'] === $value ? 'checked' : '' }} required>
                                <x-icon :name="$meta['icon']" class="w-6 h-6 text-forest-700 mb-2" />
                                <span class="block font-semibold text-gray-900 text-sm">{{ $typeLabels[$value] }}</span>
                                <span class="block text-xs text-gray-500 mt-0.5">{{ $meta['desc'] }}</span>
                            </label>
                            @endforeach
                        </div>
                        @error('booking_type')<p class="form-error">{{ $message }}</p>@enderror
                    </fieldset>

                    {{-- Packages (rendered for every area; filtered to the chosen one) --}}
                    <fieldset x-show="type === 'package'" @if($initial['type'] !== 'package') data-pre-hidden @endif>
                        <legend class="form-label">Package</legend>
                        <div class="space-y-3">
                            @foreach($areas as $area)
                                @foreach($area->packages as $pkg)
                                <label class="choice-card" x-show="areaId === '{{ $area->id }}'" @if($initial['areaId'] !== (string) $area->id) data-pre-hidden @endif>
                                    <input type="radio" name="package_id" value="{{ $pkg->id }}" class="sr-only" x-model="packageId"
                                           :disabled="type !== 'package'" @change="onResourceChange()"
                                           {{ $initial['packageId'] === (string) $pkg->id ? 'checked' : '' }}>
                                    <span class="flex flex-col sm:flex-row sm:items-start gap-3 sm:gap-6">
                                        <span class="flex-1 min-w-0">
                                            <span class="block font-semibold text-gray-900">{{ $pkg->name }}</span>
                                            <span class="flex flex-wrap gap-1.5 mt-1.5">
                                                <span class="badge bg-forest-50 text-forest-700">{{ $pkg->duration_days }} {{ Str::plural('day', $pkg->duration_days) }}</span>
                                                @if($pkg->min_pax || $pkg->max_pax)
                                                <span class="badge bg-gray-100 text-gray-600">{{ $pkg->min_pax ?: 1 }}–{{ $pkg->max_pax ?: '∞' }} guests</span>
                                                @endif
                                                <span class="sm:hidden badge bg-gray-100 text-gray-500">{{ $area->code }}</span>
                                            </span>
                                            @if($pkg->description)
                                            <span class="block text-sm text-gray-500 mt-2 line-clamp-2">{{ $pkg->description }}</span>
                                            @endif
                                        </span>
                                        <span class="sm:text-right shrink-0">
                                            @if($area->rateRoomTypes->isNotEmpty())
                                            {{-- Priced from the rate card by room type, stay and occupancy. --}}
                                            @if($pkg->priced_from_rates && $pkg->display_price)
                                            <span class="block text-lg font-bold text-gray-900"><span class="text-xs font-normal text-gray-500">from</span> RM {{ number_format($pkg->display_price, 0) }}</span>
                                            <span class="block text-xs text-gray-500">per adult · Malaysian</span>
                                            @if($pkg->display_price_foreigner)
                                            <span class="block text-xs text-gray-500 mt-0.5">from RM {{ number_format($pkg->display_price_foreigner, 0) }} non-Malaysian</span>
                                            @endif
                                            <span class="block text-xs text-gray-500 mt-0.5">Varies by room type</span>
                                            @else
                                            <span class="block text-sm font-semibold text-gray-900">Priced by room</span>
                                            <span class="block text-xs text-gray-500">Choose a room type below</span>
                                            @endif
                                            @else
                                            <span class="block text-lg font-bold text-gray-900">RM {{ number_format($pkg->price_per_person, 0) }}</span>
                                            <span class="block text-xs text-gray-500">per adult · Malaysian</span>
                                            @if($pkg->price_per_person_foreigner)
                                            <span class="block text-xs text-gray-500 mt-0.5">RM {{ number_format($pkg->price_per_person_foreigner, 0) }} non-Malaysian</span>
                                            @endif
                                            @endif
                                        </span>
                                    </span>
                                </label>
                                @endforeach
                            @endforeach
                            <div x-show="areaId && !areaHas('packages')" x-cloak class="rounded-xl border border-dashed border-gray-300 p-5 text-center text-sm text-gray-500">
                                No packages are currently offered here. Try a day visit, or contact us to plan your stay.
                            </div>
                        </div>
                        @error('package_id')<p class="form-error">{{ $message }}</p>@enderror
                    </fieldset>

                    {{-- Room type (areas whose packages are priced on the rate card) --}}
                    <fieldset class="mt-7" x-show="rateMode() === 'package'" @if(! ($initial['type'] === 'package' && optional($areas->firstWhere('id', (int) $initial['areaId']))->rateRoomTypes?->isNotEmpty())) data-pre-hidden @endif>
                        <legend class="form-label">Room type</legend>
                        <p class="form-hint -mt-1 mb-3">Package prices depend on the room, the length of stay and whether you share a twin room.</p>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            @foreach($areas as $area)
                                @foreach($area->rateRoomTypes as $room)
                                <label class="choice-card" x-show="areaId === '{{ $area->id }}'" @if($initial['areaId'] !== (string) $area->id) data-pre-hidden @endif>
                                    <input type="radio" name="rate_room_type_id" value="{{ $room->id }}" class="sr-only" x-model="roomId"
                                           :disabled="rateMode() !== 'package'" @change="stepError = null"
                                           {{ $initial['roomId'] === (string) $room->id ? 'checked' : '' }}>
                                    <span class="block font-semibold text-gray-900">{{ $room->name }}</span>
                                    <span class="flex flex-wrap gap-1.5 mt-1.5">
                                        @if($room->allow_single)<span class="badge bg-gray-100 text-gray-600">Single</span>@endif
                                        @if($room->allow_twin)<span class="badge bg-forest-50 text-forest-700">Twin sharing</span>@endif
                                    </span>
                                    <span class="block text-xs text-gray-500 mt-2" x-show="roomFrom({{ $room->id }})" x-text="roomFrom({{ $room->id }})"></span>
                                </label>
                                @endforeach
                            @endforeach
                        </div>
                        @error('rate_room_type_id')<p class="form-error">{{ $message }}</p>@enderror
                    </fieldset>

                    {{-- Accommodation --}}
                    <fieldset x-show="type === 'accommodation_only'" @if($initial['type'] !== 'accommodation_only') data-pre-hidden @endif>
                        <legend class="form-label">Accommodation</legend>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            @foreach($areas as $area)
                                @foreach($area->accommodationTypes as $acc)
                                <label class="choice-card" x-show="areaId === '{{ $area->id }}'" @if($initial['areaId'] !== (string) $area->id) data-pre-hidden @endif>
                                    <input type="radio" name="accommodation_type_id" value="{{ $acc->id }}" class="sr-only" x-model="accommodationId"
                                           :disabled="type !== 'accommodation_only'" @change="onResourceChange()"
                                           {{ $initial['accommodationId'] === (string) $acc->id ? 'checked' : '' }}>
                                    <span class="block font-semibold text-gray-900">{{ $acc->name }}</span>
                                    <span class="flex flex-wrap gap-1.5 mt-1.5">
                                        <span class="badge bg-gray-100 text-gray-600 capitalize">{{ $acc->type }}</span>
                                        <span class="badge bg-forest-50 text-forest-700">Sleeps {{ $acc->capacity }}</span>
                                    </span>
                                    <span class="block mt-3">
                                        <span class="text-lg font-bold text-gray-900">RM {{ number_format($acc->price_per_night, 0) }}</span>
                                        <span class="text-xs text-gray-500">/ night · Malaysian</span>
                                    </span>
                                    @if($acc->price_per_night_foreigner)
                                    <span class="block text-xs text-gray-500">RM {{ number_format($acc->price_per_night_foreigner, 0) }} non-Malaysian</span>
                                    @endif
                                </label>
                                @endforeach
                            @endforeach
                        </div>
                        <div x-show="areaId && !areaHas('accommodations')" x-cloak class="rounded-xl border border-dashed border-gray-300 p-5 text-center text-sm text-gray-500">
                            No accommodation is currently listed for this area.
                        </div>
                        @error('accommodation_type_id')<p class="form-error">{{ $message }}</p>@enderror
                    </fieldset>

                    {{-- Day trip --}}
                    <div x-show="type === 'day_trip'" @if($initial['type'] !== 'day_trip') data-pre-hidden @endif class="rounded-xl bg-earth-50 border border-earth-200 p-4 flex gap-3 text-sm text-earth-900">
                        <x-icon name="information" class="w-5 h-5 text-earth-600 mt-0.5" />
                        <p x-show="dayVisitPriced()">Entry is priced per person by age group, at Malaysian or non-Malaysian rates. Choose your date and who's coming on the next step.</p>
                        <p x-show="!dayVisitPriced()">Day-trip requests don't need a package. Choose your dates on the next step and our team will confirm the itinerary and price with you.</p>
                    </div>

                    {{-- Customised tour --}}
                    <div x-show="type === 'customised'" @if($initial['type'] !== 'customised') data-pre-hidden @endif class="rounded-xl bg-earth-50 border border-earth-200 p-4 flex gap-3 text-sm text-earth-900">
                        <x-icon name="information" class="w-5 h-5 text-earth-600 mt-0.5" />
                        <p x-show="customisedPriced()">Build your own tour on the next step: accommodation, meals for each day, guides, transport, activities and facilities. You'll see an estimated quotation before you submit, and our team confirms the final quotation with you.</p>
                        <p x-show="!customisedPriced()">Tell us your dates and group size, and describe what you'd like to do under special requests. Our team will price your tour and email you a quotation.</p>
                    </div>

                    <p class="form-error" x-show="stepError === 2" x-text="stepErrorText" x-cloak></p>
                </section>

                {{-- ---------- Step 3: Dates & guests ---------- --}}
                <section class="panel p-5 sm:p-7" x-show="step === 3" x-ref="step3" @if($startStep !== 3) data-pre-hidden @endif aria-labelledby="step3-title">
                    <h2 id="step3-title" tabindex="-1" class="text-xl font-display font-bold text-gray-900 outline-none">When are you visiting, and who's coming?</h2>
                    <p class="text-sm text-gray-500 mt-1 mb-6">Set your group size first, so the calendar shows availability for your party.</p>

                    @php
                        $counterBtn = 'w-9 h-9 rounded-full border border-gray-300 flex items-center justify-center text-gray-700 hover:border-forest-600 hover:text-forest-700 disabled:opacity-30 disabled:hover:border-gray-300';
                        $counterInput = 'w-12 text-center font-semibold text-gray-900 border-0 bg-transparent p-0 focus:ring-0 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none';
                        $paxCounters = [
                            'paxSingle' => ['name' => 'pax_single', 'label' => 'Adults, single room', 'hint' => 'Age 13 and above, own room', 'step' => 1, 'show' => 'room?.single'],
                            'paxTwin' => ['name' => 'pax_twin', 'label' => 'Adults, twin sharing', 'hint' => 'Age 13 and above, two to a room', 'step' => 2, 'show' => 'room?.twin'],
                            'paxChild' => ['name' => 'pax_child', 'label' => 'Children 7–12', 'hint' => 'Child package price', 'step' => 1, 'show' => 'true'],
                            'paxInfant' => ['name' => 'pax_infant', 'label' => 'Children 0–6', 'hint' => 'Price confirmed by our team', 'step' => 1, 'show' => 'true'],
                        ];
                    @endphp

                    @include('booking.partials.customised-group')

                    {{-- Guests: rate-card package, by room occupancy and age --}}
                    <div x-show="rateMode() === 'package'" data-pre-hidden class="mb-7">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            @foreach($paxCounters as $key => $g)
                            <div class="flex items-center justify-between rounded-2xl border border-gray-200 px-4 py-3" x-show="{{ $g['show'] }}">
                                <div>
                                    <label for="{{ $g['name'] }}" class="font-semibold text-gray-900 text-sm">{{ $g['label'] }}</label>
                                    <div class="text-xs text-gray-500">{{ $g['hint'] }}</div>
                                </div>
                                <div class="flex items-center gap-2">
                                    <button type="button" @click="bumpPax('{{ $key }}', -{{ $g['step'] }})" :disabled="{{ $key }} <= 0" class="{{ $counterBtn }}"
                                            aria-label="Fewer: {{ strtolower($g['label']) }}"><x-icon name="minus" class="w-4 h-4" /></button>
                                    <input type="number" id="{{ $g['name'] }}" name="{{ $g['name'] }}" x-model.number="{{ $key }}" @change="bumpPax('{{ $key }}', 0)"
                                           min="0" max="20" step="{{ $g['step'] }}" inputmode="numeric" class="{{ $counterInput }}"
                                           :disabled="rateMode() !== 'package' || !({{ $g['show'] }})" value="{{ $initial[$key] }}">
                                    <button type="button" @click="bumpPax('{{ $key }}', {{ $g['step'] }})" :disabled="{{ $key }} >= 20" class="{{ $counterBtn }}"
                                            aria-label="More: {{ strtolower($g['label']) }}"><x-icon name="plus" class="w-4 h-4" /></button>
                                </div>
                            </div>
                            @endforeach
                        </div>
                        <p class="form-hint mt-2">Guests aged 13 and above pay the adult price.</p>
                        @foreach(['pax_single', 'pax_twin', 'pax_child', 'pax_infant'] as $f)
                        @error($f)<p class="form-error">{{ $message }}</p>@enderror
                        @endforeach
                    </div>

                    {{-- Guests: day visit, by visitor category --}}
                    <div x-show="rateMode() === 'day_visit'" data-pre-hidden class="mb-7">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            @foreach($rateOptions['visitorCategories'] as $c)
                            <div class="flex items-center justify-between rounded-2xl border border-gray-200 px-4 py-3">
                                <div class="min-w-0">
                                    <label for="visitors_{{ $c['id'] }}" class="font-semibold text-gray-900 text-sm">{{ $c['name'] }}</label>
                                    <div class="text-xs text-gray-500" x-text="visitorRateText({{ $c['id'] }})"></div>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    <button type="button" @click="bumpVisitor({{ $c['id'] }}, -1)" :disabled="visitors[{{ $c['id'] }}] <= 0" class="{{ $counterBtn }}"
                                            aria-label="Fewer: {{ $c['name'] }}"><x-icon name="minus" class="w-4 h-4" /></button>
                                    <input type="number" id="visitors_{{ $c['id'] }}" name="visitors[{{ $c['id'] }}]" x-model.number="visitors[{{ $c['id'] }}]"
                                           @change="bumpVisitor({{ $c['id'] }}, 0)" min="0" max="100" inputmode="numeric" class="{{ $counterInput }}"
                                           :disabled="rateMode() !== 'day_visit'" value="{{ $initial['visitors']->{$c['id']} ?? 0 }}">
                                    <button type="button" @click="bumpVisitor({{ $c['id'] }}, 1)" :disabled="visitors[{{ $c['id'] }}] >= 100" class="{{ $counterBtn }}"
                                            aria-label="More: {{ $c['name'] }}"><x-icon name="plus" class="w-4 h-4" /></button>
                                </div>
                            </div>
                            @endforeach
                        </div>
                        <p class="form-hint mt-2">Choose "Person with Accessibility Needs" for any visitor it applies to, instead of their age group.</p>
                        @foreach($errors->keys() as $k)
                        @if(Str::startsWith($k, 'visitors'))<p class="form-error">{{ $errors->first($k) }}</p>@endif
                        @endforeach
                    </div>

                    {{-- Guests --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-7" x-show="rateMode() === ''">
                        @foreach(['adults' => ['name' => 'num_adults', 'label' => 'Adults', 'hint' => 'Age 12 and above', 'min' => 1], 'children' => ['name' => 'num_children', 'label' => 'Children', 'hint' => 'Under 12', 'min' => 0]] as $key => $g)
                        <div class="flex items-center justify-between rounded-2xl border border-gray-200 px-4 py-3">
                            <div>
                                <label for="{{ $g['name'] }}" class="font-semibold text-gray-900 text-sm">{{ $g['label'] }}</label>
                                <div class="text-xs text-gray-500" x-text="rateMode() === 'customised' ? @js($key === 'adults' ? 'Including teachers and group leaders' : 'Under 18') : @js($g['hint'])">{{ $g['hint'] }}</div>
                            </div>
                            <div class="flex items-center gap-2">
                                <button type="button" x-cloak @click="bump('{{ $key }}', -1)" :disabled="{{ $key }} <= {{ $g['min'] }}"
                                        class="w-9 h-9 rounded-full border border-gray-300 flex items-center justify-center text-gray-700 hover:border-forest-600 hover:text-forest-700 disabled:opacity-30 disabled:hover:border-gray-300"
                                        aria-label="Fewer {{ strtolower($g['label']) }}"><x-icon name="minus" class="w-4 h-4" /></button>
                                <input type="number" id="{{ $g['name'] }}" name="{{ $g['name'] }}" x-model.number="{{ $key }}" @change="onGuestsChange()"
                                       min="{{ $g['min'] }}" :max="maxGuests()" max="20" required inputmode="numeric"
                                       class="w-12 text-center font-semibold text-gray-900 border-0 bg-transparent p-0 focus:ring-0 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none"
                                       value="{{ $initial[$key] }}" @error($g['name']) aria-invalid="true" @enderror>
                                <button type="button" x-cloak @click="bump('{{ $key }}', 1)" :disabled="{{ $key }} >= maxGuests()"
                                        class="w-9 h-9 rounded-full border border-gray-300 flex items-center justify-center text-gray-700 hover:border-forest-600 hover:text-forest-700 disabled:opacity-30 disabled:hover:border-gray-300"
                                        aria-label="More {{ strtolower($g['label']) }}"><x-icon name="plus" class="w-4 h-4" /></button>
                            </div>
                        </div>
                        @endforeach
                    </div>
                    @error('num_adults')<p class="form-error -mt-5 mb-5">{{ $message }}</p>@enderror
                    @error('num_children')<p class="form-error -mt-5 mb-5">{{ $message }}</p>@enderror

                    <template x-if="pkg && (pkg.min || pkg.max)">
                        <p class="form-hint -mt-4 mb-6">This package is designed for <span x-text="`${pkg.min || 1}–${pkg.max || 'any number of'}`"></span> guests.</p>
                    </template>

                    {{-- Calendar --}}
                    <div class="flex items-end justify-between flex-wrap gap-2 mb-3">
                        <div class="form-label mb-0">Dates</div>
                        <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-500" x-show="resourceKey()" x-cloak>
                            <span class="flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-forest-500"></span>Available</span>
                            <span class="flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-amber-500"></span>Limited</span>
                            <span class="flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-red-500"></span>Unavailable</span>
                        </div>
                    </div>

                    <div class="rounded-2xl border border-gray-200 p-2 sm:p-4 relative" x-show="calendarReady" x-cloak>
                        <div x-ref="calendar"></div>
                        <div x-show="calendarLoading" class="absolute top-3 right-3 flex items-center gap-1.5 text-xs text-gray-500 bg-white/90 px-2 py-1 rounded-lg">
                            <svg class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                            Loading availability
                        </div>
                    </div>

                    {{-- Plain date fields: the real form inputs. Shown only if the calendar can't load. --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4" x-show="!calendarReady">
                        <div>
                            <label for="check_in_date" class="form-label">Check-in</label>
                            <input type="date" id="check_in_date" name="check_in_date" class="form-input" x-model="checkIn" @change="onDatesChange()"
                                   min="{{ date('Y-m-d') }}" value="{{ $initial['checkIn'] }}" required @error('check_in_date') aria-invalid="true" @enderror>
                        </div>
                        <div>
                            <label for="check_out_date" class="form-label">Check-out</label>
                            <input type="date" id="check_out_date" name="check_out_date" class="form-input" x-model="checkOut" @change="onDatesChange()"
                                   min="{{ date('Y-m-d', strtotime('+1 day')) }}" value="{{ $initial['checkOut'] }}" required @error('check_out_date') aria-invalid="true" @enderror>
                        </div>
                    </div>
                    @error('check_in_date')<p class="form-error">{{ $message }}</p>@enderror
                    @error('check_out_date')<p class="form-error">{{ $message }}</p>@enderror

                    {{-- Selection summary + live availability --}}
                    <div class="mt-4 space-y-3" x-cloak>
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm" x-show="checkIn">
                            <span class="font-medium text-gray-900" x-text="formatDate(checkIn)"></span>
                            <template x-if="!isDayVisit()"><x-icon name="arrow-right" class="w-4 h-4 text-gray-400" /></template>
                            <span class="font-medium" x-show="!isDayVisit()" :class="checkOut ? 'text-gray-900' : 'text-gray-500'" x-text="checkOut ? formatDate(checkOut) : 'Select check-out'"></span>
                            <span class="badge bg-gray-100 text-gray-600" x-show="nights() > 0" x-text="`${nights()} ${nights() === 1 ? 'night' : 'nights'}`"></span>
                            <button type="button" class="text-xs text-gray-500 underline hover:text-gray-800 ml-auto" @click="clearDates()">Clear dates</button>
                        </div>
                        <p class="text-sm text-gray-500" x-show="!checkIn && calendarReady" x-text="isDayVisit() ? 'Select the day of your visit.' : (type === 'customised' ? 'Select your arrival date, then your departure date. For a one-day tour, select the same date twice.' : 'Select your check-in date, then your check-out date.')"></p>

                        <div x-show="availability === 'checking'" class="flex items-center gap-2 text-sm text-gray-500" role="status">
                            <svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                            Checking availability…
                        </div>
                        <div x-show="availability === 'available'" role="status" class="flex items-center gap-2 text-sm font-medium text-forest-800 bg-forest-50 border border-forest-200 rounded-xl px-3.5 py-2.5">
                            <x-icon name="check-circle" class="w-5 h-5 text-forest-600" />
                            <span x-text="availabilityMessage || 'Available for your dates and group size.'"></span>
                        </div>
                        <div x-show="availability === 'unavailable'" role="alert" class="flex items-center gap-2 text-sm font-medium text-red-800 bg-red-50 border border-red-200 rounded-xl px-3.5 py-2.5">
                            <x-icon name="exclamation" class="w-5 h-5 text-red-600" />
                            <span x-text="availabilityMessage || 'Not available for these dates.'"></span>
                        </div>
                    </div>
                    @error('availability')<p class="form-error">{{ $message }}</p>@enderror

                    {{-- Rate-card package: stay, per-person prices and add-ons for the chosen dates --}}
                    <div x-show="rateMode() === 'package'" data-pre-hidden class="mt-7 space-y-6">
                        <div x-show="checkIn && checkOut && !stayCode()" class="rounded-xl bg-amber-50 border border-amber-200 px-3.5 py-2.5 text-sm text-amber-900" role="alert">
                            Package stays here are <span class="font-semibold" x-text="packageStays().join(', ') || 'not yet priced for these dates'"></span>.
                            Please choose dates that match one of them.
                        </div>

                        <template x-if="stayCode() && room && roomPrices()">
                            <div>
                                <div class="form-label">Price per person · <span x-text="`${stayCode()} ${room.name}`"></span></div>
                                <div class="rounded-2xl border border-gray-200 overflow-x-auto relative">
                                    <table class="w-full text-sm">
                                        <thead class="bg-gray-50 text-xs text-gray-500">
                                            <tr><th class="text-left font-medium px-3 sm:px-4 py-2"><span class="sr-only">Guest</span></th><th class="text-right font-medium px-3 sm:px-4 py-2">Malaysian</th><th class="text-right font-medium px-3 sm:px-4 py-2">Non-Malaysian</th></tr>
                                        </thead>
                                        <tbody class="divide-y divide-gray-100">
                                            <template x-for="row in priceRows()" :key="row.label">
                                                <tr><td class="px-3 sm:px-4 py-2 text-gray-700" x-text="row.label"></td><td class="px-3 sm:px-4 py-2 text-right tabular-nums whitespace-nowrap" x-text="row.my"></td><td class="px-3 sm:px-4 py-2 text-right tabular-nums whitespace-nowrap" x-text="row.intl"></td></tr>
                                            </template>
                                        </tbody>
                                    </table>
                                </div>
                                <p class="form-hint">Includes SST and tourism tax. Children 0–6 are priced by our team.</p>
                            </div>
                        </template>

                        <div x-show="availableAddOns().length">
                            <div class="form-label">Add-ons <span class="font-normal text-gray-500">(optional)</span></div>
                            <div class="space-y-2">
                                <template x-for="a in availableAddOns()" :key="a.id">
                                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 rounded-2xl border border-gray-200 px-4 py-3">
                                        <div class="min-w-0">
                                            <label :for="`addon_${a.id}`" class="font-semibold text-gray-900 text-sm" x-text="a.name"></label>
                                            <div class="text-xs text-gray-500" x-text="addOnText(a)"></div>
                                            <div class="text-xs text-amber-700 mt-0.5" x-show="addOnProblem(a)" x-text="addOnProblem(a)"></div>
                                        </div>
                                        <template x-if="a.unit === 'way'">
                                            <select :id="`addon_${a.id}`" :name="`addons[${a.id}]`" class="form-input sm:w-40" x-model.number="addons[a.id]">
                                                <option value="0">Not needed</option>
                                                <option value="1">One way</option>
                                                <option value="2">Return (2 ways)</option>
                                            </select>
                                        </template>
                                        <template x-if="a.unit === 'trip'">
                                            <select :id="`addon_${a.id}`" :name="`addons[${a.id}]`" class="form-input sm:w-40" x-model.number="addons[a.id]">
                                                <option value="0">Not needed</option>
                                                <option value="1">Yes, add it</option>
                                            </select>
                                        </template>
                                        <template x-if="a.unit === 'day'">
                                            <div class="flex items-center gap-2 shrink-0">
                                                <label :for="`addon_${a.id}`" class="text-xs text-gray-500">Days</label>
                                                <input type="number" :id="`addon_${a.id}`" :name="`addons[${a.id}]`" x-model.number="addons[a.id]" min="0" :max="nights() + 1" inputmode="numeric" class="form-input w-20 text-center">
                                            </div>
                                        </template>
                                        <template x-if="!['way', 'trip', 'day'].includes(a.unit)">
                                            <div class="flex items-center gap-2 shrink-0">
                                                <button type="button" @click="bumpAddOn(a, -1)" :disabled="!(addons[a.id] > 0)" class="w-9 h-9 rounded-full border border-gray-300 flex items-center justify-center text-gray-700 hover:border-forest-600 hover:text-forest-700 disabled:opacity-30"
                                                        :aria-label="`Fewer guests: ${a.name}`"><x-icon name="minus" class="w-4 h-4" /></button>
                                                <input type="number" :id="`addon_${a.id}`" :name="`addons[${a.id}]`" x-model.number="addons[a.id]" min="0" :max="groupSize()" inputmode="numeric"
                                                       class="w-12 text-center font-semibold text-gray-900 border-0 bg-transparent p-0 focus:ring-0 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none">
                                                <button type="button" @click="bumpAddOn(a, 1)" :disabled="(addons[a.id] || 0) >= groupSize()" class="w-9 h-9 rounded-full border border-gray-300 flex items-center justify-center text-gray-700 hover:border-forest-600 hover:text-forest-700 disabled:opacity-30"
                                                        :aria-label="`More guests: ${a.name}`"><x-icon name="plus" class="w-4 h-4" /></button>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                            </div>
                            @foreach($errors->keys() as $k)
                            @if(Str::startsWith($k, 'addons'))<p class="form-error">{{ $errors->first($k) }}</p>@endif
                            @endforeach
                        </div>
                    </div>

                    @include('booking.partials.customised-builder')

                    <p class="form-error" x-show="stepError === 3" x-text="stepErrorText" x-cloak></p>
                </section>

                {{-- ---------- Step 4: Details ---------- --}}
                <section class="panel p-5 sm:p-7" x-show="step === 4" x-ref="step4" @if($startStep !== 4) data-pre-hidden @endif aria-labelledby="step4-title">
                    <h2 id="step4-title" tabindex="-1" class="text-xl font-display font-bold text-gray-900 outline-none">Lead booker details</h2>
                    <p class="text-sm text-gray-500 mt-1 mb-6">We'll use these to confirm your booking and send payment instructions.</p>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <div class="md:col-span-2">
                            <label for="contact_name" class="form-label">Full name <span class="text-red-500" aria-hidden="true">*</span></label>
                            <input type="text" id="contact_name" name="contact_name" class="form-input" autocomplete="name" maxlength="255" required
                                   value="{{ old('contact_name', auth()->user()?->name) }}" @blur="validate($event.target)" @input="revalidate($event.target)"
                                   :aria-invalid="(!!fieldErrors.contact_name).toString()" aria-describedby="contact_name_hint contact_name_error"
                                   @error('contact_name') aria-invalid="true" @enderror>
                            <p id="contact_name_hint" class="form-hint">As shown on your IC or passport.</p>
                            <p id="contact_name_error" class="form-error" x-show="fieldErrors.contact_name" x-text="fieldErrors.contact_name" x-cloak></p>
                            @error('contact_name')<p class="form-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="contact_email" class="form-label">Email address <span class="text-red-500" aria-hidden="true">*</span></label>
                            <input type="email" id="contact_email" name="contact_email" class="form-input" autocomplete="email" maxlength="255" required
                                   value="{{ old('contact_email', auth()->user()?->email) }}" @blur="validate($event.target)" @input="revalidate($event.target)"
                                   :aria-invalid="(!!fieldErrors.contact_email).toString()" aria-describedby="contact_email_error"
                                   placeholder="you@example.com" @error('contact_email') aria-invalid="true" @enderror>
                            <p id="contact_email_error" class="form-error" x-show="fieldErrors.contact_email" x-text="fieldErrors.contact_email" x-cloak></p>
                            @error('contact_email')<p class="form-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="contact_phone" class="form-label">Phone number <span class="text-red-500" aria-hidden="true">*</span></label>
                            <input type="tel" id="contact_phone" name="contact_phone" class="form-input" autocomplete="tel" maxlength="30" required
                                   value="{{ old('contact_phone', auth()->user()?->phone) }}" @blur="validate($event.target)" @input="revalidate($event.target)"
                                   :aria-invalid="(!!fieldErrors.contact_phone).toString()" aria-describedby="contact_phone_error"
                                   placeholder="+60 12-345 6789" @error('contact_phone') aria-invalid="true" @enderror>
                            <p id="contact_phone_error" class="form-error" x-show="fieldErrors.contact_phone" x-text="fieldErrors.contact_phone" x-cloak></p>
                            @error('contact_phone')<p class="form-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="md:col-span-2">
                            <label for="contact_nationality" class="form-label">Nationality <span class="text-red-500" aria-hidden="true">*</span></label>
                            <select id="contact_nationality" name="contact_nationality" class="form-input" required x-model="nationality"
                                    @change="validate($event.target)" :aria-invalid="(!!fieldErrors.contact_nationality).toString()"
                                    aria-describedby="contact_nationality_hint contact_nationality_error" @error('contact_nationality') aria-invalid="true" @enderror>
                                <option value="">Select nationality</option>
                                @foreach($nationalities as $n)
                                <option value="{{ $n }}" {{ old('contact_nationality') === $n ? 'selected' : '' }}>{{ $n }}</option>
                                @endforeach
                            </select>
                            <p id="contact_nationality_hint" class="form-hint">Malaysian citizens are charged local rates; other nationalities may have a different rate.</p>
                            <p id="contact_nationality_error" class="form-error" x-show="fieldErrors.contact_nationality" x-text="fieldErrors.contact_nationality" x-cloak></p>
                            @error('contact_nationality')<p class="form-error">{{ $message }}</p>@enderror
                        </div>
                        @include('booking.partials.day-visit-contact', ['isDayVisit' => $initial['type'] === 'day_trip'])
                        <div class="md:col-span-2" x-data="{ count: {{ strlen(old('special_requests', '')) }} }">
                            <div class="flex justify-between items-baseline">
                                <label for="special_requests" class="form-label">Special requests <span class="font-normal text-gray-500">(optional)</span></label>
                                <span class="text-xs text-gray-500" x-cloak><span x-text="count"></span>/1000</span>
                            </div>
                            <textarea id="special_requests" name="special_requests" class="form-input" rows="3" maxlength="1000"
                                      @input="count = $event.target.value.length"
                                      placeholder="Dietary requirements, accessibility needs, specific interests…">{{ old('special_requests') }}</textarea>
                            @error('special_requests')<p class="form-error">{{ $message }}</p>@enderror
                        </div>
                    </div>

                    @include('booking.partials.day-visit-profile', ['isDayVisit' => $initial['type'] === 'day_trip'])
                </section>

                {{-- ---------- Step 5: Review ---------- --}}
                <section class="panel p-5 sm:p-7" x-show="step === 5" x-ref="step5" @if($startStep !== 5) data-pre-hidden @endif aria-labelledby="step5-title">
                    <h2 id="step5-title" tabindex="-1" class="text-xl font-display font-bold text-gray-900 outline-none">Review your booking request</h2>
                    <p class="text-sm text-gray-500 mt-1 mb-6">Check everything below, then submit. You can edit any section.</p>

                    <dl class="divide-y divide-gray-100 border-y border-gray-100" x-cloak>
                        <template x-for="row in reviewRows()" :key="row.label">
                            <div class="py-3.5 flex gap-4 items-start">
                                <dt class="w-32 shrink-0 text-sm text-gray-500" x-text="row.label"></dt>
                                <dd class="flex-1 text-sm font-medium text-gray-900 min-w-0 break-words" x-text="row.value"></dd>
                                <button type="button" class="text-sm text-forest-700 font-medium hover:underline shrink-0" @click="goTo(row.step)">Edit</button>
                            </div>
                        </template>
                    </dl>

                    {{-- Server-calculated estimate --}}
                    <div class="mt-6 rounded-2xl bg-gray-50 p-5" x-cloak>
                        <div class="flex items-center justify-between mb-3">
                            <div class="font-semibold text-gray-900">Estimated cost</div>
                            <span x-show="quoteState === 'loading'" class="text-xs text-gray-500">Calculating…</span>
                        </div>
                        <template x-if="quoteState === 'ready'">
                            <div class="space-y-2 text-sm">
                                <template x-if="quote.method === 'rate_card' && quote.lines.length">
                                    <ul class="space-y-1.5 pb-2 mb-1 border-b border-gray-200">
                                        <template x-for="(line, i) in quote.lines" :key="i">
                                            <li class="flex justify-between gap-4 text-gray-600">
                                                <span class="min-w-0"><span x-text="line.description"></span> <span class="text-gray-500 whitespace-nowrap" x-text="line.unit_price === null ? `× ${line.qty}` : `${line.qty} × ${money(line.unit_price)}`"></span></span>
                                                <span class="tabular-nums shrink-0" x-text="line.unit_price === null ? 'To confirm' : money(line.amount)"></span>
                                            </li>
                                        </template>
                                    </ul>
                                </template>
                                {{-- Customised tour: tour price, SST and tourism tax only (item rates are for the admin team) --}}
                                <template x-if="quote.rows">
                                    <div class="space-y-2">
                                        <template x-for="row in quote.rows" :key="row.label"><div class="flex justify-between text-gray-600"><span x-text="row.label"></span><span class="tabular-nums" x-text="money(row.amount)"></span></div></template>
                                    </div>
                                </template>
                                <template x-if="quote.tax_label && !quote.rows">
                                    <div class="space-y-2">
                                        <div class="flex justify-between text-gray-600"><span>Subtotal</span><span class="tabular-nums" x-text="money(quote.subtotal)"></span></div>
                                        <div class="flex justify-between text-gray-600"><span x-text="quote.tax_label"></span><span class="tabular-nums" x-text="money(quote.tax)"></span></div>
                                    </div>
                                </template>
                                <div class="flex justify-between pt-2 border-t border-gray-200 font-bold text-base text-gray-900"><span>Total</span><span class="text-forest-700 tabular-nums" x-text="money(quote.total)"></span></div>
                                <template x-for="note in quote.notes" :key="note"><p class="text-xs text-gray-500" x-text="note"></p></template>
                            </div>
                        </template>
                        <template x-if="quoteState === 'none'">
                            <div class="text-sm text-gray-600">
                                <template x-for="note in (quote?.notes?.length ? quote.notes : ['Pricing for day trips is confirmed by our team after review.'])" :key="note"><p x-text="note"></p></template>
                            </div>
                        </template>
                        <p x-show="quoteState === 'error' && !quoteError" class="text-sm text-gray-600">We couldn't load an estimate right now. The final amount will be shown on your confirmation.</p>
                        <p x-show="quoteState === 'error' && quoteError" class="text-sm text-red-700" role="alert" x-text="quoteError"></p>
                    </div>

                    <div class="mt-5 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                        <div class="font-semibold mb-1.5">Before you submit</div>
                        <ul class="space-y-1 text-amber-800 list-disc pl-5">
                            <li>Bookings are subject to availability and confirmation by our team.</li>
                            <li>Payment details will be provided upon booking confirmation.</li>
                            <li>Foreign visitors are subject to higher rates as indicated.</li>
                            <li x-show="quote?.method === 'legacy'">6% SST will be applied to the total amount.</li>
                        </ul>
                    </div>

                    <button type="submit" class="btn-primary w-full justify-center text-base py-4 mt-6" :disabled="submitting">
                        <svg x-show="submitting" x-cloak class="w-5 h-5 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                        <x-icon name="check-circle" class="w-5 h-5" x-show="!submitting" />
                        <span x-text="submitting ? 'Submitting…' : 'Submit booking request'">Submit booking request</span>
                    </button>
                </section>

                {{-- Navigation --}}
                <div class="flex items-center justify-between gap-3" x-cloak>
                    <button type="button" class="btn-ghost" x-show="step > 1" @click="back()">
                        <x-icon name="arrow-left" class="w-4 h-4" /> Back
                    </button>
                    <span x-show="step === 1"></span>
                    <button type="button" class="btn-primary" x-show="step < 5" @click="next()" :disabled="step === 3 && availability === 'checking'">
                        Continue <x-icon name="arrow-right" class="w-4 h-4" />
                    </button>
                </div>
            </div>

            {{-- ================= Summary sidebar ================= --}}
            <aside class="lg:col-span-4 lg:sticky lg:top-24 hidden lg:block" x-cloak aria-label="Booking summary">
                <div class="panel overflow-hidden">
                    <div class="bg-forest-900 px-5 py-4">
                        <div class="text-forest-300 text-xs font-semibold uppercase tracking-wider">Your trip</div>
                        <div class="text-white font-display text-lg font-bold mt-0.5" x-text="area ? area.name : 'Not chosen yet'"></div>
                        <div class="text-forest-300 text-xs mt-0.5" x-show="area" x-text="area?.location"></div>
                    </div>
                    <dl class="p-5 space-y-4 text-sm">
                        <div class="flex gap-3">
                            <x-icon name="cube" class="w-5 h-5 text-gray-400" />
                            <div class="min-w-0">
                                <dt class="text-xs text-gray-500">Experience</dt>
                                <dd class="font-medium text-gray-900" x-text="experienceLabel() || '—'"></dd>
                            </div>
                        </div>
                        <div class="flex gap-3">
                            <x-icon name="calendar" class="w-5 h-5 text-gray-400" />
                            <div>
                                <dt class="text-xs text-gray-500">Dates</dt>
                                <dd class="font-medium text-gray-900" x-text="datesLabel() || '—'"></dd>
                            </div>
                        </div>
                        <div class="flex gap-3">
                            <x-icon name="users" class="w-5 h-5 text-gray-400" />
                            <div>
                                <dt class="text-xs text-gray-500">Guests</dt>
                                <dd class="font-medium text-gray-900" x-text="guestsLabel()"></dd>
                            </div>
                        </div>
                    </dl>
                    <div class="px-5 pb-5">
                        <div class="rounded-xl bg-gray-50 p-3 text-xs text-gray-500 flex gap-2">
                            <x-icon name="shield" class="w-4 h-4 text-forest-600" />
                            No payment now. Our team reviews every request and emails you to confirm.
                        </div>
                    </div>
                </div>
                <p class="text-xs text-gray-500 mt-4 px-1">
                    Already booked? <a href="{{ route('booking.track') }}" class="text-forest-700 font-medium hover:underline">Track your booking</a>
                </p>
            </aside>
        </div>
    </form>
</div>

@push('scripts')
<script>
function bookingWizard(initial, catalog, startStep, rates) {
    const pad = (n) => String(n).padStart(2, '0');
    const ymd = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
    const parseYmd = (s) => { const [y, m, d] = s.split('-').map(Number); return new Date(y, m - 1, d); };

    return {
        ...initial,
        catalog,
        rates,
        step: startStep,
        maxStep: startStep,
        stepLabels: @js($steps),
        typeLabels: @js($typeLabels),
        stepError: null,
        stepErrorText: '',
        fieldErrors: {},
        nationality: @js(old('contact_nationality', '')),

        // Availability
        availability: 'idle', // idle | checking | available | unavailable
        availabilityMessage: '',
        availabilityTimer: null,
        availabilityRequest: 0,

        // Calendar
        fp: null,
        calendarReady: false,
        calendarLoading: false,
        dayStatus: {},
        loadedMonths: new Set(),

        // Quote
        quote: null,
        quoteState: 'idle', // idle | loading | ready | none | error
        quoteError: '',
        quoteRequest: 0,
        quoteTimer: null,

        submitting: false,

        get area() { return this.catalog[this.areaId] || null; },
        get pkg() { return this.type === 'package' && this.area ? (this.area.packages[this.packageId] || null) : null; },
        get acc() { return this.type === 'accommodation_only' && this.area ? (this.area.accommodations[this.accommodationId] || null) : null; },
        get room() { return this.rateMode() === 'package' ? (this.area.rooms[this.roomId] || null) : null; },

        init() {
            // Guests restored after a failed submit: keep their uploads, show the server's errors.
            this.tour.guests = this.tour.guests.map((g) => ({ ...this.newGuest(), ...g, key: ++this.guestKey, changed: false, touched: false }));
            this.$root.querySelectorAll('[data-pre-hidden]').forEach((el) => el.removeAttribute('data-pre-hidden'));
            // Drop a preselected package/room that doesn't belong to the chosen area.
            if (this.area && !this.area.packages[this.packageId]) this.packageId = '';
            if (this.area && !this.area.accommodations[this.accommodationId]) this.accommodationId = '';
            if (this.area && !this.area.rooms[this.roomId]) this.roomId = '';
            this.keepTypeOffered();
            this.syncCounts();

            this.initCalendar();
            if (this.checkIn && this.checkOut) this.checkAvailability();
            if (this.step === 5) this.loadQuote();

            // Customised tour: keep the estimate up to date while the tour is built.
            this.$watch(() => JSON.stringify([this.tour, this.adults, this.children, this.checkIn, this.checkOut, this.type, this.areaId]), () => {
                if (this.rateMode() === 'customised') this.syncCounts();
                if (this.rateMode() === 'customised' && this.step === 3) this.scheduleQuote();
            });
            if (this.rateMode() === 'customised' && !this.tour.guests.length) this.addGuest();
            if (this.rateMode() === 'customised' && this.step === 3) this.scheduleQuote();
        },

        // ---------- Navigation ----------
        goTo(n) {
            if (n > this.maxStep || n === this.step) return;
            this.step = n;
            this.afterStepChange();
        },
        back() { if (this.step > 1) { this.step--; this.afterStepChange(); } },
        next() {
            if (!this.validateStep(this.step)) return;
            this.step++;
            this.maxStep = Math.max(this.maxStep, this.step);
            this.afterStepChange();
        },
        afterStepChange() {
            this.stepError = null;
            if (this.step === 3) this.$nextTick(() => this.fp && this.fp.redraw());
            if (this.step === 3 && this.rateMode() === 'customised') this.scheduleQuote();
            if (this.step === 5) this.loadQuote();
            this.$nextTick(() => {
                const top = this.$root.getBoundingClientRect().top + window.scrollY - 96;
                if (window.scrollY > top) window.scrollTo({ top, behavior: 'smooth' });
                document.getElementById(`step${this.step}-title`)?.focus({ preventScroll: true });
            });
        },
        fail(step, text) { this.stepError = step; this.stepErrorText = text; return false; },
        validateStep(n) {
            this.stepError = null;
            if (n === 1 && !this.areaId) return this.fail(1, 'Please choose a conservation area.');
            if (n === 2) {
                if (this.type === 'package' && !this.pkg) return this.fail(2, 'Please choose a package.');
                if (this.type === 'accommodation_only' && !this.acc) return this.fail(2, 'Please choose an accommodation.');
                if (this.rateMode() === 'package' && !this.room) return this.fail(2, 'Please choose a room type.');
                if (!this.offers(this.type)) return this.fail(2, 'Please choose how you would like to visit.');
            }
            if (n === 3) {
                const mode = this.rateMode();
                if (mode === 'package') {
                    if (this.paxSingle + this.paxTwin < 1) return this.fail(3, 'Add at least one adult (13 years and above).');
                    if (this.paxTwin % 2 !== 0) return this.fail(3, 'Twin sharing is two adults to a room, so enter an even number.');
                    if (this.groupSize() > 20) return this.fail(3, 'Groups of more than 20 guests: please contact us.');
                } else if (mode === 'day_visit') {
                    if (this.adults < 1) return this.fail(3, 'Add at least one adult, senior or person with accessibility needs.');
                    if (this.adults > 20 || this.children > 20) return this.fail(3, 'Groups of more than 20 adults or 20 children: please contact us.');
                } else if (mode === 'customised') {
                    // The guest list is checked by tourProblem() below.
                } else if (!(this.adults >= 1 && this.adults <= this.maxGuests()) || !(this.children >= 0 && this.children <= this.maxGuests())) {
                    return this.fail(3, `Group size must be 1–${this.maxGuests()} adults and 0–${this.maxGuests()} children.`);
                }
                if (this.isDayVisit()) {
                    if (!this.checkIn) return this.fail(3, 'Please select the day of your visit.');
                } else if (this.type === 'customised') {
                    if (!this.checkIn || !this.checkOut) return this.fail(3, 'Please select your arrival and departure dates (the same date twice for a one-day tour).');
                    if (this.checkOut < this.checkIn) return this.fail(3, 'The departure date must be on or after the arrival date.');
                } else {
                    if (!this.checkIn || !this.checkOut) return this.fail(3, 'Please select both a check-in and a check-out date.');
                    if (this.checkOut <= this.checkIn) return this.fail(3, 'Check-out must be after check-in.');
                }
                if (mode === 'customised') {
                    const problem = this.tourProblem();
                    if (problem) return this.fail(3, problem);
                }
                if (mode === 'package' && !this.stayCode()) return this.fail(3, `Package stays here are ${this.packageStays().join(', ')}. Please choose dates that match one of them.`);
                if (mode === 'package') {
                    const problem = this.availableAddOns().map((a) => this.addOnProblem(a)).find(Boolean);
                    if (problem) return this.fail(3, problem);
                }
                if (this.availability === 'unavailable') return this.fail(3, 'Those dates are unavailable for your group. Please choose different dates.');
            }
            if (n === 4) {
                const fields = [...this.$refs.step4.querySelectorAll('input, select, textarea')];
                const invalid = fields.filter((el) => !this.validate(el));
                if (invalid.length) { invalid[0].focus(); return false; }
            }
            return true;
        },
        onEnter(e) {
            if (e.target.tagName === 'TEXTAREA' || e.target.type === 'submit' || e.target.type === 'button') return;
            if (this.step < 5) { e.preventDefault(); this.next(); }
        },
        onSubmit(e) {
            if (this.step < 5) { e.preventDefault(); this.next(); return; }
            for (let n = 1; n <= 4; n++) {
                if (!this.validateStep(n)) { e.preventDefault(); this.step = n; this.afterStepChange(); return; }
            }
            this.submitting = true;
        },

        // ---------- Field validation (client-side hints; the server is authoritative) ----------
        validate(el) {
            if (!el.name) return true;
            // Disabled fields (e.g. the Day Visit questions on other booking types) are
            // never sent; Chrome still flags an empty disabled select or radio as missing.
            if (!el.willValidate) { this.fieldErrors[el.name] = ''; return true; }
            let msg = '';
            if (el.validity.valueMissing) msg = 'This field is required.';
            else if (el.validity.typeMismatch && el.type === 'email') msg = 'Enter a valid email address, e.g. name@example.com.';
            else if (el.validity.tooLong) msg = `Please keep this under ${el.maxLength} characters.`;
            else if (!el.checkValidity()) msg = el.validationMessage;
            this.fieldErrors[el.name] = msg;
            return !msg;
        },
        revalidate(el) { if (this.fieldErrors[el.name]) this.validate(el); },

        // ---------- Selection changes ----------
        onAreaChange() {
            this.packageId = '';
            this.accommodationId = '';
            this.roomId = '';
            this.stepError = null;
            this.keepTypeOffered();
            this.onTypeChange();
        },
        onTypeChange() {
            this.stepError = null;
            this.syncCounts();
            this.setCalendarMode();
            this.onResourceChange();
        },
        onResourceChange() {
            this.dayStatus = {};
            this.loadedMonths = new Set();
            this.fp && this.fp.redraw();
            this.loadCalendarStatus();
            this.checkAvailability();
        },
        onGuestsChange() {
            this.adults = Math.min(this.maxGuests(), Math.max(1, parseInt(this.adults) || 1));
            this.children = Math.min(this.maxGuests(), Math.max(0, parseInt(this.children) || 0));
            this.onResourceChange();
        },
        bump(key, delta) { this[key] = (parseInt(this[key]) || 0) + delta; this.onGuestsChange(); },
        bumpPax(key, delta) {
            this[key] = Math.min(20, Math.max(0, (parseInt(this[key]) || 0) + delta));
            this.stepError = null;
            this.syncCounts();
            this.onResourceChange();
        },
        bumpVisitor(id, delta) {
            this.visitors[id] = Math.min(100, Math.max(0, (parseInt(this.visitors[id]) || 0) + delta));
            this.stepError = null;
            this.syncCounts();
        },
        bumpAddOn(a, delta) {
            this.addons[a.id] = Math.min(this.groupSize(), Math.max(0, (parseInt(this.addons[a.id]) || 0) + delta));
            this.stepError = null;
        },
        // Keep num_adults / num_children (availability, the bookings table) in
        // step with the detailed counts. The server derives them the same way.
        syncCounts() {
            const mode = this.rateMode();
            if (mode === 'package') {
                this.adults = this.paxSingle + this.paxTwin;
                this.children = this.paxChild + this.paxInfant;
            } else if (mode === 'day_visit') {
                let adults = 0, children = 0;
                for (const c of this.rates.visitorCategories) {
                    const n = parseInt(this.visitors[c.id]) || 0;
                    if (c.code.startsWith('CHILD')) children += n; else adults += n;
                }
                this.adults = adults;
                this.children = children;
            } else if (mode === 'customised') {
                const s = this.guestSummary();
                this.adults = s.adults + s.unknown;
                this.children = s.children;
            } else {
                this.adults = Math.min(this.maxGuests(), Math.max(1, parseInt(this.adults) || 1));
                this.children = Math.min(this.maxGuests(), Math.max(0, parseInt(this.children) || 0));
            }
        },
        onDatesChange() {
            if (this.fp) this.fp.setDate([this.checkIn, this.checkOut].filter(Boolean), false);
            this.checkAvailability();
        },
        clearDates() {
            this.checkIn = ''; this.checkOut = '';
            this.fp && this.fp.clear();
            this.availability = 'idle';
        },
        areaHas(kind) { return this.area && Object.keys(this.area[kind]).length > 0; },

        // ---------- Booking types and rate-card pricing ----------
        offeredTypes() { return this.area ? this.area.types : []; },
        offers(t) { return this.offeredTypes().includes(t); },
        keepTypeOffered() {
            if (this.area && !this.offers(this.type) && this.offeredTypes().length) this.type = this.offeredTypes()[0];
        },
        isDayVisit() { return this.type === 'day_trip'; },
        // 'package' = priced by room/occupancy; 'day_visit' = priced by visitor category; '' = the original form.
        rateMode() {
            if (this.type === 'package' && this.area && Object.keys(this.area.rooms).length) return 'package';
            if (this.type === 'day_trip' && this.dayVisitPriced()) return 'day_visit';
            if (this.type === 'customised' && this.customisedPriced()) return 'customised';
            return '';
        },
        maxGuests() { return this.type === 'customised' ? 200 : 20; },
        // The ACTIVE rate card covering the visit date (or today, before a date is chosen).
        card() {
            const day = this.checkIn || ymd(new Date());
            return this.rates.cards.find((c) => c.from <= day && c.to >= day) || (this.checkIn ? null : this.rates.cards[0]) || null;
        },
        dayVisitPriced() { return !!(this.area && this.card()?.dayVisit?.[this.areaId]); },
        customisedPriced() { return !!(this.area && this.card()?.customised?.[this.areaId]?.length); },

        // ---------- Customised tour guest list (the server reads it again: TourGuests) ----------
        guestKey: 0,
        todayYmd() { return ymd(new Date()); },
        // MyKad / MyKid: YYMMDD-PB-###G. Date of birth from the first six digits; last digit odd = male.
        parseMyKad(value) {
            const d = String(value || '').replace(/[\s-]/g, '');
            if (!/^\d{12}$/.test(d)) return null;
            const today = new Date(); today.setHours(0, 0, 0, 0);
            const yy = +d.slice(0, 2), mm = +d.slice(2, 4), dd = +d.slice(4, 6), pb = +d.slice(6, 8);
            if ([0, 17, 18, 19, 20, 69, 70, 73, 80, 81, 94, 95, 96, 97].includes(pb)) return null;
            const year = 2000 + yy > today.getFullYear() ? 1900 + yy : 2000 + yy;
            const dob = new Date(year, mm - 1, dd);
            if (dob.getFullYear() !== year || dob.getMonth() !== mm - 1 || dob.getDate() !== dd || dob > today) return null;
            return { dob, gender: (+d.slice(-1)) % 2 === 1 ? 'M' : 'F' };
        },
        guestDob(g) {
            if (g.origin === 'LOCAL') return this.parseMyKad(g.id_no)?.dob || null;
            if (!/^\d{4}-\d{2}-\d{2}$/.test(g.dob || '')) return null;
            const dob = parseYmd(g.dob);
            return dob > new Date() ? null : dob;
        },
        guestGender(g) { return g.origin === 'LOCAL' ? (this.parseMyKad(g.id_no)?.gender || '') : g.gender; },
        // Age on the arrival date (today until the dates are chosen).
        guestAge(g) {
            const dob = this.guestDob(g);
            if (!dob) return null;
            const on = this.checkIn ? parseYmd(this.checkIn) : new Date();
            let age = on.getFullYear() - dob.getFullYear();
            if (on.getMonth() < dob.getMonth() || (on.getMonth() === dob.getMonth() && on.getDate() < dob.getDate())) age--;
            return Math.max(0, age);
        },
        guestCat(g) {
            const age = this.guestAge(g);
            if (age === null) return null;
            const band = this.rates.guestBands.find(([max]) => max === null || age <= max);
            const code = band ? band[g.origin === 'INTL' ? 2 : 1] : null;
            return this.rates.customisedCategories.find((c) => c.code === code) || null;
        },
        // Guests whose category and visitor type are known: they price the tour.
        readyGuests() {
            return this.tour.guests.map((g) => ({ ...g, cat: this.guestCat(g) })).filter((g) => g.cat && g.type);
        },
        guestInfo(g) {
            const dob = this.guestDob(g), cat = this.guestCat(g);
            if (!dob || !cat) return '';
            const gender = { M: 'Male', F: 'Female' }[this.guestGender(g)] || '';
            const born = dob.toLocaleDateString('en-MY', { day: 'numeric', month: 'short', year: 'numeric' });
            return [`Born ${born}`, `${this.guestAge(g)} on arrival`, gender, g.origin === 'INTL' ? 'International' : 'Local', cat.name].filter(Boolean).join(' · ');
        },
        guestFieldProblem(g, field) {
            const intl = g.origin === 'INTL';
            switch (field) {
                case 'name': return g.name.trim() ? '' : 'Enter the full name.';
                case 'id_no':
                    if (!intl) return this.parseMyKad(g.id_no) ? '' : 'Enter a valid 12-digit MyKad / MyKid number, e.g. 080312-12-1234.';
                    return /^[A-Za-z0-9]{5,20}$/.test(String(g.id_no).replace(/[^A-Za-z0-9]/g, '')) ? '' : 'Enter the passport number.';
                case 'nationality':
                    if (!intl) return '';
                    if (/^malaysia/i.test(g.nationality.trim())) return 'Malaysians: choose Local and enter the MyKad / MyKid number.';
                    return g.nationality.trim() ? '' : 'Choose the nationality on the passport.';
                case 'dob': return !intl || this.guestDob(g) ? '' : 'Enter the date of birth.';
                case 'gender': return !intl || g.gender ? '' : 'Choose male or female.';
                case 'type': return g.type ? '' : 'Choose the visitor type.';
                case 'document': return g.document ? '' : `Upload a copy of the ${intl ? 'passport' : 'MyKad / MyKid'}.`;
            }
            return '';
        },
        guestProblem(g, i, withDocument = true) {
            if (g.uploading) return 'please wait for the upload to finish.';
            const fields = ['name', 'id_no', 'nationality', 'dob', 'gender', 'type', ...(withDocument ? ['document'] : [])];
            for (const f of fields) { const p = this.guestFieldProblem(g, f); if (p) return p.charAt(0).toLowerCase() + p.slice(1); }
            const dup = this.tour.guests.findIndex((x, j) => j < i && x.origin === g.origin && String(x.id_no).replace(/[^A-Za-z0-9]/g, '').toUpperCase() === String(g.id_no).replace(/[^A-Za-z0-9]/g, '').toUpperCase());
            return dup >= 0 ? `the same ${g.origin === 'INTL' ? 'passport' : 'MyKad'} number as guest ${dup + 1}.` : '';
        },
        // A server error until the guest is changed, then the browser's own check once the guest was touched.
        guestError(g, i, field) {
            if (!g.changed && this.guestErrors[`${i}.${field}`]) return this.guestErrors[`${i}.${field}`];
            return g.touched && field !== 'document' ? this.guestFieldProblem(g, field) : '';
        },
        onGuestChange(g) {
            g.changed = true;
            this.stepError = null;
            this.onTourChange();
        },
        newGuest(from = null) {
            return { key: ++this.guestKey, name: '', origin: from?.origin || 'LOCAL', id_no: '', nationality: from?.origin === 'INTL' ? from.nationality : '',
                dob: '', gender: '', type: from?.type || '', stay: from?.stay || '', document: '', doc_name: '', uploading: false, uploadError: '', touched: false, changed: true };
        },
        addGuest() {
            if (this.tour.guests.length >= this.rates.maxGuests) return;
            this.tour.guests.push(this.newGuest(this.tour.guests[this.tour.guests.length - 1]));
            this.stepError = null;
            this.$nextTick(() => document.getElementById(`g${this.guestKey}_name`)?.focus());
        },
        removeGuest(i) {
            this.tour.guests.splice(i, 1);
            this.guestErrors = {}; // numbered by position
            this.stepError = null;
            this.onTourChange();
        },
        async uploadGuestDocument(g, e) {
            const file = e.target.files?.[0];
            e.target.value = '';
            if (!file) return;
            g.uploadError = '';
            g.changed = true;
            if (file.size > this.rates.documentMaxKb * 1024) { g.uploadError = `The file is larger than ${this.rates.documentMaxKb / 1024} MB. Please upload a smaller photo or scan.`; return; }
            g.uploading = true;
            const body = new FormData();
            body.append('document', file);
            body.append('_token', this.$refs.form.querySelector('[name=_token]').value);
            try {
                const res = await fetch(@js(route('booking.guest-document')), { method: 'POST', body, headers: { Accept: 'application/json' } });
                const data = await res.json().catch(() => ({}));
                if (res.status === 429) throw new Error('Too many uploads at once. Please wait a minute and try again.');
                if (!res.ok) throw new Error(Object.values(data.errors || {})[0]?.[0] || 'The file could not be uploaded. Please try again.');
                g.document = data.token;
                g.doc_name = file.name.slice(0, 80);
            } catch (err) {
                g.uploadError = err.message;
            } finally {
                g.uploading = false;
            }
        },
        guestSummary() {
            const s = { total: this.tour.guests.length, adults: 0, children: 0, unknown: 0, male: 0, female: 0, local: 0, international: 0, categories: [], types: [] };
            const cats = {}, types = {};
            for (const g of this.tour.guests) {
                const age = this.guestAge(g), cat = this.guestCat(g), gender = this.guestGender(g);
                if (age === null) s.unknown++; else if (age >= this.rates.adultAge) s.adults++; else s.children++;
                if (gender === 'M') s.male++; if (gender === 'F') s.female++;
                if (g.origin === 'INTL') s.international++; else s.local++;
                if (cat) cats[cat.name] = (cats[cat.name] || 0) + 1;
                const type = this.rates.visitorTypes.find((t) => String(t.id) === String(g.type))?.name;
                if (type) types[type] = (types[type] || 0) + 1;
            }
            s.categories = Object.entries(cats).sort();
            s.types = Object.entries(types);
            return s;
        },

        // ---------- Customised tour builder ----------
        allTourItems() { return this.card()?.customised?.[this.areaId] || []; },
        // The categories of the guests an item is for (everyone, or its visitor type only).
        itemCats(i) { return [...new Set(this.readyGuests().filter((g) => i.type === null || String(g.type) === String(i.type)).map((g) => g.cat.id))]; },
        // Item rates are for the admin team only: the page knows which categories an item is offered to, not its price.
        offeredToGroup(i) { return this.itemCats(i).some((c) => i.cats.includes(c)); },
        groupTypes() { return new Set(this.tour.guests.map((g) => String(g.type)).filter(Boolean)); },
        // Items offered to the group's visitor types and categories (all of them before the guests are entered).
        tourItems(category) {
            const ready = this.readyGuests().length > 0;
            return this.allTourItems().filter((i) => i.category === category
                && (i.type === null || this.groupTypes().has(String(i.type)))
                && (!ready || this.offeredToGroup(i)));
        },
        quantityItems(category) { return this.tourItems(category).filter((i) => i.basis === 'QUANTITY'); },
        // Whether a guest stays in the hostel or tented camp (their user charge has its own rate).
        inBasic(g) { return !!(g.stay && this.item(g.stay)?.basic); },
        userChargeFor(basic) { const charges = this.tourItems('USER_CHARGE'); return charges.find((i) => !!i.basic === basic) || charges[0] || null; },
        autoItems() {
            const kinds = new Set(this.tour.guests.length ? this.tour.guests.map((g) => this.inBasic(g)) : [false]);
            const userCharges = [...new Set([...kinds].map((k) => this.userChargeFor(k)).filter(Boolean))];
            return [...this.tourItems('COMPULSORY').filter((i) => i.basis !== 'QUANTITY'), ...userCharges];
        },
        // "Charged automatically": who each compulsory charge applies to and how often, from the guest
        // list and dates. Counts only: the rates are for the admin team and never reach the page.
        autoCharges() {
            const plural = (n, one, many) => `${n} ${n === 1 ? one : many}`;
            const ready = this.readyGuests();
            const dated = !!(this.checkIn && this.checkOut);
            const nights = this.nights(), days = nights + 1;
            const rows = [], skipped = [];
            for (const i of this.autoItems()) {
                const typeName = i.type === null ? '' : (this.rates.visitorTypes.find((t) => String(t.id) === String(i.type)) || {});
                const guests = ready.filter((g) => (i.type === null || String(g.type) === String(i.type)) && i.cats.includes(g.cat.id)
                    && (i.category !== 'USER_CHARGE' || this.userChargeFor(this.inBasic(g)) === i)).length;
                let who = i.type === null && guests === this.tour.guests.length && guests > 1 ? `all ${guests} guests`
                    : typeName.code === 'RESEARCHER' ? plural(guests, 'researcher', 'researchers')
                    : plural(guests, 'guest', 'guests') + (typeName.name ? ` (${typeName.name})` : '');
                let applies = '';
                if (!ready.length || !dated) applies = 'Worked out from your guest list and dates';
                else if (i.basis === 'PER_PERSON_NIGHT' && nights === 0) { skipped.push(`No ${i.name.toLowerCase()} on a one-day tour.`); continue; }
                else if (i.basis === 'PER_PERSON_NIGHT') applies = `${who} × ${plural(nights, 'night', 'nights')}`;
                else if (i.basis === 'PER_PERSON_DAY') applies = `${who} × ${plural(days, 'day', 'days')}`;
                else if (i.basis === 'PER_PERSON') applies = `${who}, once`;
                else applies = 'For your group';
                rows.push({ id: i.id, name: i.name, note: i.note || '', applies: applies.charAt(0).toUpperCase() + applies.slice(1) });
            }
            // Charges for one visitor type that this group does not have (e.g. the bench fee: researchers only).
            if (dated && ready.length) {
                const shown = new Set(this.autoItems().map((i) => i.id));
                for (const i of this.allTourItems()) {
                    if (i.category !== 'COMPULSORY' || i.basis === 'QUANTITY' || i.type === null || shown.has(i.id)) continue;
                    const t = this.rates.visitorTypes.find((x) => String(x.id) === String(i.type));
                    skipped.push(t?.code === 'RESEARCHER' ? `No ${i.name.toLowerCase()}: no researchers in your group.` : `No ${i.name.toLowerCase()}: only for ${t?.name || 'another visitor type'}.`);
                }
            }
            return { rows, skipped };
        },
        // How an item is charged, without its rate (e.g. "Charged per guest, per night").
        tourRateText(i) { const u = this.unitText(i); return u ? `Charged ${u}` : ''; },
        unitText(i) {
            if (/camera/i.test(i.name)) return 'per camera';
            return { PER_PERSON: 'per guest', PER_PERSON_NIGHT: 'per guest, per night', PER_PERSON_DAY: 'per guest, per day',
                PER_UNIT_NIGHT: 'a night', PER_GUIDE_DAY: 'per guide, per day' }[i.basis] || (i.unit ? `per ${i.unit.replace(/^per-/, '').replace('-', ' ')}` : '');
        },
        // ---------- Accommodation, guest by guest ----------
        hasLodging() { return this.allTourItems().some((i) => i.category === 'ACCOMMODATION'); },
        // The types offered to one guest: their visitor type and, once their age is known, their category.
        guestStays(g) {
            const cat = this.guestCat(g);
            return this.allTourItems().filter((i) => i.category === 'ACCOMMODATION'
                && (i.type === null || String(i.type) === String(g.type)) && (!cat || i.cats.includes(cat.id)));
        },
        item(id) { return this.allTourItems().find((i) => String(i.id) === String(id)) || null; },
        perUnit(i) { return i && i.basis !== 'PER_PERSON_NIGHT'; },
        unitLabel(i) { return (i?.unit || '').startsWith('house') ? 'Houses' : 'Rooms'; },
        // Each chosen type with its guests: [{ item, guests: n, intl: n }].
        stays() {
            const by = {};
            for (const g of this.tour.guests) {
                const i = g.stay ? this.item(g.stay) : null;
                if (!i) continue;
                by[i.id] ??= { item: i, guests: 0, intl: 0 };
                by[i.id].guests++;
                if (g.origin === 'INTL') by[i.id].intl++;
            }
            return Object.values(by);
        },
        lodging() { return this.stays()[0]?.item || null; },
        allBasic() { const s = this.stays(); return s.length > 0 && s.every((x) => !!x.item.basic); },
        lodgedIntl() { return this.stays().reduce((n, s) => n + s.intl, 0); },
        // Rooms default to two guests to a room; a house is one.
        defaultUnits(s) { return (s.item.unit || '').startsWith('house') ? 1 : Math.max(1, Math.ceil(s.guests / 2)); },
        bumpUnits(id, delta) { this.tour.units = { ...this.tour.units, [id]: Math.min(200, Math.max(1, (parseInt(this.tour.units[id]) || 0) + delta)) }; },
        stayEveryone(id) {
            for (const g of this.tour.guests) {
                if (!id || this.guestStays(g).some((i) => String(i.id) === String(id))) { g.stay = id; g.changed = true; }
            }
            this.onTourChange();
        },
        onLodgingChange() {
            if (!this.allBasic()) {
                for (const d of Object.keys(this.tour.meals)) this.tour.meals[d] = (this.tour.meals[d] || []).filter((c) => c !== 'OWN');
            }
            if (!this.stays().length) this.tour.extras = {};
            for (const s of this.stays()) {
                if (this.perUnit(s.item) && !(this.tour.units[s.item.id] >= 1)) this.tour.units = { ...this.tour.units, [s.item.id]: this.defaultUnits(s) };
            }
        },
        onTourChange() {
            this.stepError = null;
            // Drop choices the new visitor type or category doesn't offer.
            const ok = (id, cat) => !id || this.tourItems(cat).some((i) => String(i.id) === String(id));
            for (const g of this.tour.guests) {
                if (g.stay && !this.guestStays(g).some((i) => String(i.id) === String(g.stay))) g.stay = '';
            }
            this.onLodgingChange();
            if (!ok(this.tour.guide_item_id, 'GUIDE')) this.tour.guide_item_id = '';
            if (!this.tour.guide_item_id && this.readyGuests().length) this.tour.guide_item_id = String(this.tourItems('GUIDE')[0]?.id || '');
        },
        taxRoomsShown() { return this.lodgedIntl() > 0; },
        autoTaxRooms() { return Math.ceil(this.lodgedIntl() / 2); },
        bumpTaxRooms(delta) {
            const most = this.lodgedIntl();
            const now = this.tour.rooms === '' ? this.autoTaxRooms() : (parseInt(this.tour.rooms) || 0);
            this.tour.rooms = Math.min(most, Math.max(1, now + delta));
        },
        bumpTour(key, delta, min = 0) { this.tour[key] = Math.min(200, Math.max(min, (parseInt(this.tour[key]) || 0) + delta)); },
        bumpTourMap(map, id, delta) { this.tour[map][id] = Math.min(map === 'items' ? 999 : 200, Math.max(0, (parseInt(this.tour[map][id]) || 0) + delta)); },
        guidesNeeded() { const pax = this.tour.guests.length; return pax > 0 ? Math.ceil(pax / this.rates.paxPerGuide) : 0; },
        tourDays() {
            if (!this.checkIn) return [];
            const days = (this.checkOut ? this.nights() : 0) + 1;
            return Array.from({ length: days }, (_, index) => {
                const d = parseYmd(this.checkIn); d.setDate(d.getDate() + index);
                return { index, label: d.toLocaleDateString('en-MY', { weekday: 'short', day: 'numeric', month: 'short' }) };
            });
        },
        mealChoices() {
            const codes = new Set(this.tourItems('MEAL').map((i) => i.meal));
            const choices = [['B', 'Breakfast'], ['L', 'Lunch'], ['D', 'Dinner'], ['TEA', 'Tea break']]
                .filter(([code]) => codes.has(code) || (codes.has('FULL') && code !== 'TEA'));
            if (this.allBasic()) choices.push(['OWN', 'Own food']);
            return choices.map(([code, label]) => ({ code, label }));
        },
        toggleMeal(day, code, on) {
            let codes = (this.tour.meals[day] || []).filter((c) => c !== code);
            if (on) codes = code === 'OWN' ? ['OWN'] : [...codes.filter((c) => c !== 'OWN'), code];
            this.tour.meals = { ...this.tour.meals, [day]: codes };
        },
        setAllMeals(codes) {
            const meals = {};
            for (const d of this.tourDays()) meals[d.index] = [...codes];
            this.tour.meals = meals;
        },
        mealHint() {
            const full = this.tourItems('MEAL').find((i) => i.meal === 'FULL');
            const parts = [];
            if (full && (!this.readyGuests().length || this.offeredToGroup(full))) parts.push('Breakfast, lunch and dinner on the same day are charged as one full-meals day.');
            parts.push(this.allBasic() ? 'Staying in the hostel or tented camp, you may bring your own food.' : 'Own food arrangement is only when everyone staying is in the hostel or tented camp.');
            return parts.join(' ');
        },
        tourProblem(withDocuments = true) {
            if (!this.tour.guests.length) return 'Add the guests in your group.';
            for (const [i, g] of this.tour.guests.entries()) {
                const problem = this.guestProblem(g, i, withDocuments);
                if (problem) {
                    if (withDocuments) this.tour.guests.forEach((x) => { x.touched = true; });
                    return `Guest ${i + 1}: ${problem}`;
                }
            }
            if (this.stays().length && this.nights() < 1) return 'Accommodation needs at least one night. Choose a later departure date, or no accommodation.';
            for (const s of this.stays()) {
                if (this.perUnit(s.item) && !(this.tour.units[s.item.id] >= 1)) return `Enter how many ${this.unitLabel(s.item).toLowerCase()} you need for ${s.item.name}.`;
            }
            if (this.taxRoomsShown() && this.tour.rooms !== '' && !(this.tour.rooms >= 1 && this.tour.rooms <= this.lodgedIntl())) return `Enter how many rooms your international guests need: 1 to ${this.lodgedIntl()}.`;
            if (this.tourItems('GUIDE').length && !this.tour.guide_item_id) return 'Please choose the type of guide.';
            return '';
        },
        tourSummary() {
            const name = (id) => this.allTourItems().find((i) => String(i.id) === String(id))?.name;
            const s = this.guestSummary();
            const days = this.tourDays();
            const meals = days.map((d) => {
                const m = this.tour.meals[d.index] || [];
                return m.length ? `Day ${d.index + 1}: ${m.map((c) => ({ B: 'B', L: 'L', D: 'D', TEA: 'tea', OWN: 'own food' }[c])).join(', ')}` : '';
            }).filter(Boolean).join(' · ');
            const chosen = (map) => Object.entries(this.tour[map]).filter(([, n]) => n > 0).map(([id, n]) => `${n} × ${name(id)}`);
            return {
                group: [this.tour.group_name, s.types.map(([n, c]) => `${c} × ${n}`).join(', ')].filter(Boolean).join(' · '),
                stay: this.stays().length ? this.stays().map((s) => `${s.item.name}: ${s.guests} ${s.guests === 1 ? 'guest' : 'guests'}${this.perUnit(s.item) ? `, ${this.tour.units[s.item.id] || 0} ${this.unitLabel(s.item).toLowerCase().replace(/s$/, this.tour.units[s.item.id] === 1 ? '' : 's')}` : ''}`).join(' · ')
                    + (chosen('extras').length ? ` · ${chosen('extras').join(', ')}` : '') : 'No accommodation',
                meals: meals || 'No meals',
                guides: this.tour.guide_item_id ? `${this.guidesNeeded()} × ${name(this.tour.guide_item_id)}` : '',
                extras: chosen('items').join(', '),
            };
        },
        scheduleQuote() {
            clearTimeout(this.quoteTimer);
            this.quoteTimer = setTimeout(() => {
                // The estimate needs the guests' details, not their uploads yet.
                const incomplete = !this.tour.guests.length || this.tour.guests.some((g, i) => this.guestProblem(g, i, false));
                if (incomplete || !this.checkIn || !this.checkOut || this.tourProblem(false)) {
                    this.quoteState = 'idle'; this.quoteError = ''; return;
                }
                this.loadQuote();
            }, 450);
        },
        packageStays() { return Object.values(this.card()?.packages?.[this.areaId]?.stays || {}); },
        stayCode() { return this.card()?.packages?.[this.areaId]?.stays?.[this.nights()] || ''; },
        roomPrices() { return this.card()?.packages?.[this.areaId]?.prices?.[this.roomId]?.[this.stayCode()] || null; },
        priceRows() {
            const p = this.roomPrices() || {};
            const fmt = (v) => (v === undefined ? '—' : this.money(v));
            return [['SINGLE', 'Adult, single room'], ['TWIN', 'Adult, twin sharing'], ['KID', 'Child 7–12']]
                .filter(([occ]) => p.LOCAL?.[occ] !== undefined || p.INTL?.[occ] !== undefined)
                .map(([occ, label]) => ({ label, my: fmt(p.LOCAL?.[occ]), intl: fmt(p.INTL?.[occ]) }));
        },
        roomFrom(roomId) {
            const byStay = this.card()?.packages?.[this.areaId]?.prices?.[roomId];
            if (!byStay) return '';
            const all = Object.values(byStay).flatMap((m) => Object.values(m.LOCAL || {}));
            return all.length ? `From ${this.money(Math.min(...all))} per person (Malaysian)` : '';
        },
        groupSize() { return this.paxSingle + this.paxTwin + this.paxChild + this.paxInfant; },
        availableAddOns() { return this.rateMode() === 'package' ? (this.card()?.addOns?.[this.areaId] || []) : []; },
        addOnText(a) {
            const per = { way: 'per way', trip: 'per trip, whole group', day: 'per day, whole group' }[a.unit] || 'per guest';
            const rate = a.my === a.intl ? `${this.money(a.my)} ${per}` : `${this.money(a.my)} ${per} Malaysian · ${this.money(a.intl)} non-Malaysian`;
            const rules = [a.minPax && `min. ${a.minPax} guests`, a.maxPax && `max. ${a.maxPax} guests`, a.minDays && `stays of ${a.minDays}+ days`].filter(Boolean);
            return rules.length ? `${rate} · ${rules.join(', ')}` : rate;
        },
        addOnProblem(a) {
            const qty = parseInt(this.addons[a.id]) || 0;
            if (!qty) return '';
            const group = this.groupSize();
            const days = this.nights() + 1;
            if (['way', 'trip', 'day'].includes(a.unit)) {
                if (a.unit === 'day' && this.nights() && qty > days) return `${a.name}: no more than the ${days} days of your stay.`;
                if (a.unit === 'day' && a.minDays && qty < a.minDays) return `${a.name} is booked for at least ${a.minDays} days.`;
                if (a.maxPax && group > a.maxPax) return `${a.name} takes at most ${a.maxPax} guests; your group has ${group}.`;
                if (a.unit !== 'way' && a.minPax && group < a.minPax) return `${a.name} needs a group of at least ${a.minPax} guests.`;
            } else {
                if (qty > group) return `${a.name}: no more than the ${group} guests in your group.`;
                if (a.minPax && qty < a.minPax) return `${a.name} needs at least ${a.minPax} guests.`;
                if (a.maxPax && qty > a.maxPax) return `${a.name} takes at most ${a.maxPax} guests.`;
            }
            if (a.minDays && this.nights() && days < a.minDays) return `${a.name} is only available on stays of ${a.minDays} days or more.`;
            return '';
        },
        visitorRateText(categoryId) {
            const rows = (this.card()?.dayVisit?.[this.areaId] || []).filter((r) => r.category === categoryId);
            const c = this.rates.visitorCategories.find((x) => x.id === categoryId);
            const ages = c && c.min !== null ? (c.max !== null ? `Age ${c.min}–${c.max}` : `Age ${c.min}+`) : 'Any age';
            if (!rows.length) return ages;
            const r = rows[0];
            if (!r.my && !r.intl) return `${ages} · Free`;
            return `${ages} · ${this.money(r.my)} Malaysian · ${this.money(r.intl)} non-Malaysian`;
        },
        setCalendarMode() {
            if (!this.fp) return;
            const mode = this.isDayVisit() ? 'single' : 'range';
            if (this.fp.config.mode === mode) return;
            this.fp.set('mode', mode);
            if (mode === 'single' && this.checkIn) { this.checkOut = this.checkIn; this.fp.setDate(this.checkIn, false); }
            else { this.clearDates(); }
        },
        resourceKey() {
            if (this.type === 'package' && this.packageId) return `package_id=${this.packageId}`;
            if (this.type === 'accommodation_only' && this.accommodationId) return `accommodation_type_id=${this.accommodationId}`;
            return '';
        },

        // ---------- Calendar ----------
        async initCalendar() {
            let flatpickr;
            try { flatpickr = await window.loadFlatpickr(); } catch (e) { return; } // falls back to the date inputs

            const wide = window.matchMedia('(min-width: 768px)');
            this.fp = flatpickr(this.$refs.calendar, {
                inline: true,
                mode: this.isDayVisit() ? 'single' : 'range',
                minDate: 'today',
                maxDate: new Date().fp_incr(548), // ~18 months, same horizon as the availability endpoint
                showMonths: wide.matches ? 2 : 1,
                defaultDate: this.isDayVisit() ? [this.checkIn].filter(Boolean) : [this.checkIn, this.checkOut].filter(Boolean),
                locale: { firstDayOfWeek: 1 },
                monthSelectorType: 'static',
                onChange: (dates) => {
                    if (this.isDayVisit()) {
                        // A day visit starts and ends on the same day.
                        this.checkIn = this.checkOut = dates.length ? ymd(dates[0]) : '';
                    } else if (dates.length === 2 && (ymd(dates[0]) !== ymd(dates[1]) || this.type === 'customised')) {
                        this.checkIn = ymd(dates[0]);
                        this.checkOut = ymd(dates[1]);
                    } else {
                        this.checkIn = dates.length ? ymd(dates[0]) : '';
                        this.checkOut = '';
                    }
                    this.stepError = null;
                    this.checkAvailability();
                },
                onMonthChange: () => this.loadCalendarStatus(),
                onYearChange: () => this.loadCalendarStatus(),
                onDayCreate: (_d, _s, _fp, dayElem) => {
                    const status = this.dayStatus[ymd(dayElem.dateObj)];
                    if (!status) return;
                    dayElem.dataset.availability = status;
                    const text = { available: 'available', limited: 'limited availability', full: 'unavailable for your group', blocked: 'closed' }[status];
                    dayElem.setAttribute('aria-label', `${dayElem.getAttribute('aria-label')}, ${text}`);
                },
            });
            wide.addEventListener('change', (e) => { this.fp.set('showMonths', e.matches ? 2 : 1); this.loadCalendarStatus(); });
            this.calendarReady = true;
            if (this.checkIn) this.fp.jumpToDate(this.checkIn);
            this.loadCalendarStatus();
        },
        async loadCalendarStatus() {
            const key = this.resourceKey();
            if (!this.fp || !key) return;

            const months = this.fp.config.showMonths;
            const month = `${this.fp.currentYear}-${pad(this.fp.currentMonth + 1)}`;
            const cacheKey = `${key}|${this.adults}|${this.children}|${month}|${months}`;
            if (this.loadedMonths.has(cacheKey)) return;
            this.loadedMonths.add(cacheKey);

            this.calendarLoading = true;
            try {
                const params = new URLSearchParams({ month, months, num_adults: this.adults, num_children: this.children || 0 });
                const res = await fetch(`{{ route('booking.calendar') }}?${key}&${params}`, { headers: { Accept: 'application/json' } });
                if (!res.ok) throw new Error(res.status);
                const data = await res.json();
                if (key !== this.resourceKey()) return; // selection changed while loading
                Object.assign(this.dayStatus, data.days);
                this.fp.redraw();
            } catch (e) {
                this.loadedMonths.delete(cacheKey);
            } finally {
                this.calendarLoading = false;
            }
        },

        // ---------- Live availability for the chosen stay ----------
        checkAvailability() {
            clearTimeout(this.availabilityTimer);
            const key = this.resourceKey();
            if (!key || !this.checkIn || !this.checkOut || this.checkOut <= this.checkIn) {
                this.availability = 'idle';
                return;
            }
            this.availability = 'checking';
            const ticket = ++this.availabilityRequest;
            this.availabilityTimer = setTimeout(async () => {
                const params = new URLSearchParams({
                    check_in_date: this.checkIn, check_out_date: this.checkOut,
                    num_adults: this.adults, num_children: this.children || 0,
                });
                try {
                    const res = await fetch(`{{ route('booking.availability') }}?${key}&${params}`, { headers: { Accept: 'application/json' } });
                    const data = await res.json();
                    if (ticket !== this.availabilityRequest) return;
                    this.availability = data.available ? 'available' : 'unavailable';
                    this.availabilityMessage = data.message || '';
                } catch (e) {
                    if (ticket === this.availabilityRequest) this.availability = 'idle';
                }
            }, 350);
        },

        // ---------- Quote ----------
        async loadQuote() {
            // A customised tour is priced by its visitor category, so it needs no nationality.
            if ((!this.nationality && this.type !== 'customised') || !this.checkIn || !this.checkOut) { this.quoteState = 'error'; return; }
            this.quoteState = 'loading';
            this.quoteError = '';
            // The pricing fields of the form, without the booker's contact details.
            // Sent by POST: a customised tour's guest list stays out of the URL.
            const body = new FormData();
            const skip = ['contact_name', 'contact_email', 'contact_phone', 'special_requests'];
            for (const [k, v] of new FormData(this.$refs.form)) if (!skip.includes(k) && !(v instanceof File)) body.append(k, v);
            const ticket = ++this.quoteRequest;
            try {
                const res = await fetch(`{{ route('booking.quote') }}`, { method: 'POST', body, headers: { Accept: 'application/json' } });
                const data = await res.json();
                if (ticket !== this.quoteRequest) return;
                if (res.status === 422) { this.quoteError = Object.values(data.errors || {})[0]?.[0] || ''; throw new Error(422); }
                if (!res.ok) throw new Error(res.status);
                this.quote = data;
                this.quoteState = ['quote_request', 'to_confirm'].includes(data.method) ? 'none' : 'ready';
            } catch (e) {
                if (ticket === this.quoteRequest) this.quoteState = 'error';
            }
        },

        // ---------- Display helpers ----------
        nights() {
            if (!this.checkIn || !this.checkOut) return 0;
            return Math.round((parseYmd(this.checkOut) - parseYmd(this.checkIn)) / 86400000);
        },
        formatDate(s) {
            return s ? parseYmd(s).toLocaleDateString('en-MY', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' }) : '';
        },
        money(n) { return 'RM ' + Number(n).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
        experienceLabel() {
            if (this.pkg) {
                const room = this.room ? ` · ${this.room.name}` : '';
                return `${this.pkg.name} (${this.pkg.duration} ${this.pkg.duration === 1 ? 'day' : 'days'})${room}`;
            }
            if (this.acc) return `${this.acc.name} · ${this.typeLabels.accommodation_only}`;
            if ((this.type === 'day_trip' || this.type === 'customised') && this.area) return this.typeLabels[this.type];
            return '';
        },
        datesLabel() {
            if (!this.checkIn) return '';
            if (this.isDayVisit()) return this.formatDate(this.checkIn);
            const out = this.checkOut ? ` → ${this.formatDate(this.checkOut)}` : '';
            const n = this.nights();
            return `${this.formatDate(this.checkIn)}${out}${n ? ` (${n} ${n === 1 ? 'night' : 'nights'})` : ''}`;
        },
        guestsLabel() {
            const plural = (n, one, many) => `${n} ${n == 1 ? one : many}`;
            const mode = this.rateMode();
            if (mode === 'package') {
                return [
                    this.paxSingle && plural(this.paxSingle, 'adult single', 'adults single'),
                    this.paxTwin && plural(this.paxTwin, 'adult twin sharing', 'adults twin sharing'),
                    this.paxChild && plural(this.paxChild, 'child 7–12', 'children 7–12'),
                    this.paxInfant && plural(this.paxInfant, 'child 0–6', 'children 0–6'),
                ].filter(Boolean).join(', ') || '—';
            }
            if (mode === 'day_visit') {
                return this.rates.visitorCategories.filter((c) => this.visitors[c.id] > 0)
                    .map((c) => `${this.visitors[c.id]} × ${c.name}`).join(', ') || '—';
            }
            if (mode === 'customised') {
                const g = this.guestSummary();
                if (!g.total) return '—';
                return [plural(g.total, 'guest', 'guests'), `${g.adults + g.unknown} adults, ${g.children} children`, `${g.male} male, ${g.female} female`,
                    g.international ? `${g.international} international` : ''].filter(Boolean).join(' · ');
            }
            const a = `${this.adults} ${this.adults == 1 ? 'adult' : 'adults'}`;
            return this.children > 0 ? `${a}, ${this.children} ${this.children == 1 ? 'child' : 'children'}` : a;
        },
        reviewRows() {
            this.step; // re-read the form fields each time the review step is shown
            const f = (id) => this.$refs.form.querySelector(`[name="${id}"]`)?.value || '—';
            const rows = [
                { label: 'Destination', value: this.area ? `${this.area.name} (${this.area.code})` : '—', step: 1 },
                { label: 'Experience', value: this.experienceLabel() || '—', step: 2 },
                { label: 'Dates', value: this.datesLabel() || '—', step: 3 },
                { label: 'Guests', value: this.guestsLabel(), step: 3 },
                { label: 'Lead booker', value: f('contact_name'), step: 4 },
                { label: 'Contact', value: `${f('contact_email')} · ${f('contact_phone')}`, step: 4 },
                { label: 'Nationality', value: this.nationality || '—', step: 4 },
            ];
            const notes = f('special_requests');
            if (notes !== '—') rows.push({ label: 'Special requests', value: notes, step: 4 });
            if (this.rateMode() === 'customised') {
                const t = this.tourSummary();
                rows.splice(4, 0,
                    { label: 'Group', value: t.group || '—', step: 3 },
                    { label: 'Accommodation', value: t.stay, step: 3 },
                    { label: 'Meals', value: t.meals, step: 3 },
                    ...(t.guides ? [{ label: 'Guides', value: t.guides, step: 3 }] : []),
                    ...(t.extras ? [{ label: 'Also included', value: t.extras, step: 3 }] : []));
            }
            if (this.isDayVisit()) {
                rows.push({ label: 'Residence & contact', value: this.profileSummary('contact') || '—', step: 4 });
                rows.push({ label: 'About your visit', value: this.profileSummary('profile') || '—', step: 4 });
                const prefs = this.profileSummary('activity');
                if (prefs) rows.push({ label: 'Activity preferences', value: prefs, step: 4 });
            }
            return rows;
        },
        // "Label: answer · Label: answer" for the answered day-visit questions of a section.
        profileSummary(section) {
            const box = this.$refs.form.querySelector(`[data-profile-section="${section}"]`);
            if (!box) return '';
            return [...box.querySelectorAll('[data-profile-field]')].map((el) => {
                if (el.style.display === 'none') return ''; // x-show hidden, e.g. "Other purpose" unless Other
                const radio = el.querySelector('input[type=radio]:checked');
                const select = el.querySelector('select:not(:disabled)');
                const text = el.querySelector('input[type=text]:not(:disabled)');
                const value = radio ? radio.dataset.text
                    : select ? (select.value ? select.selectedOptions[0].text : '')
                    : (text?.value.trim() || '');
                return value ? `${el.dataset.label.replace(/\?$/, '')}: ${value}` : '';
            }).filter(Boolean).join(' · ');
        },
    };
}
</script>
@endpush

@endsection
