@extends('layouts.admin')

@section('title', $area->short_name . ' workspace')
@section('page_title', $area->short_name . ' workspace')

@section('content')

<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    @if($limited)
        <p class="text-sm text-gray-500">Your area workspace: everything for {{ $area->name }} in one place.</p>
    @else
        <a href="{{ route('admin.dashboard') }}" class="text-sm text-forest-700 hover:underline min-h-10 inline-flex items-center">&larr; Overview of all areas</a>
    @endif
    @if($switchTo->count() > 1)
    <form method="GET" x-data class="flex items-center gap-2" @change="window.location = $event.target.value">
        <label for="switch-area" class="text-xs text-gray-500">Switch area</label>
        <select id="switch-area" class="form-input py-1.5 text-sm">
            @foreach($switchTo as $a)
            <option value="{{ route('admin.areas.dashboard', $a) }}" @selected($a->id === $area->id)>{{ $a->short_name }}</option>
            @endforeach
        </select>
    </form>
    @endif
</div>

{{-- Destination information --}}
<section class="bg-white rounded-xl border border-gray-200 overflow-hidden mb-6 grid md:grid-cols-[18rem_1fr]">
    <div class="relative aspect-[4/3] md:aspect-auto overflow-hidden bg-forest-900"><x-area-cover :area="$area" :show-code="false" sizes="18rem" /></div>
    <div class="p-5">
        <div class="flex flex-wrap items-center gap-2">
            <h2 class="font-display text-xl font-bold text-gray-900">{{ $area->name }}</h2>
            <span class="badge {{ $area->is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600' }}">{{ $area->is_active ? 'Open for bookings' : 'Not taking bookings' }}</span>
        </div>
        <p class="text-sm text-gray-600 mt-2">{{ $area->description }}</p>
        <dl class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-sm mt-4">
            <div><dt class="text-xs text-gray-500">Location</dt><dd class="text-gray-900">{{ $area->location ?: 'Not set' }}</dd></div>
            <div><dt class="text-xs text-gray-500">Contact</dt><dd class="text-gray-900">
                @if($area->contact_phone || $area->contact_email)
                    {{ $area->contact_phone }}@if($area->contact_phone && $area->contact_email)<br>@endif{{ $area->contact_email }}
                @else <span class="text-gray-500">Not set</span> @endif
            </dd></div>
            <div><dt class="text-xs text-gray-500">Address</dt><dd class="text-gray-900 whitespace-pre-line">{{ $area->address ?: 'Not set' }}</dd></div>
        </dl>
        <div class="flex flex-wrap gap-2 mt-4 text-xs">
            @can('bookings.create', $area)<a href="{{ route('admin.bookings.create', ['area' => $area->id]) }}" class="btn-primary py-1.5 px-3 text-xs"><x-icon name="plus" class="w-3.5 h-3.5" /> New booking</a>@endcan
            @can('availability.create', $area)<a href="{{ route('admin.blocked-dates.create') }}" class="btn-secondary py-1.5 px-3 text-xs"><x-icon name="clock" class="w-3.5 h-3.5" /> Block dates</a>@endcan
            @can('areas.edit', $area)<a href="{{ route('admin.areas.edit', $area) }}" class="btn-secondary py-1.5 px-3 text-xs">Edit details</a>
                <a href="{{ route('admin.areas.edit', $area) }}#photos" class="btn-secondary py-1.5 px-3 text-xs"><x-icon name="upload" class="w-3.5 h-3.5" /> Photos</a>@endcan
            <a href="{{ route('areas.show', $area->slug) }}" target="_blank" class="btn-secondary py-1.5 px-3 text-xs">Public page</a>
        </div>
    </div>
</section>

{{-- Today and this week --}}
@if($todo)
<section class="mb-6" aria-labelledby="todo-h">
    <h2 id="todo-h" class="font-display font-bold text-gray-900 mb-3">Today and coming up</h2>
    <div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-5 gap-3" style="font-variant-numeric: tabular-nums">
        @foreach($todo as $t)
        @php $hot = $t['tone'] === 'alert' && $t['count'] > 0; @endphp
        <a href="{{ $t['href'] }}" class="block rounded-xl p-4 border transition-colors {{ $hot ? 'bg-amber-50 border-amber-300 hover:border-amber-400' : 'bg-white border-gray-200 hover:border-forest-300' }}">
            <span class="block text-2xl font-bold {{ $hot ? 'text-amber-800' : 'text-gray-900' }}">{{ number_format($t['count']) }}</span>
            <span class="block text-sm {{ $hot ? 'text-amber-900' : 'text-gray-600' }} mt-0.5">{{ $t['label'] }}</span>
            @if(! empty($t['note']))<span class="block text-[11px] text-gray-500 mt-0.5">{{ $t['note'] }}</span>@endif
        </a>
        @endforeach
    </div>
</section>
@endif

{{-- Needs attention --}}
@if($attention)
<section class="bg-white rounded-xl border border-amber-200 mb-6" aria-labelledby="att-h">
    <div class="px-5 py-4 border-b border-amber-100 flex items-center gap-2">
        <x-icon name="exclamation" class="w-5 h-5 text-amber-600" />
        <h2 id="att-h" class="font-display font-bold text-gray-900">Needs attention <span class="text-sm font-normal text-gray-500">· {{ count($attention) }}</span></h2>
    </div>
    <ul class="divide-y divide-gray-50 text-sm">
        @foreach($attention as $a)
        <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-5 py-3">
            <span class="text-gray-800">{{ $a['text'] }}</span>
            @if($a['href'])<a href="{{ $a['href'] }}" class="text-forest-700 font-medium hover:underline whitespace-nowrap min-h-10 inline-flex items-center">Fix this &rarr;</a>@else<span class="text-xs text-gray-500">Ask an administrator</span>@endif
        </li>
        @endforeach
    </ul>
</section>
@endif

{{-- Manage this area --}}
<section class="mb-6" aria-labelledby="manage-h">
    <h2 id="manage-h" class="font-display font-bold text-gray-900 mb-3">Manage {{ $area->short_name }}</h2>
    <div class="space-y-4">
        @foreach($tiles as $group => $list)
        <div>
            <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-2">{{ $group }}</h3>
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-3">
                @foreach($list as $t)
                <a href="{{ $t['href'] }}" class="group flex items-start gap-3 rounded-xl bg-white border border-gray-200 p-4 hover:border-forest-300 hover:bg-forest-50/40 transition-colors">
                    <span class="w-10 h-10 rounded-lg bg-forest-50 ring-1 ring-forest-100 text-forest-700 flex items-center justify-center shrink-0"><x-icon :name="$t['icon']" class="w-5 h-5" /></span>
                    <span class="min-w-0 flex-1">
                        <span class="flex items-center gap-2"><span class="font-semibold text-gray-900">{{ $t['label'] }}</span>
                            <span class="text-[11px] rounded-full px-2 py-0.5 {{ $t['edit'] ? 'bg-forest-100 text-forest-800' : 'bg-gray-100 text-gray-600' }}">{{ $t['edit'] ? 'Update' : 'View' }}</span></span>
                        <span class="block text-xs text-gray-500 mt-0.5">{{ $t['text'] }}</span>
                    </span>
                    <x-icon name="chevron-right" class="w-4 h-4 text-gray-400 group-hover:text-forest-700 mt-1 shrink-0" />
                </a>
                @endforeach
            </div>
        </div>
        @endforeach
    </div>
</section>

@include('admin.dashboard._filters')

@if($canBookings)
<section class="mb-6" aria-labelledby="b-h">
    <h2 id="b-h" class="font-display font-bold text-gray-900 mb-3">Bookings <span class="text-sm font-normal text-gray-500">· {{ $filter->periodLabel() }}</span></h2>
    @php $q = ['area' => $area->id]; @endphp
    <div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-6 gap-3">
        @include('admin.dashboard._tile', ['label' => 'Total reservations', 'value' => number_format($kpis['reservations']), 'href' => route('admin.bookings.index', $q)])
        @include('admin.dashboard._tile', ['label' => 'Pending', 'value' => number_format($kpis['pending']), 'href' => route('admin.bookings.index', $q + ['status' => 'pending'])])
        @include('admin.dashboard._tile', ['label' => 'Confirmed', 'value' => number_format($kpis['confirmed']), 'href' => route('admin.bookings.index', $q + ['status' => 'confirmed'])])
        @include('admin.dashboard._tile', ['label' => 'Completed', 'value' => number_format($kpis['completed']), 'href' => route('admin.bookings.index', $q + ['status' => 'completed'])])
        @include('admin.dashboard._tile', ['label' => 'Cancelled', 'value' => number_format($kpis['cancelled']), 'href' => route('admin.bookings.index', $q + ['status' => 'cancelled'])])
        @include('admin.dashboard._tile', ['label' => 'Upcoming', 'value' => number_format($kpis['upcoming']), 'note' => 'Arriving from today'])
    </div>
</section>

@include('admin.dashboard._finance', ['finance' => $kpis['finance']])
@endif

{{-- Accommodation --}}
<section class="bg-white rounded-xl border border-gray-200 mb-6" aria-labelledby="acc-h">
    <div class="p-5 border-b border-gray-100 flex flex-wrap items-baseline justify-between gap-2">
        <h2 id="acc-h" class="font-display font-bold text-gray-900">Accommodation</h2>
        <p class="text-xs text-gray-500">{{ $types->where('is_active', true)->count() }} facilities in use · {{ $tonight['totals']['units'] }} units ·
            tonight {{ $tonight['totals']['available'] }} free, {{ $tonight['totals']['occupied'] }} occupied, {{ $tonight['totals']['unavailable'] }} blocked</p>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs text-gray-600">
                <tr>
                    <th class="text-left px-4 py-2 font-semibold">Accommodation</th>
                    <th class="text-left px-4 py-2 font-semibold">Type</th>
                    <th class="text-right px-4 py-2 font-semibold">Guests per unit</th>
                    <th class="text-right px-4 py-2 font-semibold">Units</th>
                    <th class="text-right px-4 py-2 font-semibold">Free tonight</th>
                    <th class="text-right px-4 py-2 font-semibold">Occupied</th>
                    <th class="text-right px-4 py-2 font-semibold">Blocked</th>
                    <th class="text-right px-4 py-2 font-semibold">Price per night</th>
                    <th class="px-4 py-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50" style="font-variant-numeric: tabular-nums">
                @forelse($types as $t)
                @php $row = $tonight['rows'][$t->id] ?? null; @endphp
                <tr class="{{ $t->is_active ? '' : 'text-gray-400' }}">
                    <td class="px-4 py-2 font-medium {{ $t->is_active ? 'text-gray-900' : '' }}">{{ $t->name }}@unless($t->is_active) <span class="text-xs">(not in use)</span>@endunless</td>
                    <td class="px-4 py-2 capitalize">{{ $t->type }}</td>
                    <td class="px-4 py-2 text-right">{{ $t->capacity }}</td>
                    <td class="px-4 py-2 text-right">{{ $t->total_units }} @if($t->units_count)<span class="block text-[11px] text-gray-500">{{ $t->units_count }} named</span>@endif</td>
                    <td class="px-4 py-2 text-right">{{ $row['available'] ?? '—' }}</td>
                    <td class="px-4 py-2 text-right">{{ $row['occupied'] ?? '—' }}</td>
                    <td class="px-4 py-2 text-right">{{ $row['unavailable'] ?? '—' }}</td>
                    <td class="px-4 py-2 text-right">RM {{ number_format((float) $t->price_per_night, 0) }}@if($t->price_per_night_foreigner)<span class="block text-[11px] text-gray-500">RM {{ number_format((float) $t->price_per_night_foreigner, 0) }} non-Malaysian</span>@endif</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap text-xs">
                        @can('units.view', $t)<a href="{{ route('admin.rooms.index', $t) }}" class="text-forest-700 hover:underline">Rooms</a>@endcan
                        @can('accommodation.edit', $t)<a href="{{ route('admin.accommodation-types.edit', $t) }}" class="text-forest-700 hover:underline ml-2">Edit</a>@endcan
                    </td>
                </tr>
                @empty
                <tr><td colspan="9" class="px-4 py-6 text-center text-gray-500">No accommodation set up for this area.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

@if($canBookings)
<div id="arrivals" class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-6 scroll-mt-20">
    @foreach([['Check-ins, next 7 days', $arrivals, 'check_in_date'], ['Check-outs, next 7 days', $departures, 'check_out_date']] as [$heading, $list, $col])
    <section class="bg-white rounded-xl border border-gray-200">
        <div class="p-5 border-b border-gray-100"><h2 class="font-display font-bold text-gray-900">{{ $heading }}</h2></div>
        <ul class="divide-y divide-gray-50">
            @forelse($list as $b)
            <li><a href="{{ route('admin.bookings.show', $b) }}" class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-gray-50 text-sm">
                <span class="min-w-0">
                    <span class="block font-semibold text-gray-900">{{ $b->{$col}->format('D d M') }} · {{ $b->contact_name }}</span>
                    <span class="block text-xs text-gray-500 truncate">{{ $b->booking_ref }} · {{ $b->accommodationType?->name ?? $b->package?->name }}@if($b->rooms->isNotEmpty()) · {{ $b->rooms->pluck('name')->join(', ') }}@elseif($b->accommodation_type_id) · <span class="text-amber-700">no room given</span>@endif</span>
                </span>
                <span class="text-xs text-gray-500 shrink-0">{{ $b->num_adults + $b->num_children }} guests</span>
            </a></li>
            @empty
            <li class="px-5 py-4 text-sm text-gray-500">None.</li>
            @endforelse
        </ul>
    </section>
    @endforeach
</div>
@endif

{{-- Packages --}}
<section class="bg-white rounded-xl border border-gray-200 mb-6" aria-labelledby="pkg-h">
    <div class="p-5 border-b border-gray-100 flex flex-wrap items-baseline justify-between gap-2">
        <h2 id="pkg-h" class="font-display font-bold text-gray-900">Packages</h2>
        <p class="text-xs text-gray-500">{{ $packages->where('is_active', true)->count() }} active · {{ $packages->where('is_active', false)->count() }} inactive</p>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs text-gray-600">
                <tr>
                    <th class="text-left px-4 py-2 font-semibold">Package</th>
                    <th class="text-right px-4 py-2 font-semibold">Duration</th>
                    <th class="text-right px-4 py-2 font-semibold">Price per person</th>
                    <th class="text-right px-4 py-2 font-semibold">Places per day</th>
                    <th class="text-left px-4 py-2 font-semibold">Includes</th>
                    <th class="text-left px-4 py-2 font-semibold">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50" style="font-variant-numeric: tabular-nums">
                @forelse($packages as $p)
                <tr class="{{ $p->is_active ? '' : 'text-gray-400' }}">
                    <td class="px-4 py-2 font-medium {{ $p->is_active ? 'text-gray-900' : '' }}">
                        @can('packages.edit', $p)<a href="{{ route('admin.packages.edit', $p) }}" class="hover:underline">{{ $p->name }}</a>@else{{ $p->name }}@endcan
                    </td>
                    <td class="px-4 py-2 text-right">{{ $p->duration_days }} {{ \Illuminate\Support\Str::plural('day', $p->duration_days) }}</td>
                    <td class="px-4 py-2 text-right">RM {{ number_format((float) $p->price_per_person, 0) }}@if($p->price_per_person_foreigner)<span class="block text-[11px] text-gray-500">RM {{ number_format((float) $p->price_per_person_foreigner, 0) }} non-Malaysian</span>@endif</td>
                    <td class="px-4 py-2 text-right">{{ $p->daily_capacity ?? 'No limit' }}</td>
                    <td class="px-4 py-2 text-xs text-gray-600 max-w-xs">
                        @php $inc = is_array($p->inclusions) ? $p->inclusions : array_filter(preg_split('/\r?\n/', (string) $p->inclusions)); @endphp
                        {{ \Illuminate\Support\Str::limit(implode(', ', $inc), 90) ?: '—' }}
                    </td>
                    <td class="px-4 py-2"><span class="badge {{ $p->is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">{{ $p->is_active ? 'Active' : 'Inactive' }}</span></td>
                </tr>
                @empty
                <tr><td colspan="6" class="px-4 py-6 text-center text-gray-500">No packages for this area.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<section class="bg-white rounded-xl border border-gray-200 overflow-hidden mb-6" aria-labelledby="act-h">
    <div class="p-5 border-b border-gray-100 flex flex-wrap items-baseline justify-between gap-2">
        <h2 id="act-h" class="font-display font-bold text-gray-900">Activities</h2>
        <span class="text-xs text-gray-500">{{ $activities->where('is_active', true)->count() }} active · {{ $activities->where('is_active', false)->count() }} hidden
            @can('activities.create') · <a href="{{ route('admin.activities.create', ['area' => $area->id]) }}" class="text-forest-700 hover:underline">Add activity</a>@endcan</span>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs text-gray-600">
                <tr>
                    <th class="text-left px-4 py-2 font-semibold">Activity</th>
                    <th class="text-left px-4 py-2 font-semibold">Duration</th>
                    <th class="text-left px-4 py-2 font-semibold">Group size</th>
                    <th class="text-left px-4 py-2 font-semibold">Availability</th>
                    <th class="text-right px-4 py-2 font-semibold">Price</th>
                    <th class="text-left px-4 py-2 font-semibold">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50" style="font-variant-numeric: tabular-nums">
                @forelse($activities as $act)
                @php $price = $act->price(); @endphp
                <tr class="{{ $act->is_active ? '' : 'text-gray-400' }}">
                    <td class="px-4 py-2 font-medium {{ $act->is_active ? 'text-gray-900' : '' }}">
                        @can('activities.edit', $act)<a href="{{ route('admin.activities.edit', $act) }}" class="hover:underline">{{ $act->name }}</a>@else{{ $act->name }}@endcan
                    </td>
                    <td class="px-4 py-2">{{ $act->durationLabel() ?? '—' }}</td>
                    <td class="px-4 py-2">{{ $act->capacityLabel() ?? '—' }}</td>
                    <td class="px-4 py-2">{{ $act->schedule ?? '—' }}</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap">
                        @if($price && $price['malaysian'] !== null)RM {{ number_format($price['malaysian'], 0) }}<span class="block text-[11px] text-gray-500">{{ $price['unit'] }}{{ $price['from_rate_card'] ? ' · rate card' : '' }}</span>@else — @endif
                    </td>
                    <td class="px-4 py-2"><span class="badge {{ $act->is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">{{ $act->is_active ? 'Active' : 'Hidden' }}</span></td>
                </tr>
                @empty
                <tr><td colspan="6" class="px-4 py-6 text-center text-gray-500">No activities entered for this area yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

@if($canBookings)
<section class="grid grid-cols-1 xl:grid-cols-2 gap-4 mb-6" aria-label="Charts">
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
    @endif
    <div class="bg-white rounded-xl border border-gray-200 p-5">
        <h3 class="font-semibold text-gray-900 text-sm">Accommodation occupancy</h3>
        <p class="text-xs text-gray-500 mb-4">{{ $filter->from ? $filter->periodLabel() : 'This month' }} · share of unit-nights booked</p>
        <x-chart.bars :rows="$occupancy->map(fn ($r) => ['label' => $r['label'], 'value' => $r['value'], 'tip' => $r['used'] . ' of ' . $r['offered'] . ' unit-nights'])" format="pct" title="Accommodation occupancy" />
    </div>
    <div class="bg-white rounded-xl border border-gray-200 p-5">
        <h3 class="font-semibold text-gray-900 text-sm">Package popularity</h3>
        <p class="text-xs text-gray-500 mb-4">{{ $filter->periodLabel() }} · bookings not cancelled</p>
        <x-chart.bars :rows="$popularity->map(fn ($r) => ['label' => $r['label'], 'value' => $r['value'], 'tip' => $r['guests'] . ' guests'])" title="Package popularity" />
    </div>
</section>

<section class="bg-white rounded-xl border border-gray-200 mb-6">
    <div class="p-5 border-b border-gray-100 flex items-center justify-between">
        <h2 class="font-display font-bold text-gray-900">Latest bookings</h2>
        <a href="{{ route('admin.bookings.index', ['area' => $area->id]) }}" class="text-forest-600 hover:text-forest-700 text-sm font-medium">View all</a>
    </div>
    <ul class="divide-y divide-gray-50">
        @forelse($recent as $b)
        <li><a href="{{ route('admin.bookings.show', $b) }}" class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-gray-50 text-sm">
            <span class="min-w-0"><span class="font-semibold text-gray-900">{{ $b->booking_ref }}</span> <span class="status-{{ $b->status }} text-xs ml-1">{{ $b->statusLabel() }}</span>
                <span class="block text-xs text-gray-500">{{ $b->contact_name }} · {{ $b->check_in_date->format('d M Y') }}</span></span>
            @if($kpis['finance'])<span class="font-semibold text-gray-900 shrink-0">RM {{ number_format($b->total_amount, 0) }}</span>@endif
        </a></li>
        @empty
        <li class="px-5 py-4 text-sm text-gray-500">No bookings for this selection.</li>
        @endforelse
    </ul>
</section>
@endif

@endsection
