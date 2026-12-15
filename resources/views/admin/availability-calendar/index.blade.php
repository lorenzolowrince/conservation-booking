@extends('layouts.admin')

@section('title', 'Availability Calendar')
@section('page_title', 'Availability Calendar')

{{--
    Availability dashboard (docs/availability-calendar.md). Figures come from
    App\Services\AvailabilityMatrix; this view only presents them. Search,
    status and type filters run in the browser (Alpine) over rows already
    scoped to the signed-in person's areas.
--}}

@use('App\Services\AvailabilityMatrix')

@php
    $isPackage = $view === AvailabilityMatrix::PACKAGES;
    $unitWord = fn (int $n) => $isPackage ? ($n === 1 ? 'place' : 'places') : ($n === 1 ? 'room' : 'rooms');

    // Status colours (background, text) with an icon and a label, never colour alone.
    $styles = [
        'available' => ['bg' => '#DCFCE7', 'fg' => '#166534', 'icon' => 'check-circle'],
        'limited' => ['bg' => '#FEF3C7', 'fg' => '#92400E', 'icon' => 'exclamation'],
        'full' => ['bg' => '#FEE2E2', 'fg' => '#991B1B', 'icon' => 'x'],
        'blocked' => ['bg' => '#E5E7EB', 'fg' => '#4B5563', 'icon' => 'lock'],
        'unlimited' => ['bg' => '#EDE9FE', 'fg' => '#6D28D9', 'icon' => 'infinity'],
        'none' => ['bg' => '#F3F4F6', 'fg' => '#6B7280', 'icon' => 'minus'],
    ];
    // Rendered once and reused in every cell (hundreds of cells per page).
    $icons = collect($styles)->map(fn ($s) => Blade::render('<x-icon name="'.$s['icon'].'" class="w-3.5 h-3.5 shrink-0" />'))->all();

    // Occupancy bars: green under 75%, amber 75% to under 100%, red at 100%.
    $barColor = fn (?int $pct) => $pct === null ? '#9CA3AF' : ($pct >= 100 ? '#DC2626' : ($pct >= 75 ? '#D97706' : '#16A34A'));
    $barLabel = fn (?int $pct) => $pct === null ? 'No limit' : ($pct >= 100 ? 'Full' : ($pct >= 75 ? 'Busy' : 'Healthy'));

    $base = array_filter(['view' => $view, 'area_id' => $areaId, 'start' => $start->toDateString(), 'days' => $days], fn ($v) => $v !== null && $v !== '');
    $url = fn (array $over = []) => route('admin.availability-calendar', array_filter(array_merge($base, $over), fn ($v) => $v !== null && $v !== ''));
    $rangeLabel = $start->format('j F Y').' – '.$end->format('j F Y');
    $rows = $data['rows'] ?? [];
    $dates = $data['dates'] ?? collect();
    $summary = $data['summary'] ?? null;
    $insights = $data['insights'] ?? null;
    $focus = $data['focus'] ?? $today;
    $focusIndex = max(0, (int) $dates->search(fn ($d) => $d->isSameDay($focus)));
    $focusLabel = $focus->isSameDay($today) ? 'today' : 'on '.$focus->format('j M');
    $types = collect($rows)->pluck('type')->unique()->sort()->values();

    // Small JSON per row for the browser-side filters.
    $rowMeta = collect($rows)->map(fn ($r) => [
        'search' => mb_strtolower($r['name'].' '.$r['area'].' '.$r['area_name'].' '.$r['type']),
        'type' => $r['type'],
        'statuses' => $r['statuses'],
    ])->values();
@endphp

@section('content')
<div x-data="availabilityCalendar({ rows: @js($rowMeta), focus: {{ $focusIndex }} })"
     x-init="init()"
     @keydown.escape.window="closePop()"
     class="space-y-5">

    {{-- Loading overlay while the next page loads --}}
    <div x-show="loading" x-cloak class="fixed inset-0 z-[60] bg-white/60 backdrop-blur-[1px] flex items-center justify-center" role="status" aria-live="polite">
        <div class="flex items-center gap-3 bg-white border border-gray-200 shadow-lg rounded-xl px-5 py-4 text-sm text-gray-700">
            <svg class="w-5 h-5 animate-spin text-emerald-600" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-25"/><path d="M22 12a10 10 0 00-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
            Loading availability information...
        </div>
    </div>

    {{-- ============ Header: view switch, area, last updated ============ --}}
    <div class="flex flex-col lg:flex-row lg:items-center gap-3 justify-between">
        <div>
            <p class="text-sm text-gray-500">Rooms and package places that are free, booked or closed, day by day.</p>
            <p class="text-xs text-gray-400 mt-1 flex items-center gap-1">
                <x-icon name="clock" class="w-3.5 h-3.5" />
                Last updated {{ $updatedAt->format('j M Y, g:i a') }} (Malaysia time)
                <a href="{{ request()->fullUrl() }}" @click="go()" class="ml-1 text-emerald-700 hover:underline">Refresh</a>
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <div class="inline-flex rounded-lg bg-gray-100 p-1" role="tablist" aria-label="What to show">
                @foreach([AvailabilityMatrix::ACCOMMODATIONS => ['Accommodations', 'home'], AvailabilityMatrix::PACKAGES => ['Packages', 'leaf']] as $key => [$label, $icon])
                    <a href="{{ $url(['view' => $key]) }}" @click="go()" role="tab" aria-selected="{{ $view === $key ? 'true' : 'false' }}"
                       class="flex items-center gap-2 px-4 py-2 rounded-md text-sm font-medium transition {{ $view === $key ? 'bg-white text-emerald-800 shadow-sm' : 'text-gray-600 hover:text-gray-900' }}">
                        <x-icon :name="$icon" class="w-4 h-4" /> {{ $label }}
                    </a>
                @endforeach
            </div>
            <form method="GET" action="{{ route('admin.availability-calendar') }}" @submit="go()" class="w-full sm:w-64">
                <input type="hidden" name="view" value="{{ $view }}">
                <input type="hidden" name="start" value="{{ $start->toDateString() }}">
                <input type="hidden" name="days" value="{{ $days }}">
                <label for="area-filter" class="sr-only">Conservation area</label>
                <select id="area-filter" name="area_id" class="form-input min-h-10! py-1.5! text-sm!" onchange="this.form.requestSubmit()">
                    <option value="">{{ $areas->count() > 1 ? 'All My Assigned Areas' : 'My Area' }}</option>
                    @foreach($areas as $area)
                        <option value="{{ $area->id }}" @selected($areaId === $area->id)>{{ $area->name }}</option>
                    @endforeach
                </select>
            </form>
        </div>
    </div>

    @if($error)
        {{-- ============ Error state ============ --}}
        <div class="bg-white rounded-xl border border-red-200 p-10 text-center">
            <x-icon name="exclamation" class="w-10 h-10 mx-auto text-red-500" />
            <p class="mt-3 font-medium text-gray-900">Unable to load availability information. Please try again.</p>
            <a href="{{ request()->fullUrl() }}" @click="go()" class="btn-primary mt-4 inline-flex items-center gap-2"><x-icon name="refresh" class="w-4 h-4" /> Retry</a>
        </div>
    @else

    {{-- ============ Summary cards ============ --}}
    @php
        $s = $summary;
        $allOpen = $isPackage && $s['resources'] > 0 && $s['unlimited'] === $s['resources'];
        $mixed = $isPackage && $s['unlimited'] > 0 && ! $allOpen;
        $cards = $isPackage ? [
            ['Total Capacity', $allOpen ? 'No limit' : number_format($s['inventory']), $allOpen ? 'no package has a daily limit' : 'guest places a day', $mixed ? $s['unlimited'].' more with no limit' : null, 'users', null],
            ['Available Guest Capacity', $allOpen ? 'No limit' : number_format($s['available']), 'places free '.$focusLabel, $mixed ? 'plus packages with no limit' : null, 'check-circle', null],
            ['Booked Guests', number_format($s['used']), 'guests '.$focusLabel, null, 'users', null],
            ['Overall Occupancy', $s['period_occupancy'] === null ? '–' : $s['period_occupancy'].'%', 'over the '.$days.' days shown', null, 'chart', $s['period_occupancy']],
            ['Fully Booked Packages', $s['full_today'], 'packages '.$focusLabel, $s['full_cells'].' full package-days in view', 'x', null],
            ['Pending', $s['pending'], 'bookings awaiting confirmation', ($s['pending_used'] ?? 0).' '.Str::plural('guest', $s['pending_used'] ?? 0), 'clock', null],
        ] : [
            ['Total Room Inventory', number_format($s['inventory']), 'rooms in '.$s['resources'].' room '.($s['resources'] === 1 ? 'type' : 'types'), null, 'home', null],
            ['Available Rooms', number_format($s['available']), 'rooms free '.$focusLabel, $s['available_pct'] !== null ? $s['available_pct'].'% of open rooms' : null, 'check-circle', null],
            ['Occupied Rooms', number_format($s['used']), 'rooms taken '.$focusLabel, $s['used_pct'] !== null ? $s['used_pct'].'% of open rooms' : null, 'users', null],
            ['Overall Occupancy', $s['period_occupancy'] === null ? '–' : $s['period_occupancy'].'%', 'over the '.$days.' days shown', null, 'chart', $s['period_occupancy']],
            ['Fully Booked', $s['full_today'], 'room types '.$focusLabel, $s['full_cells'].' full nights in view', 'x', null],
            ['Pending Reservations', $s['pending'], 'awaiting confirmation', 'in the dates shown', 'clock', null],
            ['Blocked Inventory', $s['blocked_today'], 'room types closed '.$focusLabel, $s['blocked_cells'].' closed nights in view', 'lock', null],
        ];
    @endphp
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] gap-3">
        @foreach($cards as [$label, $value, $hint, $sub, $icon, $pct])
            <div class="bg-white rounded-xl border border-gray-200 p-3.5 flex flex-col">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-xs font-medium text-gray-500 leading-tight">{{ $label }}</p>
                    <x-icon :name="$icon" class="w-4 h-4 text-gray-400 shrink-0" />
                </div>
                <p class="mt-1.5 text-xl sm:text-2xl font-semibold text-gray-900 tabular-nums">{{ $value }}</p>
                <p class="mt-0.5 text-xs text-gray-500 leading-snug">{{ $hint }}</p>
                @if($sub)<p class="text-[11px] text-gray-400 leading-snug">{{ $sub }}</p>@endif
                @if($label === 'Overall Occupancy')
                    <div class="mt-auto pt-2">
                        <div class="h-1.5 rounded-full bg-gray-100 overflow-hidden" role="img" aria-label="Occupancy {{ $pct ?? 0 }}%">
                            <div class="h-full rounded-full" style="width: {{ min(100, $pct ?? 0) }}%; background: {{ $barColor($pct) }}"></div>
                        </div>
                        <p class="mt-1 text-[11px] font-medium" style="color: {{ $barColor($pct) }}">{{ $barLabel($pct) }}</p>
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    {{-- ============ Quick Availability Lookup ============ --}}
    <section id="lookup" class="bg-white rounded-xl border border-gray-200" x-data="{ openLookup: {{ $lookup ? 'true' : 'false' }} }">
        <button type="button" @click="openLookup = !openLookup" :aria-expanded="openLookup"
                class="w-full flex items-center justify-between gap-3 px-5 py-4 text-left">
            <span class="flex items-center gap-2 font-semibold text-gray-900"><x-icon name="search" class="w-5 h-5 text-emerald-700" /> Quick Availability Lookup</span>
            <span class="flex items-center gap-2 text-xs text-gray-500">
                <span class="hidden sm:inline">Check a whole stay, the same way a booking is checked</span>
                <x-icon name="chevron-down" class="w-4 h-4 transition" x-bind:class="openLookup && 'rotate-180'" />
            </span>
        </button>
        <div x-show="openLookup" x-cloak class="border-t border-gray-100 px-5 py-4 space-y-4">
            <form method="GET" action="{{ route('admin.availability-calendar') }}#lookup" @submit="go()" class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-[1.4fr_1fr_1fr_0.6fr_1fr_1fr_auto] gap-3 items-end">
                <input type="hidden" name="lookup" value="1">
                <input type="hidden" name="start" value="{{ $start->toDateString() }}">
                <input type="hidden" name="days" value="{{ $days }}">
                <div class="col-span-2 md:col-span-1">
                    <label for="lk-area" class="form-label text-xs">Conservation area</label>
                    <select id="lk-area" name="area_id" class="form-input min-h-10! py-1.5! text-sm!">
                        <option value="">{{ $areas->count() > 1 ? 'All My Assigned Areas' : 'My Area' }}</option>
                        @foreach($areas as $area)
                            <option value="{{ $area->id }}" @selected($areaId === $area->id)>{{ $area->short_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="lk-in" class="form-label text-xs">Check-in</label>
                    <input id="lk-in" type="date" name="check_in" min="{{ $today->toDateString() }}" required
                           value="{{ ($lookup['check_in'] ?? null)?->toDateString() ?? $focus->toDateString() }}" class="form-input min-h-10! py-1.5! text-sm!">
                </div>
                <div>
                    <label for="lk-out" class="form-label text-xs">Check-out</label>
                    <input id="lk-out" type="date" name="check_out" min="{{ $today->copy()->addDay()->toDateString() }}" required
                           value="{{ ($lookup['check_out'] ?? null)?->toDateString() ?? $focus->copy()->addDay()->toDateString() }}" class="form-input min-h-10! py-1.5! text-sm!">
                </div>
                <div>
                    <label for="lk-guests" class="form-label text-xs">Guests</label>
                    <input id="lk-guests" type="number" name="guests" min="1" max="200" required value="{{ $lookup['guests'] ?? 2 }}" class="form-input min-h-10! py-1.5! text-sm!">
                </div>
                <div>
                    <label for="lk-view" class="form-label text-xs">Looking for</label>
                    <select id="lk-view" name="view" class="form-input min-h-10! py-1.5! text-sm!">
                        <option value="accommodations" @selected(! $isPackage)>Accommodation</option>
                        <option value="packages" @selected($isPackage)>Package</option>
                    </select>
                </div>
                <div>
                    <label for="lk-q" class="form-label text-xs">Name or type (optional)</label>
                    <input id="lk-q" type="text" name="q" value="{{ $lookup['q'] ?? '' }}" placeholder="e.g. Chalet" class="form-input min-h-10! py-1.5! text-sm!">
                </div>
                <button type="submit" class="col-span-2 md:col-span-1 btn-primary py-2 text-sm whitespace-nowrap inline-flex items-center justify-center gap-2"><x-icon name="search" class="w-4 h-4" /> Check availability</button>
            </form>

            @if($lookup)
                @if($lookup['errors'])
                    <div class="rounded-lg bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-800" role="alert">
                        @foreach($lookup['errors'] as $message)<p>{{ $message }}</p>@endforeach
                    </div>
                @else
                    @php
                        $nights = $lookup['check_in']->diffInDays($lookup['check_out']);
                        $found = collect($lookup['results'])->where('available', true)->count();
                    @endphp
                    <p class="text-sm text-gray-600">
                        {{ $lookup['check_in']->format('D j M Y') }} to {{ $lookup['check_out']->format('D j M Y') }}
                        ({{ $nights }} {{ Str::plural('night', $nights) }}) for {{ $lookup['guests'] }} {{ Str::plural('guest', $lookup['guests']) }}:
                        <strong class="text-gray-900">{{ $found }} of {{ count($lookup['results']) }}</strong> {{ $isPackage ? 'packages' : 'accommodations' }} can take this booking.
                    </p>
                    @if($found === 0)
                        <div class="rounded-lg bg-amber-50 border border-amber-200 px-4 py-3 text-sm text-amber-900" role="status">
                            No suitable {{ $isPackage ? 'package' : 'accommodation' }} is available for the selected dates. Please try alternative dates or another conservation area.
                        </div>
                    @endif
                    @if($lookup['results'])
                        <div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-3">
                            @foreach($lookup['results'] as $r)
                                @php $st = $styles[$r['available'] ? 'available' : (in_array($r['status'], ['blocked', 'none'], true) ? $r['status'] : 'full')]; $stKey = $r['available'] ? 'available' : (in_array($r['status'], ['blocked', 'none'], true) ? $r['status'] : 'full'); @endphp
                                <div class="rounded-xl border p-4 flex flex-col gap-3 {{ $r['available'] ? 'border-gray-200' : 'border-gray-200 bg-gray-50/70' }}">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <p class="font-semibold text-gray-900 leading-snug">{{ $r['name'] }}</p>
                                            <p class="text-xs text-gray-500">{{ $r['area'] }}</p>
                                        </div>
                                        <span class="shrink-0 inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium" style="background: {{ $st['bg'] }}; color: {{ $st['fg'] }}">
                                            {!! $icons[$stKey] !!} {{ $r['available'] ? 'Can book' : ['blocked' => 'Closed', 'none' => 'Not set up', 'full' => 'Not enough'][$stKey] }}
                                        </span>
                                    </div>
                                    <dl class="grid grid-cols-3 gap-2 text-center">
                                        <div class="rounded-lg bg-gray-50 py-2">
                                            <dt class="text-[11px] text-gray-500">Available</dt>
                                            <dd class="font-semibold text-gray-900 tabular-nums">{{ $r['remaining'] ?? '∞' }}</dd>
                                        </div>
                                        <div class="rounded-lg bg-gray-50 py-2">
                                            <dt class="text-[11px] text-gray-500">Total</dt>
                                            <dd class="font-semibold text-gray-900 tabular-nums">{{ $r['total'] ?? 'No limit' }}</dd>
                                        </div>
                                        <div class="rounded-lg bg-gray-50 py-2">
                                            <dt class="text-[11px] text-gray-500">Occupancy</dt>
                                            <dd class="font-semibold tabular-nums" style="color: {{ $barColor($r['occupancy']) }}">{{ $r['occupancy'] === null ? '–' : $r['occupancy'].'%' }}</dd>
                                        </div>
                                    </dl>
                                    <p class="text-xs text-gray-600 leading-snug">
                                        @if($r['status'] === 'blocked')
                                            Closed on at least one night of this stay.
                                        @elseif(! $isPackage && $r['needed'])
                                            Needs {{ $r['needed'] }} {{ Str::plural('room', $r['needed']) }} for {{ $lookup['guests'] }} {{ Str::plural('guest', $lookup['guests']) }}; {{ $r['remaining'] ?? 0 }} free on the busiest night.
                                        @elseif($isPackage && $r['total'] !== null)
                                            Needs {{ $r['needed'] }} {{ Str::plural('place', $r['needed']) }}; {{ $r['remaining'] }} free on the busiest night.
                                        @else
                                            {{ $r['message'] }}
                                        @endif
                                    </p>
                                    <div class="mt-auto flex flex-wrap gap-2">
                                        <a href="{{ $url(['view' => $view, 'start' => $lookup['check_in']->toDateString(), 'search' => $r['name']]) }}#matrix" @click="go()" class="btn-secondary py-1.5 px-3 text-xs">View Details</a>
                                        @if($r['available'] && $r['create_url'])
                                            <a href="{{ $r['create_url'] }}" class="btn-primary py-1.5 px-3 text-xs inline-flex items-center gap-1"><x-icon name="plus" class="w-3.5 h-3.5" /> Create reservation</a>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                @endif
            @endif
        </div>
    </section>

    {{-- ============ Toolbar: date navigation and filters ============ --}}
    <section class="bg-white rounded-xl border border-gray-200" id="matrix">
        <div class="flex flex-col xl:flex-row xl:items-center gap-3 justify-between px-4 py-3 border-b border-gray-100">
            <div class="flex flex-wrap items-center gap-2">
                <div class="inline-flex rounded-lg border border-gray-200 overflow-hidden">
                    <a href="{{ $url(['start' => $start->copy()->subDays($days)->toDateString()]) }}" @click="go()" class="px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 inline-flex items-center gap-1" title="Previous {{ $days }} days">
                        <x-icon name="arrow-left" class="w-4 h-4" /><span class="hidden sm:inline">Previous</span>
                    </a>
                    <a href="{{ $url(['start' => $today->toDateString()]) }}" @click="go()" class="px-3 py-2 text-sm font-medium border-x border-gray-200 {{ $start->isSameDay($today) ? 'bg-emerald-50 text-emerald-800' : 'text-gray-700 hover:bg-gray-50' }}">Today</a>
                    <a href="{{ $url(['start' => $start->copy()->addDays($days)->toDateString()]) }}" @click="go()" class="px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 inline-flex items-center gap-1" title="Next {{ $days }} days">
                        <span class="hidden sm:inline">Next</span><x-icon name="arrow-right" class="w-4 h-4" />
                    </a>
                </div>
                <h2 class="text-sm sm:text-base font-semibold text-gray-900 px-1" aria-live="polite">{{ $rangeLabel }}</h2>
            </div>
            <form method="GET" action="{{ route('admin.availability-calendar') }}" @submit="go()" class="flex flex-wrap items-center gap-2">
                <input type="hidden" name="view" value="{{ $view }}">
                @if($areaId)<input type="hidden" name="area_id" value="{{ $areaId }}">@endif
                <label for="jump" class="text-xs text-gray-500">Go to</label>
                <input id="jump" type="date" name="start" value="{{ $start->toDateString() }}" class="form-input min-h-10! py-1.5! text-sm! w-auto!" onchange="this.form.requestSubmit()">
                <label for="period" class="sr-only">Days shown</label>
                <select id="period" name="days" class="form-input min-h-10! py-1.5! text-sm! w-auto!" onchange="this.form.requestSubmit()">
                    @foreach(\App\Http\Controllers\Admin\AvailabilityCalendarController::PERIODS as $p)
                        <option value="{{ $p }}" @selected($days === $p)>{{ $p }} days</option>
                    @endforeach
                </select>
            </form>
        </div>

        {{-- Filters (collapsible on small screens) --}}
        <div class="px-4 py-3 border-b border-gray-100" x-data="{ showFilters: window.innerWidth >= 768 }">
            <button type="button" class="md:hidden flex items-center gap-2 text-sm font-medium text-gray-700" @click="showFilters = !showFilters" :aria-expanded="showFilters">
                <x-icon name="filter" class="w-4 h-4" /> Filters
                <span x-show="activeFilters() > 0" x-text="activeFilters()" class="rounded-full bg-emerald-600 text-white text-[11px] px-1.5"></span>
                <x-icon name="chevron-down" class="w-4 h-4 transition" x-bind:class="showFilters && 'rotate-180'" />
            </button>
            <div x-show="showFilters" x-cloak class="mt-3 md:mt-0 flex flex-col md:flex-row md:flex-wrap md:items-center gap-2">
                <div class="relative md:w-64">
                    <x-icon name="search" class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2" />
                    <label for="f-search" class="sr-only">Search</label>
                    <input id="f-search" type="search" x-model.debounce.150ms="search" placeholder="Search {{ $isPackage ? 'packages' : 'accommodations' }} or areas" class="form-input min-h-10! py-1.5! pl-9! text-sm!">
                </div>
                <label for="f-type" class="sr-only">Type</label>
                <select id="f-type" x-model="type" class="form-input min-h-10! py-1.5! text-sm! md:w-auto!">
                    <option value="">All types</option>
                    @foreach($types as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach
                </select>
                <label for="f-status" class="sr-only">Status</label>
                <select id="f-status" x-model="status" class="form-input min-h-10! py-1.5! text-sm! md:w-auto!">
                    <option value="">Any status</option>
                    @foreach(AvailabilityMatrix::STATUSES as $key => [$label])
                        @continue(! $isPackage && $key === 'unlimited')
                        <option value="{{ $key }}">Has {{ strtolower($label) }} dates</option>
                    @endforeach
                </select>
                <div class="flex flex-wrap gap-1.5" role="group" aria-label="Quick filters">
                    @foreach(['available' => 'Available only', 'full' => 'Full only', 'blocked' => 'Blocked only'] as $key => $label)
                        <button type="button" @click="status = status === '{{ $key }}' ? '' : '{{ $key }}'" :aria-pressed="status === '{{ $key }}'"
                                class="rounded-full border px-3 py-1.5 text-xs font-medium transition"
                                :class="status === '{{ $key }}' ? 'border-transparent' : 'border-gray-200 text-gray-600 hover:bg-gray-50'"
                                :style="status === '{{ $key }}' ? 'background: {{ $styles[$key]['bg'] }}; color: {{ $styles[$key]['fg'] }}' : ''">{{ $label }}</button>
                    @endforeach
                </div>
                <button type="button" x-show="activeFilters() > 0" x-cloak @click="clearFilters()" class="text-xs font-medium text-emerald-700 hover:underline md:ml-auto">Clear Filters</button>
            </div>
        </div>

        {{-- Legend --}}
        <div class="px-4 py-3 border-b border-gray-100 flex flex-col lg:flex-row lg:items-center gap-2 lg:gap-4 justify-between">
            <ul class="flex flex-wrap gap-x-3 gap-y-2" aria-label="Legend">
                @foreach(AvailabilityMatrix::STATUSES as $key => [$label, $meaning])
                    @continue(! $isPackage && $key === 'unlimited')
                    <li class="inline-flex items-center gap-1.5 rounded-md px-2 py-1 text-xs font-medium" style="background: {{ $styles[$key]['bg'] }}; color: {{ $styles[$key]['fg'] }}" title="{{ $meaning }}">
                        {!! $icons[$key] !!} {{ $label }}
                    </li>
                @endforeach
                <li class="inline-flex items-center gap-1.5 rounded-md px-2 py-1 text-xs font-medium bg-emerald-50 text-emerald-800 border border-emerald-500">Today</li>
            </ul>
            <p class="text-xs text-gray-500 lg:max-w-md lg:text-right">Availability is calculated based on confirmed and pending reservations, inventory restrictions and booking dates.</p>
        </div>

        @if(! $rows)
            {{-- ============ Empty state ============ --}}
            <div class="p-10 text-center">
                <x-icon name="calendar" class="w-10 h-10 mx-auto text-gray-300" />
                <p class="mt-3 font-medium text-gray-900">No accommodation or package availability records found.</p>
                <p class="text-sm text-gray-500 mt-1">There are no active {{ $isPackage ? 'packages' : 'accommodations' }} in {{ $areaId ? 'this area' : 'your areas' }}.</p>
                <a href="{{ route('admin.availability-calendar', ['view' => $view]) }}" @click="go()" class="btn-secondary mt-4 inline-flex">Clear Filters</a>
            </div>
        @else
            {{-- Nothing matches the browser-side filters --}}
            <div x-show="visibleCount() === 0" x-cloak class="p-10 text-center">
                <x-icon name="search" class="w-10 h-10 mx-auto text-gray-300" />
                <p class="mt-3 font-medium text-gray-900">No accommodation or package availability records found.</p>
                <p class="text-sm text-gray-500 mt-1">Nothing matches these filters.</p>
                <button type="button" @click="clearFilters()" class="btn-secondary mt-4">Clear Filters</button>
            </div>

            {{-- ============ Desktop and tablet: the matrix ============ --}}
            <div x-show="visibleCount() > 0" class="hidden md:block">
                <div class="overflow-auto max-h-[72vh] overscroll-contain" @scroll.passive="closePop()" x-ref="scroller">
                    <table class="border-separate border-spacing-0 text-xs w-max min-w-full">
                        <thead>
                            <tr>
                                <th scope="col" class="sticky top-0 left-0 z-30 bg-gray-50 border-b border-r border-gray-200 px-4 py-2 text-left font-semibold text-gray-600 w-60 min-w-60">
                                    {{ $isPackage ? 'Package' : 'Accommodation' }}
                                    <span class="block font-normal text-[11px] text-gray-400">Area · type · {{ $isPackage ? 'places a day' : 'rooms' }}</span>
                                </th>
                                @foreach($dates as $date)
                                    @php $isToday = $date->isSameDay($today); $weekend = $date->isWeekend(); @endphp
                                    <th scope="col" class="sticky top-0 z-20 border-b border-gray-200 px-1 py-2 text-center font-medium min-w-[5.75rem] {{ $isToday ? 'bg-emerald-50 text-emerald-900 border-x-2 border-x-emerald-500 border-t-2 border-t-emerald-500' : ($weekend ? 'bg-gray-100 text-gray-600' : 'bg-gray-50 text-gray-600') }}"
                                        @if($isToday) aria-current="date" @endif>
                                        @if($isToday)<span class="block text-[10px] font-bold tracking-wider text-emerald-700">TODAY</span>@endif
                                        <span class="block text-[11px] uppercase">{{ $date->format('D') }}</span>
                                        <span class="block text-sm font-semibold {{ $isToday ? '' : 'text-gray-900' }}">{{ $date->format('j') }}</span>
                                        <span class="block text-[11px]">{{ $date->format('M') }}</span>
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rows as $i => $row)
                                @php
                                    $rowJson = ['name' => $row['name'], 'area' => $row['area_name'], 'type' => $row['type'], 'url' => $row['bookings_url'], 'package' => $isPackage];
                                @endphp
                                <tr x-show="show({{ $i }})" data-row="{{ json_encode($rowJson) }}" class="group">
                                    <th scope="row" class="sticky left-0 z-10 bg-white group-hover:bg-gray-50 border-b border-r border-gray-200 px-4 py-2 text-left font-normal align-top w-60 min-w-60">
                                        <span class="inline-block rounded bg-gray-100 px-1.5 py-0.5 text-[10px] font-semibold text-gray-600" title="{{ $row['area_name'] }}">{{ $row['area'] }}</span>
                                        <span class="block mt-1 text-[13px] font-semibold text-gray-900 leading-snug">{{ $row['name'] }}</span>
                                        <span class="block text-[11px] text-gray-500">
                                            {{ $row['type'] }} ·
                                            @if($row['unlimited']) no limit @else {{ (int) $row['total'] }} {{ $unitWord((int) $row['total']) }} @endif
                                        </span>
                                        @if($row['occupancy'] !== null)
                                            <span class="mt-1.5 flex items-center gap-2" title="{{ $row['occupancy'] }}% of open capacity booked over these {{ $days }} days">
                                                <span class="h-1 flex-1 rounded-full bg-gray-100 overflow-hidden"><span class="block h-full rounded-full" style="width: {{ min(100, $row['occupancy']) }}%; background: {{ $barColor($row['occupancy']) }}"></span></span>
                                                <span class="text-[10px] tabular-nums text-gray-500">{{ $row['occupancy'] }}%</span>
                                            </span>
                                        @endif
                                    </th>
                                    @foreach($row['cells'] as $j => $cell)
                                        @include('admin.availability-calendar._cell', ['compact' => false])
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- ============ Mobile: one card per resource, one day at a time ============ --}}
            <div x-show="visibleCount() > 0" class="md:hidden">
                <div class="flex gap-1.5 overflow-x-auto px-4 py-3 border-b border-gray-100" role="tablist" aria-label="Day">
                    @foreach($dates as $j => $date)
                        @php $isToday = $date->isSameDay($today); @endphp
                        <button type="button" role="tab" @click="day = {{ $j }}" :aria-selected="day === {{ $j }}"
                                class="shrink-0 w-12 rounded-lg border py-1.5 text-center transition {{ $isToday ? 'border-emerald-500' : 'border-gray-200' }}"
                                :class="day === {{ $j }} ? 'bg-emerald-700 text-white border-emerald-700' : 'bg-white text-gray-700'">
                            <span class="block text-[10px] uppercase">{{ $isToday ? 'Today' : $date->format('D') }}</span>
                            <span class="block text-sm font-semibold">{{ $date->format('j') }}</span>
                            <span class="block text-[10px]">{{ $date->format('M') }}</span>
                        </button>
                    @endforeach
                </div>
                <ul class="divide-y divide-gray-100">
                    @foreach($rows as $i => $row)
                        @php $rowJson = ['name' => $row['name'], 'area' => $row['area_name'], 'type' => $row['type'], 'url' => $row['bookings_url'], 'package' => $isPackage]; @endphp
                        <li x-show="show({{ $i }})" data-row="{{ json_encode($rowJson) }}" class="px-4 py-3">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <span class="inline-block rounded bg-gray-100 px-1.5 py-0.5 text-[10px] font-semibold text-gray-600">{{ $row['area'] }}</span>
                                    <p class="mt-1 font-semibold text-gray-900 leading-snug">{{ $row['name'] }}</p>
                                    <p class="text-xs text-gray-500">{{ $row['type'] }} · @if($row['unlimited']) no limit @else {{ (int) $row['total'] }} {{ $unitWord((int) $row['total']) }} @endif</p>
                                </div>
                            </div>
                            @foreach($row['cells'] as $j => $cell)
                                <div x-show="day === {{ $j }}" class="mt-2">
                                    @include('admin.availability-calendar._cell', ['compact' => true])
                                </div>
                            @endforeach
                            {{-- The whole period at a glance; tap a day to see it. --}}
                            <div class="mt-2 flex gap-0.5" aria-hidden="true">
                                @foreach($row['cells'] as $j => $cell)
                                    <button type="button" tabindex="-1" @click="day = {{ $j }}" class="h-2 flex-1 rounded-sm" :class="day === {{ $j }} && 'ring-2 ring-offset-1 ring-gray-700'"
                                            style="background: {{ $styles[$cell['status']]['fg'] }}; opacity: .55" title="{{ $cell['date']->format('j M') }}: {{ AvailabilityMatrix::STATUSES[$cell['status']][0] }}"></button>
                                @endforeach
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </section>

    {{-- ============ Management overview ============ --}}
    @if($rows && $insights)
        @php
            $ins = $insights;
            $trendMax = 100;
        @endphp
        <section class="bg-white rounded-xl border border-gray-200" x-data="{ openOverview: localStorage.getItem('availabilityOverview') !== 'closed' }"
                 x-init="$watch('openOverview', v => localStorage.setItem('availabilityOverview', v ? 'open' : 'closed'))">
            <button type="button" @click="openOverview = !openOverview" :aria-expanded="openOverview" class="w-full flex items-center justify-between gap-3 px-5 py-4 text-left">
                <span class="flex items-center gap-2 font-semibold text-gray-900"><x-icon name="chart" class="w-5 h-5 text-emerald-700" /> Management Overview</span>
                <span class="flex items-center gap-2 text-xs text-gray-500">{{ $rangeLabel }} <x-icon name="chevron-down" class="w-4 h-4 transition" x-bind:class="openOverview && 'rotate-180'" /></span>
            </button>
            <div x-show="openOverview" x-cloak class="border-t border-gray-100 p-5 grid lg:grid-cols-2 gap-6">

                {{-- Occupancy by area --}}
                <div>
                    <h3 class="text-sm font-semibold text-gray-900">Occupancy by area</h3>
                    <p class="text-xs text-gray-500 mb-3">Share of open {{ $isPackage ? 'places' : 'rooms' }} booked over the period.</p>
                    @forelse($ins['areas'] as $a)
                        <div class="flex items-center gap-3 py-1.5" title="{{ $a['area'] }}: {{ $a['occupancy'] }}% booked ({{ $a['count'] }} {{ $isPackage ? Str::plural('package', $a['count']) : Str::plural('room type', $a['count']) }})">
                            <span class="w-20 shrink-0 text-xs font-medium text-gray-700 truncate">{{ $a['area'] }}</span>
                            <span class="flex-1 h-3 rounded bg-gray-100 overflow-hidden"><span class="block h-full rounded-r" style="width: {{ $a['occupancy'] > 0 ? max(1, min(100, $a['occupancy'])) : 0 }}%; background: #047857"></span></span>
                            <span class="w-10 text-right text-xs tabular-nums text-gray-700">{{ $a['occupancy'] }}%</span>
                        </div>
                    @empty
                        <p class="text-sm text-gray-500">No limited capacity in this period.</p>
                    @endforelse
                </div>

                {{-- Daily occupancy trend --}}
                <div>
                    <h3 class="text-sm font-semibold text-gray-900">Daily occupancy</h3>
                    <p class="text-xs text-gray-500 mb-3">All shown {{ $isPackage ? 'packages' : 'accommodations' }}, per day. Dashed line: 75% (busy).</p>
                    @if(collect($ins['trend'])->whereNotNull('occupancy')->isEmpty())
                        <p class="text-sm text-gray-500">No limited capacity in this period.</p>
                    @else
                    <div class="relative h-36 flex items-end gap-1 border-b border-gray-200">
                        <div class="absolute inset-x-0 border-t border-dashed border-amber-500/70 pointer-events-none" style="bottom: 75%"></div>
                        @foreach($ins['trend'] as $t)
                            @php $isToday = $t['date']->isSameDay($today); @endphp
                            <div class="flex-1 h-full flex flex-col justify-end items-center group/bar relative" title="{{ $t['date']->format('D j M') }}: {{ $t['occupancy'] === null ? 'no limited capacity' : $t['occupancy'].'% booked' }}">
                                <span class="opacity-0 group-hover/bar:opacity-100 absolute -top-5 text-[10px] tabular-nums text-gray-700 bg-white px-1 rounded shadow-sm">{{ $t['occupancy'] ?? '–' }}%</span>
                                <div class="w-full max-w-6 rounded-t" style="height: {{ max($t['occupancy'] ? 2 : 0, min(100, $t['occupancy'] ?? 0)) }}%; background: {{ $isToday ? '#065F46' : '#10B981' }}"></div>
                            </div>
                        @endforeach
                    </div>
                    <div class="flex gap-1 mt-1">
                        @foreach($ins['trend'] as $k => $t)
                            <span class="flex-1 text-center text-[10px] text-gray-500 {{ $t['date']->isSameDay($today) ? 'font-bold text-emerald-800' : '' }}">{{ ($k % max(1, intdiv(count($ins['trend']), 7)) === 0 || $t['date']->isSameDay($today)) ? $t['date']->format('j') : '' }}</span>
                        @endforeach
                    </div>
                    @php $peak = collect($ins['trend'])->whereNotNull('occupancy')->sortByDesc('occupancy')->first(); @endphp
                    @if($peak)
                        <p class="mt-2 text-xs text-gray-600">Busiest day: <strong>{{ $peak['date']->format('D j M') }}</strong> at {{ $peak['occupancy'] }}%.</p>
                    @endif
                    @endif
                </div>

                {{-- High demand --}}
                <div>
                    <h3 class="text-sm font-semibold text-gray-900">High-demand {{ $isPackage ? 'packages' : 'room types' }}</h3>
                    <p class="text-xs text-gray-500 mb-3">Most booked over the period.</p>
                    @forelse($ins['high_demand'] as $r)
                        <div class="flex items-center gap-3 py-1.5" title="{{ $r['name'] }} ({{ $r['area'] }}): {{ $r['occupancy'] }}% booked">
                            <span class="w-40 shrink-0 text-xs text-gray-700 truncate"><span class="font-medium">{{ $r['name'] }}</span> <span class="text-gray-400">{{ $r['area'] }}</span></span>
                            <span class="flex-1 h-3 rounded bg-gray-100 overflow-hidden"><span class="block h-full rounded-r" style="width: {{ $r['occupancy'] > 0 ? max(1, min(100, $r['occupancy'])) : 0 }}%; background: #047857"></span></span>
                            <span class="w-10 text-right text-xs tabular-nums text-gray-700">{{ $r['occupancy'] }}%</span>
                        </div>
                    @empty
                        <p class="text-sm text-gray-500">No bookings in this period yet.</p>
                    @endforelse
                </div>

                {{-- Alerts --}}
                <div class="space-y-4">
                    <div>
                        <h3 class="text-sm font-semibold text-gray-900 flex items-center gap-1.5" style="color: #92400E">{!! $icons['limited'] !!} Low availability</h3>
                        @forelse(array_slice($ins['low'], 0, 6) as $r)
                            <p class="text-xs text-gray-700 mt-1.5"><span class="font-medium">{{ $r['name'] }}</span> <span class="text-gray-400">{{ $r['area'] }}</span>:
                                {{ collect($r['dates_hit'])->take(6)->map->format('j M')->join(', ') }}{{ count($r['dates_hit']) > 6 ? ' and '.(count($r['dates_hit']) - 6).' more' : '' }}</p>
                        @empty
                            <p class="text-xs text-gray-500 mt-1.5">Nothing is running low in this period.</p>
                        @endforelse
                    </div>
                    <div>
                        <h3 class="text-sm font-semibold flex items-center gap-1.5" style="color: #991B1B">{!! $icons['full'] !!} Fully booked dates</h3>
                        @forelse(array_slice($ins['full'], 0, 6) as $r)
                            <p class="text-xs text-gray-700 mt-1.5"><span class="font-medium">{{ $r['name'] }}</span> <span class="text-gray-400">{{ $r['area'] }}</span>:
                                {{ collect($r['dates_hit'])->take(6)->map->format('j M')->join(', ') }}{{ count($r['dates_hit']) > 6 ? ' and '.(count($r['dates_hit']) - 6).' more' : '' }}</p>
                        @empty
                            <p class="text-xs text-gray-500 mt-1.5">No fully booked dates in this period.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </section>
    @endif
    @endif

    {{-- ============ Cell details popover (shared by every cell) ============ --}}
    <div x-show="pop" x-cloak x-transition.opacity.duration.100ms
         @click.outside="if (! $event.target.closest('[data-cell]')) closePop()" @mouseenter="hoverPop = true" @mouseleave="hoverPop = false; leave()"
         class="fixed z-50 w-[19rem] max-w-[calc(100vw-1rem)] bg-white rounded-xl shadow-xl border border-gray-200 text-sm"
         :style="popStyle" role="dialog" aria-label="Availability details">
        <template x-if="pop">
            <div>
                <div class="px-4 pt-3 pb-2 border-b border-gray-100 flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="text-[11px] text-gray-500" x-text="pop.row.area"></p>
                        <p class="font-semibold text-gray-900 leading-snug" x-text="pop.row.name"></p>
                        <p class="text-xs text-gray-500" x-text="pop.date"></p>
                    </div>
                    <button type="button" @click="closePop()" class="p-1 -mr-1 rounded text-gray-400 hover:text-gray-700" aria-label="Close"><x-icon name="x" class="w-4 h-4" /></button>
                </div>
                <div class="px-4 py-3 space-y-3">
                    <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium" :style="`background:${pop.bg};color:${pop.fg}`" x-text="pop.label"></span>
                    <p class="text-xs text-gray-700" x-text="pop.message"></p>
                    <dl class="grid grid-cols-2 gap-x-4 gap-y-1.5 text-xs">
                        <dt class="text-gray-500">Capacity</dt><dd class="text-right font-medium text-gray-900 tabular-nums" x-text="pop.total === null ? 'No limit' : pop.total + ' ' + unit(pop.total)"></dd>
                        <dt class="text-gray-500">Occupied</dt><dd class="text-right font-medium text-gray-900 tabular-nums" x-text="pop.used + ' ' + unit(pop.used)"></dd>
                        <dt class="text-gray-500">Available</dt><dd class="text-right font-medium text-gray-900 tabular-nums" x-text="pop.remaining === null ? (pop.status === 'unlimited' ? 'Unlimited' : '–') : pop.remaining + ' ' + unit(pop.remaining)"></dd>
                        <dt class="text-gray-500">Occupancy</dt><dd class="text-right font-medium tabular-nums" x-text="pop.occupancy === null ? '–' : pop.occupancy + '%'"></dd>
                        <dt class="text-gray-500">Confirmed</dt><dd class="text-right text-gray-900 tabular-nums" x-text="pop.confirmed + (pop.confirmed === 1 ? ' booking' : ' bookings') + ' (' + pop.confirmed_used + ' ' + unit(pop.confirmed_used) + ')'"></dd>
                        <dt class="text-gray-500">Pending</dt><dd class="text-right text-gray-900 tabular-nums" x-text="pop.pending + (pop.pending === 1 ? ' booking' : ' bookings') + ' (' + pop.pending_used + ' ' + unit(pop.pending_used) + ')'"></dd>
                        <dt class="text-gray-500">Blocked</dt><dd class="text-right text-gray-900" x-text="pop.status === 'blocked' ? ('Yes' + (pop.block_reason ? ': ' + pop.block_reason : '')) : 'No'"></dd>
                    </dl>
                </div>
                <template x-if="pop.row.url">
                    <div class="px-4 pb-3">
                        <a :href="pop.row.url + '&from=' + pop.iso + '&to=' + pop.iso" class="btn-secondary w-full justify-center py-1.5 text-xs inline-flex items-center gap-1">View reservations for this date <x-icon name="arrow-right" class="w-3.5 h-3.5" /></a>
                    </div>
                </template>
            </div>
        </template>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function availabilityCalendar({ rows, focus }) {
        const KEY = 'availabilityFilters';
        return {
            rows,
            day: focus,
            search: '', type: '', status: '',
            loading: false,
            pop: null, popStyle: '', pinned: false, hoverPop: false, hoverTimer: null,

            init() {
                // Filters survive date and view changes; a search in the link wins.
                try {
                    const saved = JSON.parse(sessionStorage.getItem(KEY) || '{}');
                    this.search = saved.search || '';
                    this.status = saved.status || '';
                    this.type = this.rows.some(r => r.type === saved.type) ? saved.type : '';
                } catch (e) {}
                const fromLink = new URLSearchParams(location.search).get('search');
                if (fromLink) { this.search = fromLink; this.status = ''; this.type = ''; }
                this.$watch(() => [this.search, this.type, this.status].join('|'), () => {
                    sessionStorage.setItem(KEY, JSON.stringify({ search: this.search, type: this.type, status: this.status }));
                });
                window.addEventListener('pageshow', () => { this.loading = false; });
            },

            show(i) {
                const r = this.rows[i];
                const q = this.search.trim().toLowerCase();
                return (!q || q.split(/\s+/).every(w => r.search.includes(w)))
                    && (!this.type || r.type === this.type)
                    && (!this.status || r.statuses.includes(this.status));
            },
            visibleCount() { return this.rows.filter((_, i) => this.show(i)).length; },
            activeFilters() { return [this.search.trim(), this.type, this.status].filter(Boolean).length; },
            clearFilters() { this.search = ''; this.type = ''; this.status = ''; },
            dim(status) { return this.status && this.status !== status; },

            go() { this.closePop(); this.loading = true; },

            unit(n) {
                const pkg = this.pop && this.pop.row.package;
                return pkg ? (n === 1 ? 'place' : 'places') : (n === 1 ? 'room' : 'rooms');
            },

            open(el, pin = true) {
                clearTimeout(this.hoverTimer);
                const cell = JSON.parse(el.dataset.cell);
                const row = JSON.parse(el.closest('[data-row]').dataset.row);
                this.pop = { ...cell, row };
                this.pinned = pin;
                const r = el.getBoundingClientRect();
                const w = Math.min(304, window.innerWidth - 16), h = 330;
                if (window.innerWidth < 640) {
                    this.popStyle = 'left:8px;right:8px;bottom:8px;width:auto';
                    return;
                }
                const left = Math.max(8, Math.min(r.left + r.width / 2 - w / 2, window.innerWidth - w - 8));
                const below = r.bottom + 6 + h < window.innerHeight;
                this.popStyle = `left:${left}px;` + (below ? `top:${r.bottom + 6}px` : `bottom:${window.innerHeight - r.top + 6}px`);
            },
            hover(el) {
                if (this.pinned || !window.matchMedia('(hover: hover)').matches) return;
                clearTimeout(this.hoverTimer);
                this.hoverTimer = setTimeout(() => this.open(el, false), 350);
            },
            leave() {
                clearTimeout(this.hoverTimer);
                if (this.pinned) return;
                this.hoverTimer = setTimeout(() => { if (!this.hoverPop && !this.pinned) this.pop = null; }, 200);
            },
            closePop() {
                clearTimeout(this.hoverTimer);
                this.pop = null; this.pinned = false;
            },
        };
    }
</script>
@endpush
