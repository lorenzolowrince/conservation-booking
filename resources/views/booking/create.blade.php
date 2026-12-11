@extends('layouts.app')

@section('title', 'Book a Conservation Experience — Yayasan Sabah')

@php
    // Prefill: old() input wins (after a failed submit), then the query string
    // (area pages and the homepage quick search link here with ?area=&check_in=…).
    $isDate = fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
    $bookingTypes = ['package', 'accommodation_only', 'day_trip'];
    $type = old('booking_type', request()->query('type', 'package'));

    $initial = [
        'areaId' => (string) old('conservation_area_id', $selectedArea?->id ?? ''),
        'type' => in_array($type, $bookingTypes, true) ? $type : 'package',
        'packageId' => (string) old('package_id', $selectedPackage?->id ?? ''),
        'accommodationId' => (string) old('accommodation_type_id', ''),
        'checkIn' => $isDate(old('check_in_date', request()->query('check_in'))),
        'checkOut' => $isDate(old('check_out_date', request()->query('check_out'))),
        'adults' => max(1, min(20, (int) old('num_adults', request()->query('adults', 1)))),
        'children' => max(0, min(20, (int) old('num_children', request()->query('children', 0)))),
    ];

    // Open on the first step that has a server-side error; otherwise skip
    // past whatever was already chosen on the way in.
    $stepFields = [
        1 => ['conservation_area_id'],
        2 => ['booking_type', 'package_id', 'accommodation_type_id'],
        3 => ['check_in_date', 'check_out_date', 'num_adults', 'num_children', 'availability'],
        4 => ['contact_name', 'contact_email', 'contact_phone', 'contact_nationality', 'special_requests'],
    ];
    $startStep = null;
    foreach ($stepFields as $n => $fields) {
        if ($errors->hasAny($fields)) { $startStep = $n; break; }
    }
    $startStep ??= $errors->any() ? 5 : ($initial['areaId'] ? ($initial['packageId'] ? 3 : 2) : 1);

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
    ]]);

    $steps = [1 => 'Area', 2 => 'Experience', 3 => 'Dates', 4 => 'Details', 5 => 'Review'];
    $typeLabels = ['package' => 'Package tour', 'accommodation_only' => 'Accommodation only', 'day_trip' => 'Day trip'];
    $nationalities = ['Malaysian', 'Singaporean', 'Australian', 'British', 'American', 'Japanese', 'Other'];
@endphp

@section('content')

{{-- Page header --}}
<div class="bg-forest-950 pt-28 pb-24 relative overflow-hidden">
    <div class="absolute inset-0 opacity-[0.07] pointer-events-none"
         style="background-image: radial-gradient(circle at 1px 1px, white 1px, transparent 0); background-size: 22px 22px;"></div>
    <div class="relative max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
        <nav aria-label="Breadcrumb" class="text-sm text-forest-300 mb-3">
            <a href="{{ route('home') }}" class="hover:text-white">Home</a>
            <span class="mx-1.5 text-forest-600">/</span>
            <span class="text-white/90">Book a visit</span>
        </nav>
        <h1 class="text-3xl md:text-4xl font-display font-bold text-white tracking-tight">Plan your conservation visit</h1>
        <p class="text-forest-200/80 mt-2 max-w-xl">Five short steps. Availability is checked live, and nothing is charged until our team confirms your booking.</p>
    </div>
</div>

<div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 -mt-14 pb-20 relative"
     x-data="bookingWizard(@js($initial), @js($catalog), {{ $startStep }})">

    <form action="{{ route('booking.store') }}" method="POST" novalidate x-ref="form"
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
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            @foreach([
                                'package' => ['icon' => 'cube', 'desc' => 'Guided programme with set inclusions'],
                                'accommodation_only' => ['icon' => 'home', 'desc' => 'Stay on site, plan your own days'],
                                'day_trip' => ['icon' => 'sun', 'desc' => 'Visit without a package; team confirms details'],
                            ] as $value => $meta)
                            <label class="choice-card">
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
                                            <span class="block text-lg font-bold text-gray-900">RM {{ number_format($pkg->price_per_person, 0) }}</span>
                                            <span class="block text-xs text-gray-500">per adult · Malaysian</span>
                                            @if($pkg->price_per_person_foreigner)
                                            <span class="block text-xs text-gray-500 mt-0.5">RM {{ number_format($pkg->price_per_person_foreigner, 0) }} non-Malaysian</span>
                                            @endif
                                        </span>
                                    </span>
                                </label>
                                @endforeach
                            @endforeach
                            <div x-show="areaId && !areaHas('packages')" x-cloak class="rounded-xl border border-dashed border-gray-300 p-5 text-center text-sm text-gray-500">
                                No packages are currently offered here. Try <button type="button" class="text-forest-700 font-medium underline" @click="type = 'accommodation_only'; onTypeChange()">accommodation only</button> or a day trip.
                            </div>
                        </div>
                        @error('package_id')<p class="form-error">{{ $message }}</p>@enderror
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
                        <p>Day-trip requests don't need a package. Choose your dates on the next step and our team will confirm the itinerary and price with you.</p>
                    </div>

                    <p class="form-error" x-show="stepError === 2" x-text="stepErrorText" x-cloak></p>
                </section>

                {{-- ---------- Step 3: Dates & guests ---------- --}}
                <section class="panel p-5 sm:p-7" x-show="step === 3" x-ref="step3" @if($startStep !== 3) data-pre-hidden @endif aria-labelledby="step3-title">
                    <h2 id="step3-title" tabindex="-1" class="text-xl font-display font-bold text-gray-900 outline-none">When are you visiting, and who's coming?</h2>
                    <p class="text-sm text-gray-500 mt-1 mb-6">Set your group size first, so the calendar shows availability for your party.</p>

                    {{-- Guests --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-7">
                        @foreach(['adults' => ['name' => 'num_adults', 'label' => 'Adults', 'hint' => 'Age 12 and above', 'min' => 1], 'children' => ['name' => 'num_children', 'label' => 'Children', 'hint' => 'Under 12', 'min' => 0]] as $key => $g)
                        <div class="flex items-center justify-between rounded-2xl border border-gray-200 px-4 py-3">
                            <div>
                                <label for="{{ $g['name'] }}" class="font-semibold text-gray-900 text-sm">{{ $g['label'] }}</label>
                                <div class="text-xs text-gray-500">{{ $g['hint'] }}</div>
                            </div>
                            <div class="flex items-center gap-2">
                                <button type="button" x-cloak @click="bump('{{ $key }}', -1)" :disabled="{{ $key }} <= {{ $g['min'] }}"
                                        class="w-9 h-9 rounded-full border border-gray-300 flex items-center justify-center text-gray-700 hover:border-forest-600 hover:text-forest-700 disabled:opacity-30 disabled:hover:border-gray-300"
                                        aria-label="Fewer {{ strtolower($g['label']) }}"><x-icon name="minus" class="w-4 h-4" /></button>
                                <input type="number" id="{{ $g['name'] }}" name="{{ $g['name'] }}" x-model.number="{{ $key }}" @change="onGuestsChange()"
                                       min="{{ $g['min'] }}" max="20" required inputmode="numeric"
                                       class="w-12 text-center font-semibold text-gray-900 border-0 bg-transparent p-0 focus:ring-0 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none"
                                       value="{{ $initial[$key] }}" @error($g['name']) aria-invalid="true" @enderror>
                                <button type="button" x-cloak @click="bump('{{ $key }}', 1)" :disabled="{{ $key }} >= 20"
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
                            <x-icon name="arrow-right" class="w-4 h-4 text-gray-400" />
                            <span class="font-medium" :class="checkOut ? 'text-gray-900' : 'text-gray-500'" x-text="checkOut ? formatDate(checkOut) : 'Select check-out'"></span>
                            <span class="badge bg-gray-100 text-gray-600" x-show="nights() > 0" x-text="`${nights()} ${nights() === 1 ? 'night' : 'nights'}`"></span>
                            <button type="button" class="text-xs text-gray-500 underline hover:text-gray-800 ml-auto" @click="clearDates()">Clear dates</button>
                        </div>
                        <p class="text-sm text-gray-500" x-show="!checkIn && calendarReady">Select your check-in date, then your check-out date.</p>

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
                                <div class="flex justify-between text-gray-600"><span>Subtotal</span><span x-text="money(quote.subtotal)"></span></div>
                                <div class="flex justify-between text-gray-600"><span>SST (6%)</span><span x-text="money(quote.tax)"></span></div>
                                <div class="flex justify-between pt-2 border-t border-gray-200 font-bold text-base text-gray-900"><span>Total</span><span class="text-forest-700" x-text="money(quote.total)"></span></div>
                            </div>
                        </template>
                        <p x-show="quoteState === 'none'" class="text-sm text-gray-600">Pricing for day trips is confirmed by our team after review.</p>
                        <p x-show="quoteState === 'error'" class="text-sm text-gray-600">We couldn't load an estimate right now. The final amount will be shown on your confirmation.</p>
                    </div>

                    <div class="mt-5 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                        <div class="font-semibold mb-1.5">Before you submit</div>
                        <ul class="space-y-1 text-amber-800 list-disc pl-5">
                            <li>Bookings are subject to availability and confirmation by our team.</li>
                            <li>Payment details will be provided upon booking confirmation.</li>
                            <li>Foreign visitors are subject to higher rates as indicated.</li>
                            <li>6% SST will be applied to the total amount.</li>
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
function bookingWizard(initial, catalog, startStep) {
    const pad = (n) => String(n).padStart(2, '0');
    const ymd = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
    const parseYmd = (s) => { const [y, m, d] = s.split('-').map(Number); return new Date(y, m - 1, d); };

    return {
        ...initial,
        catalog,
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

        submitting: false,

        get area() { return this.catalog[this.areaId] || null; },
        get pkg() { return this.type === 'package' && this.area ? (this.area.packages[this.packageId] || null) : null; },
        get acc() { return this.type === 'accommodation_only' && this.area ? (this.area.accommodations[this.accommodationId] || null) : null; },

        init() {
            this.$root.querySelectorAll('[data-pre-hidden]').forEach((el) => el.removeAttribute('data-pre-hidden'));
            // Drop a preselected package/room that doesn't belong to the chosen area.
            if (this.area && !this.area.packages[this.packageId]) this.packageId = '';
            if (this.area && !this.area.accommodations[this.accommodationId]) this.accommodationId = '';

            this.initCalendar();
            if (this.checkIn && this.checkOut) this.checkAvailability();
            if (this.step === 5) this.loadQuote();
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
            }
            if (n === 3) {
                if (!(this.adults >= 1 && this.adults <= 20) || !(this.children >= 0 && this.children <= 20)) return this.fail(3, 'Group size must be 1–20 adults and 0–20 children.');
                if (!this.checkIn || !this.checkOut) return this.fail(3, 'Please select both a check-in and a check-out date.');
                if (this.checkOut <= this.checkIn) return this.fail(3, 'Check-out must be after check-in.');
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
            this.stepError = null;
            this.onResourceChange();
        },
        onTypeChange() { this.stepError = null; this.onResourceChange(); },
        onResourceChange() {
            this.dayStatus = {};
            this.loadedMonths = new Set();
            this.fp && this.fp.redraw();
            this.loadCalendarStatus();
            this.checkAvailability();
        },
        onGuestsChange() {
            this.adults = Math.min(20, Math.max(1, parseInt(this.adults) || 1));
            this.children = Math.min(20, Math.max(0, parseInt(this.children) || 0));
            this.onResourceChange();
        },
        bump(key, delta) { this[key] = (parseInt(this[key]) || 0) + delta; this.onGuestsChange(); },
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
                mode: 'range',
                minDate: 'today',
                maxDate: new Date().fp_incr(548), // ~18 months, same horizon as the availability endpoint
                showMonths: wide.matches ? 2 : 1,
                defaultDate: [this.checkIn, this.checkOut].filter(Boolean),
                locale: { firstDayOfWeek: 1 },
                monthSelectorType: 'static',
                onChange: (dates) => {
                    if (dates.length === 2 && ymd(dates[0]) !== ymd(dates[1])) {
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
            const key = this.resourceKey();
            if (!key) { this.quoteState = 'none'; return; }
            if (!this.nationality || !this.checkIn || !this.checkOut) { this.quoteState = 'error'; return; }
            this.quoteState = 'loading';
            try {
                const params = new URLSearchParams({
                    contact_nationality: this.nationality, check_in_date: this.checkIn,
                    check_out_date: this.checkOut, num_adults: this.adults,
                });
                const res = await fetch(`{{ route('booking.quote') }}?${key}&${params}`, { headers: { Accept: 'application/json' } });
                if (!res.ok) throw new Error(res.status);
                this.quote = await res.json();
                this.quoteState = 'ready';
            } catch (e) {
                this.quoteState = 'error';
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
            if (this.pkg) return `${this.pkg.name} (${this.pkg.duration} ${this.pkg.duration === 1 ? 'day' : 'days'})`;
            if (this.acc) return `${this.acc.name} · ${this.typeLabels.accommodation_only}`;
            if (this.type === 'day_trip' && this.area) return this.typeLabels.day_trip;
            return '';
        },
        datesLabel() {
            if (!this.checkIn) return '';
            const out = this.checkOut ? ` → ${this.formatDate(this.checkOut)}` : '';
            const n = this.nights();
            return `${this.formatDate(this.checkIn)}${out}${n ? ` (${n} ${n === 1 ? 'night' : 'nights'})` : ''}`;
        },
        guestsLabel() {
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
            return rows;
        },
    };
}
</script>
@endpush

@endsection
