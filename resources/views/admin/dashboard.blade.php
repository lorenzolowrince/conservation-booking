@extends('layouts.admin')

@section('title', 'Dashboard')
@section('page_title', 'Dashboard overview')

@section('content')

{{-- Who is looking, and at what --}}
<div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-gray-600 mb-4">
    <span><span class="text-gray-500">Signed in as</span> <strong class="text-gray-900">{{ $access['role'] }}</strong></span>
    <span><span class="text-gray-500">Areas:</span> <strong class="text-gray-900">{{ $access['areas'] }}</strong></span>
    @unless($access['finance'])<span class="text-gray-500">Financial figures are not part of your access.</span>@endunless
</div>

@if($areasForFilter->isEmpty() && ! auth()->user()->isSuperAdmin())
<div class="bg-amber-50 border border-amber-200 rounded-xl p-5 mb-6 text-sm text-amber-900">
    <p class="font-semibold">You have not been given a conservation area yet.</p>
    <p class="mt-1">Please ask a Super Administrator to assign your area. Once they do, your area workspace appears here.</p>
</div>
@elseif(\App\Support\Workspace::limited(auth()->user()) && \App\Support\Workspace::areas(auth()->user())->isNotEmpty())
<div class="flex flex-wrap gap-2 mb-6">
    @foreach(\App\Support\Workspace::areas(auth()->user()) as $a)
    <a href="{{ route('admin.areas.dashboard', $a) }}" class="inline-flex items-center gap-2 rounded-full bg-forest-50 ring-1 ring-forest-100 px-3.5 py-2 text-sm font-medium text-forest-800 hover:bg-forest-100">
        <x-icon name="location" class="w-4 h-4" />Open the {{ $a->short_name }} workspace
    </a>
    @endforeach
</div>
@endif

@if($visits)
@php $vChange = fn ($k) => $visits['change'][$k] === null ? null : ($visits['change'][$k] >= 0 ? '▲ ' : '▼ ') . number_format(abs($visits['change'][$k]), 0) . '%'; @endphp
<a href="{{ route('admin.visits.index', ['period' => '7d']) }}" class="mb-6 flex flex-wrap items-center gap-x-8 gap-y-2 bg-white rounded-xl border border-gray-200 p-4 hover:border-forest-300" aria-label="Website visits in the last 7 days: open Website Visits">
    <span class="font-semibold text-gray-900 text-sm">Website visits <span class="font-normal text-gray-500">· last 7 days</span></span>
    @foreach(['visitors' => 'Visitors', 'views' => 'Page views', 'visits' => 'Visits'] as $k => $l)
    <span class="text-sm"><span class="text-gray-500">{{ $l }}</span> <strong class="text-gray-900 tabular-nums">{{ number_format($visits['now'][$k]) }}</strong>
        @if($vChange($k))<span class="text-xs {{ $visits['change'][$k] >= 0 ? 'text-green-700' : 'text-red-700' }}">{{ $vChange($k) }}</span>@endif</span>
    @endforeach
    <span class="ml-auto text-sm text-forest-700">Open Website Visits →</span>
</a>
@endif

@if(! $canBookings)
<div class="bg-white rounded-xl border border-gray-200 p-6 text-sm text-gray-700">
    No conservation area is assigned to your account yet, so there is nothing to show. Please ask a Super Administrator to assign your areas.
</div>
@else

@include('admin.dashboard._filters')

{{-- Reservations --}}
<section aria-labelledby="res-h" class="mb-8">
    <h2 id="res-h" class="font-display font-bold text-gray-900 mb-3">Reservations <span class="text-sm font-normal text-gray-500">· {{ $filter->periodLabel() }}</span></h2>
    @php $q = array_filter(request()->only(['area'])); @endphp
    <div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-6 gap-3">
        <div class="bg-white rounded-xl border border-gray-200 p-4 col-span-2 sm:col-span-1 xl:col-span-1">
            <div class="text-xs text-gray-500">Total reservations</div>
            <div class="text-5xl font-semibold text-gray-900 mt-1 leading-none">{{ number_format($kpis['reservations']) }}</div>
        </div>
        @include('admin.dashboard._tile', ['label' => 'Pending', 'value' => number_format($kpis['pending']), 'href' => route('admin.bookings.index', $q + ['status' => 'pending'])])
        @include('admin.dashboard._tile', ['label' => 'Confirmed', 'value' => number_format($kpis['confirmed']), 'href' => route('admin.bookings.index', $q + ['status' => 'confirmed'])])
        @include('admin.dashboard._tile', ['label' => 'Completed', 'value' => number_format($kpis['completed']), 'href' => route('admin.bookings.index', $q + ['status' => 'completed'])])
        @include('admin.dashboard._tile', ['label' => 'Cancelled', 'value' => number_format($kpis['cancelled']), 'href' => route('admin.bookings.index', $q + ['status' => 'cancelled'])])
        @include('admin.dashboard._tile', ['label' => 'Upcoming', 'value' => number_format($kpis['upcoming']), 'note' => 'Arriving from today'])
    </div>
</section>

@include('admin.dashboard._finance', ['finance' => $kpis['finance']])

{{-- What the areas offer --}}
<section aria-labelledby="inv-h" class="mb-8">
    <h2 id="inv-h" class="font-display font-bold text-gray-900 mb-3">Facilities</h2>
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        @include('admin.dashboard._tile', ['label' => 'Conservation areas', 'value' => $kpis['areas']])
        @include('admin.dashboard._tile', ['label' => 'Accommodation facilities', 'value' => $kpis['facilities'], 'note' => 'Accommodation types in use'])
        @include('admin.dashboard._tile', ['label' => 'Rooms and units', 'value' => number_format($kpis['units']), 'note' => $kpis['named_rooms'] . ' named ' . \Illuminate\Support\Str::plural('room', $kpis['named_rooms'])])
        @include('admin.dashboard._tile', ['label' => 'Active packages', 'value' => $kpis['packages']])
        @include('admin.dashboard._tile', ['label' => 'Active activities', 'value' => $kpis['activities']])
    </div>
</section>

{{-- Destination cards --}}
<section aria-labelledby="dest-h" class="mb-8">
    <h2 id="dest-h" class="font-display font-bold text-gray-900 mb-3">Conservation areas</h2>
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
        @foreach($cards as $c)
        @php $a = $c['area']; $t = $c['tonight']; @endphp
        <article class="bg-white rounded-xl border border-gray-200 overflow-hidden flex flex-col">
            <div class="relative aspect-[16/7] overflow-hidden bg-forest-900">
                <x-area-cover :area="$a" :show-code="false" sizes="(min-width: 1280px) 30vw, (min-width: 768px) 45vw, 90vw" />
                <span class="absolute top-2 left-2 badge {{ $a->is_active ? 'bg-white/90 text-forest-800' : 'bg-white/90 text-gray-600' }}">{{ $a->is_active ? 'Open' : 'Not taking bookings' }}</span>
            </div>
            <div class="p-4 flex-1 flex flex-col">
                <h3 class="font-display font-bold text-gray-900">{{ $a->name }}</h3>
                <p class="text-xs text-gray-500 line-clamp-2 mt-0.5">{{ $a->description }}</p>
                <dl class="grid grid-cols-4 gap-x-3 gap-y-2 text-sm mt-3">
                    <div><dt class="text-[11px] text-gray-500">Facilities</dt><dd class="font-semibold">{{ $c['facilities'] }}</dd></div>
                    <div><dt class="text-[11px] text-gray-500">Units</dt><dd class="font-semibold">{{ $c['units'] }}</dd></div>
                    <div><dt class="text-[11px] text-gray-500">Packages</dt><dd class="font-semibold">{{ $c['packages'] }}</dd></div>
                    <div><dt class="text-[11px] text-gray-500">Activities</dt><dd class="font-semibold">{{ $c['activities'] }}</dd></div>
                    <div><dt class="text-[11px] text-gray-500">Bookings</dt><dd class="font-semibold">{{ $c['bookings'] }}</dd></div>
                    <div><dt class="text-[11px] text-gray-500">Upcoming</dt><dd class="font-semibold">{{ $c['upcoming'] }}</dd></div>
                    <div class="col-span-2"><dt class="text-[11px] text-gray-500">Free tonight</dt><dd class="font-semibold">{{ $t['units'] ? $t['available'] . ' of ' . $t['units'] : '—' }}</dd></div>
                </dl>
                @if($t['units'])
                {{-- Tonight: occupied, unavailable and free units as one bar --}}
                <div class="mt-3" aria-hidden="true">
                    <div class="flex h-2 rounded-full overflow-hidden gap-[2px] bg-white">
                        @if($t['occupied'])<span style="flex: {{ $t['occupied'] }}; background: var(--color-forest-600, #385f42)"></span>@endif
                        @if($t['unavailable'])<span style="flex: {{ $t['unavailable'] }}; background: #a29d91"></span>@endif
                        @if($t['available'])<span style="flex: {{ $t['available'] }}; background: #e3e0d8"></span>@endif
                    </div>
                </div>
                <p class="text-[11px] text-gray-500 mt-1">Tonight: {{ $t['occupied'] }} occupied · {{ $t['unavailable'] }} blocked · {{ $t['available'] }} free</p>
                @endif
                <div class="flex flex-wrap gap-2 mt-4 pt-3 border-t border-gray-100 text-xs">
                    @can('areas.view', $a)<a href="{{ route('admin.areas.dashboard', $a) }}" class="btn-primary py-1.5 px-3 text-xs">View details</a>@endcan
                    @can('bookings.view', $a)<a href="{{ route('admin.bookings.index', ['area' => $a->id]) }}" class="btn-secondary py-1.5 px-3 text-xs">Bookings</a>@endcan
                    @can('bookings.create', $a)<a href="{{ route('admin.bookings.create') }}" class="btn-secondary py-1.5 px-3 text-xs">New booking</a>@endcan
                    @can('areas.edit', $a)<a href="{{ route('admin.areas.edit', $a) }}" class="btn-secondary py-1.5 px-3 text-xs">Edit area</a>@endcan
                </div>
            </div>
        </article>
        @endforeach
    </div>
</section>

{{-- Analytics --}}
<section aria-labelledby="an-h" class="mb-8">
    <div class="flex items-baseline justify-between gap-3 mb-3">
        <h2 id="an-h" class="font-display font-bold text-gray-900">Analytics</h2>
        @can('reports.view')<a href="{{ route('admin.reports.index', request()->only(['period', 'from', 'to', 'area'])) }}" class="text-sm text-forest-700 hover:underline">Full reports and exports</a>@endcan
    </div>
    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
        @if($cards->count() > 1)
        <div class="bg-white rounded-xl border border-gray-200 p-5">
            <h3 class="font-semibold text-gray-900 text-sm">Reservations by conservation area</h3>
            <p class="text-xs text-gray-500 mb-4">{{ $filter->periodLabel() }}</p>
            <x-chart.bars :rows="$byArea" title="Reservations by conservation area" />
        </div>
        @endif
        <div class="bg-white rounded-xl border border-gray-200 p-5">
            <h3 class="font-semibold text-gray-900 text-sm">Booking status</h3>
            <p class="text-xs text-gray-500 mb-4">{{ $filter->periodLabel() }}</p>
            <x-chart.bars :rows="$byStatus" title="Bookings by status" />
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-5">
            <h3 class="font-semibold text-gray-900 text-sm">Bookings per month</h3>
            <p class="text-xs text-gray-500 mb-4">By month of arrival</p>
            <x-chart.line :labels="array_column($monthly['months'], 'label')" title="Bookings per month of arrival"
                :series="[['name' => 'Bookings', 'values' => array_column($monthly['months'], 'bookings'), 'color' => 'var(--series-1)']]" />
        </div>
        @if($kpis['finance'])
        <div class="bg-white rounded-xl border border-gray-200 p-5">
            <h3 class="font-semibold text-gray-900 text-sm">Booking value and money collected per month</h3>
            <p class="text-xs text-gray-500 mb-4">Value by month of arrival; collected by payment date</p>
            <x-chart.line :labels="array_column($monthly['months'], 'label')" format="rm" title="Booking value and money collected per month"
                :series="[
                    ['name' => 'Booking value', 'values' => array_column($monthly['months'], 'value'), 'color' => 'var(--series-1)'],
                    ['name' => 'Collected', 'values' => array_column($monthly['months'], 'collected'), 'color' => 'var(--series-2)'],
                ]" />
        </div>
        @if($revenueByArea->count() > 1)
        <div class="bg-white rounded-xl border border-gray-200 p-5 xl:col-span-2">
            <h3 class="font-semibold text-gray-900 text-sm">Booking value and money collected by conservation area</h3>
            <p class="text-xs text-gray-500 mb-4">{{ $filter->periodLabel() }}</p>
            <x-chart.pair-bars :rows="$revenueByArea" title="Booking value and money collected by conservation area" />
        </div>
        @endif
        @endif
    </div>
</section>

{{-- Arrivals and latest bookings --}}
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-8">
    <section class="bg-white rounded-xl border border-gray-200" aria-labelledby="up-h">
        <div class="p-5 border-b border-gray-100"><h2 id="up-h" class="font-display font-bold text-gray-900">Upcoming arrivals</h2></div>
        <ul class="divide-y divide-gray-50">
            @forelse($upcoming as $b)
            <li><a href="{{ route('admin.bookings.show', $b) }}" class="flex items-center justify-between gap-3 p-4 hover:bg-gray-50">
                <span class="min-w-0">
                    <span class="block text-sm font-semibold text-gray-900">{{ $b->check_in_date->format('D d M') }} · {{ $b->contact_name }}</span>
                    <span class="block text-xs text-gray-500 truncate">{{ $b->booking_ref }} · {{ $b->conservationArea?->short_name }} · {{ $b->package?->name ?? $b->accommodationType?->name }}</span>
                </span>
                <span class="status-{{ $b->status }} text-xs shrink-0">{{ $b->statusLabel() }}</span>
            </a></li>
            @empty
            <li class="p-4 text-sm text-gray-500">No arrivals booked from today.</li>
            @endforelse
        </ul>
    </section>
    <section class="bg-white rounded-xl border border-gray-200" aria-labelledby="rec-h">
        <div class="p-5 border-b border-gray-100 flex items-center justify-between">
            <h2 id="rec-h" class="font-display font-bold text-gray-900">Latest bookings</h2>
            <a href="{{ route('admin.bookings.index') }}" class="text-forest-600 hover:text-forest-700 text-sm font-medium">View all</a>
        </div>
        <ul class="divide-y divide-gray-50">
            @forelse($recent as $b)
            <li><a href="{{ route('admin.bookings.show', $b) }}" class="flex items-center justify-between gap-3 p-4 hover:bg-gray-50">
                <span class="min-w-0">
                    <span class="block text-sm font-semibold text-gray-900">{{ $b->booking_ref }} <span class="status-{{ $b->status }} text-xs ml-1">{{ $b->statusLabel() }}</span></span>
                    <span class="block text-xs text-gray-500 truncate">{{ $b->contact_name }} · {{ $b->conservationArea?->short_name }}</span>
                </span>
                <span class="text-right shrink-0">
                    @if($financeAreaIds === null || in_array((int) $b->conservation_area_id, $financeAreaIds, true))
                    <span class="block text-sm font-semibold text-gray-900">RM {{ number_format($b->total_amount, 0) }}</span>
                    @endif
                    <span class="block text-xs text-gray-400">{{ $b->created_at->diffForHumans() }}</span>
                </span>
            </a></li>
            @empty
            <li class="p-4 text-sm text-gray-500">No bookings for this selection.</li>
            @endforelse
        </ul>
    </section>
</div>
@endif

@can('settings.view')
@if(isset($lastBackup))
<div class="bg-white rounded-xl border border-gray-200 p-4 text-sm text-gray-600 flex flex-wrap items-center justify-between gap-3">
    <span>
        <strong class="text-gray-900">Backups:</strong>
        @if($lastBackup) last {{ $lastBackup->created_at->toMalaysia()->format('d M Y, H:i') }} ({{ $lastBackup->created_at->diffForHumans() }}) @else none yet @endif
        · automatic daily at midnight
    </span>
    <a href="{{ route('admin.backup.index') }}" class="text-forest-700 hover:underline">Backups</a>
</div>
@else
<div class="bg-white rounded-xl border border-gray-200 p-4 text-sm text-gray-600 flex flex-wrap items-center justify-between gap-3">
    <span><strong class="text-gray-900">Backups:</strong> none yet · automatic daily at midnight</span>
    <a href="{{ route('admin.backup.index') }}" class="text-forest-700 hover:underline">Backups</a>
</div>
@endif
@endcan

@endsection
