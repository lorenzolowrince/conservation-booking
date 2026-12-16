@extends('layouts.admin')

@section('title', 'Occupancy & Forecasting')
@section('page_title', 'Occupancy & Forecasting')

@php
    $pct = fn ($v) => $v === null ? '—' : number_format((float) $v, 1) . '%';
    $rm = fn ($v) => $v === null ? '—' : \App\Support\Money::rm($v);
    $q = request()->only(\App\Services\Occupancy\OccupancyDashboard::INPUT);
    $c = $current;
    $section = 'bg-white rounded-xl border border-gray-200 p-5';
@endphp

@section('content')
<div class="space-y-8">

{{-- ===== Header and filters ===== --}}
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <p class="text-sm text-gray-600">
            <span class="font-semibold text-gray-900">{{ $filter->periodLabel() }}</span>
            · {{ $filter->areaIds === null && ! request('area') ? 'All conservation areas' : $areas->pluck('short_name')->join(', ') }}
            @if($filter->accommodationTypeId) · {{ $types->first()?->name }} @endif
        </p>
        <p class="text-xs text-gray-500 mt-1">Last updated {{ $generated->format('d M Y, H:i') }} (Malaysia time). Figures come from live bookings and room records.</p>
    </div>
    <div class="flex flex-wrap gap-2">
        <a href="{{ url()->full() }}" class="btn-secondary py-2 px-3 text-sm"><x-icon name="refresh" class="w-4 h-4" /> Refresh</a>
        @can('reports.export')
        <a href="{{ route('admin.occupancy.export', $q + ['format' => 'xlsx']) }}" class="btn-secondary py-2 px-3 text-sm">Export Excel</a>
        <a href="{{ route('admin.occupancy.export', $q + ['format' => 'pdf']) }}" class="btn-secondary py-2 px-3 text-sm">Export PDF</a>
        @endcan
    </div>
</div>

<form method="GET" class="bg-white rounded-xl border border-gray-200 p-4 grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3 items-end" x-data="{ period: @js(request('period', request('from') || request('to') ? 'custom' : 'month')) }">
    <div>
        <label class="form-label text-xs" for="o-period">Reporting period</label>
        <select id="o-period" name="period" class="form-input py-2 text-sm" x-model="period">
            @foreach(['month' => 'This month', 'next30' => 'Next 30 days', '12m' => 'Last 12 months', 'year' => 'This year', 'custom' => 'Custom dates'] as $k => $l)
            <option value="{{ $k === 'custom' ? '' : $k }}" @selected(request('period', request('from') || request('to') ? '' : 'month') === ($k === 'custom' ? '' : $k))>{{ $l }}</option>
            @endforeach
        </select>
    </div>
    <div x-show="period === ''" x-cloak>
        <label class="form-label text-xs" for="o-from">From</label>
        <input id="o-from" type="date" name="from" value="{{ request('from') }}" class="form-input py-2 text-sm">
    </div>
    <div x-show="period === ''" x-cloak>
        <label class="form-label text-xs" for="o-to">To</label>
        <input id="o-to" type="date" name="to" value="{{ request('to') }}" class="form-input py-2 text-sm">
    </div>
    <div>
        <label class="form-label text-xs" for="o-area">Conservation area</label>
        <select id="o-area" name="area" class="form-input py-2 text-sm">
            <option value="">All my areas</option>
            @foreach($areaOptions as $a)<option value="{{ $a->id }}" @selected((string) request('area') === (string) $a->id)>{{ $a->short_name }}</option>@endforeach
        </select>
    </div>
    <div>
        <label class="form-label text-xs" for="o-acc">Accommodation</label>
        <select id="o-acc" name="accommodation" class="form-input py-2 text-sm">
            <option value="">All accommodation</option>
            @foreach($typeOptions as $t)<option value="{{ $t->id }}" @selected((string) request('accommodation') === (string) $t->id)>{{ $t->name }}</option>@endforeach
        </select>
    </div>
    <div class="flex gap-2">
        <button type="submit" class="btn-primary py-2 px-4 text-sm"><x-icon name="filter" class="w-4 h-4" /> Apply</button>
        @if($q)<a href="{{ route('admin.occupancy.index') }}" class="btn-secondary py-2 px-3 text-sm">Reset</a>@endif
    </div>
    <p class="col-span-full text-[11px] text-gray-500">
        Occupancy counts <strong>confirmed, checked-in and completed</strong> bookings. Pending bookings are shown separately and never counted as occupied;
        cancelled and no-show bookings free the room. A stay occupies its nights up to, not including, the check-out date.
    </p>
</form>

{{-- ===== Setup notices ===== --}}
@if($setup['no_types'] || $setup['unlinked'] || $setup['room_bookings'] === 0)
<div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 space-y-1.5">
    <p class="font-semibold flex items-center gap-2"><x-icon name="information" class="w-4 h-4" /> Room inventory to finish setting up</p>
    @if($setup['no_types'])<p>No active accommodation types in this selection, so there are no rooms to measure.</p>@endif
    @if($setup['unlinked'])
        <p>These package room types are not linked to an accommodation type, so their bookings take no rooms and are left out:
            <strong>{{ implode(', ', $setup['unlinked']) }}</strong>.
            Open <a href="{{ route('admin.accommodation-types.index') }}" class="underline">Accommodation</a>, set each one's real number of rooms (Total Units) and choose its “Package room type”.</p>
    @endif
    @if($setup['room_bookings'] === 0 && ! $setup['no_types'])<p>No booking has taken a room yet, so occupancy shows 0% until room bookings come in.</p>@endif
</div>
@endif

<nav class="flex flex-wrap gap-2 text-sm" aria-label="Sections">
    @foreach(['overview' => 'Overview', 'analytics' => 'Occupancy analytics', 'calendar' => 'Room availability', 'forecast' => 'Forecasting', 'demand' => 'Demand & seasons', 'revenue' => 'Revenue', 'insights' => 'Insights & alerts', 'report' => 'Detailed report'] as $id => $label)
        <a href="#{{ $id }}" class="px-3 py-1.5 rounded-full border border-gray-200 bg-white hover:border-forest-400 hover:text-forest-800">{{ $label }}</a>
    @endforeach
</nav>

{{-- ===== 1. Overview ===== --}}
<section id="overview" class="scroll-mt-20 space-y-4" aria-labelledby="overview-h">
    <h2 id="overview-h" class="font-display font-bold text-gray-900 text-lg">Overview</h2>

    <div>
        <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-500 mb-2">Tonight · {{ $today->format('D d M Y') }}</h3>
        <div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-6 gap-3">
            <div class="bg-forest-900 text-white rounded-xl p-4">
                <div class="text-xs text-forest-200">Occupancy tonight</div>
                <div class="text-3xl font-semibold mt-1 tabular-nums">{{ $pct($c['rate']) }}</div>
                <div class="text-[11px] text-forest-200 mt-0.5">{{ $c['occupied'] }} of {{ $c['operational'] }} operational rooms</div>
            </div>
            @include('admin.dashboard._tile', ['label' => 'Occupied rooms', 'value' => number_format($c['occupied']), 'note' => $c['on_site'] . ' with guests checked in'])
            @include('admin.dashboard._tile', ['label' => 'Available rooms', 'value' => number_format($c['available']), 'note' => $c['pending'] ? $c['pending'] . ' held by pending bookings' : null])
            @include('admin.dashboard._tile', ['label' => 'Operational rooms', 'value' => number_format($c['operational']), 'note' => 'of ' . $c['capacity'] . ' rooms in total'])
            @include('admin.dashboard._tile', ['label' => 'Under maintenance', 'value' => number_format($c['maintenance'])])
            @include('admin.dashboard._tile', ['label' => 'Out of service', 'value' => number_format($c['out_of_service']), 'note' => 'Other blocked dates'])
        </div>
        @if($c['overbooked'])
            <p class="mt-2 text-sm text-red-700 flex items-center gap-1.5"><x-icon name="exclamation" class="w-4 h-4" /> {{ $c['overbooked'] }} room(s) more are booked tonight than are operational. Check the Availability Calendar.</p>
        @endif
    </div>

    <div>
        <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-500 mb-2">Reservations · arriving in the period, all booking types</h3>
        <div class="grid grid-cols-2 sm:grid-cols-4 xl:grid-cols-8 gap-3">
            @include('admin.dashboard._tile', ['label' => 'Confirmed', 'value' => number_format($reservations['confirmed']), 'href' => route('admin.bookings.index', ['status' => 'confirmed'])])
            @include('admin.dashboard._tile', ['label' => 'Pending', 'value' => number_format($reservations['pending']), 'note' => 'Not counted as occupied', 'href' => route('admin.bookings.index', ['status' => 'pending'])])
            @include('admin.dashboard._tile', ['label' => 'Checked in now', 'value' => number_format($reservations['on_site_now']), 'href' => route('admin.bookings.index', ['status' => 'checked_in'])])
            @include('admin.dashboard._tile', ['label' => 'Completed', 'value' => number_format($reservations['completed'])])
            @include('admin.dashboard._tile', ['label' => 'Arrivals, next 7 days', 'value' => number_format($reservations['arrivals']), 'note' => 'Confirmed'])
            @include('admin.dashboard._tile', ['label' => 'Departures, next 7 days', 'value' => number_format($reservations['departures'])])
            @include('admin.dashboard._tile', ['label' => 'Cancelled', 'value' => number_format($reservations['cancelled'])])
            @include('admin.dashboard._tile', ['label' => 'No-show', 'value' => number_format($reservations['no_show'])])
        </div>
    </div>

    @if($revenue)
    <div>
        <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-500 mb-2">Revenue · {{ $filter->periodLabel() }}</h3>
        <div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-6 gap-3">
            @include('admin.dashboard._tile', ['label' => 'Collected', 'value' => $rm($revenue['collected']), 'note' => 'Payments received less refunds'])
            @include('admin.dashboard._tile', ['label' => 'Confirmed booking value', 'value' => $rm($revenue['value']), 'note' => 'Bookings not cancelled'])
            @include('admin.dashboard._tile', ['label' => 'Outstanding', 'value' => $rm($revenue['outstanding']), 'note' => 'Booked but not yet paid'])
            @include('admin.dashboard._tile', ['label' => 'Estimated future revenue', 'value' => $rm($revenue['estimated_future']), 'note' => $revenue['estimated_future'] === null ? 'Needs more booking history' : 'Estimate, ' . strtolower($horizon['label'])])
            @include('admin.dashboard._tile', ['label' => 'ADR', 'value' => $rm($revenue['adr']), 'note' => 'Room-linked revenue per room-night sold'])
            @include('admin.dashboard._tile', ['label' => 'RevPAR', 'value' => $rm($revenue['revpar']), 'note' => 'Per operational room-night'])
        </div>
        <p class="text-[11px] text-gray-500 mt-2">Collected money is real payments; outstanding is unpaid booking value; estimates are forecasts and are never added to actual revenue. Booking value covers bookings arriving in the period.</p>
    </div>
    @else
        <p class="text-xs text-gray-500">Revenue figures are hidden: they need the financial information permission in every area of this selection.</p>
    @endif
</section>

{{-- ===== 2. Occupancy analytics ===== --}}
<section id="analytics" class="scroll-mt-20 space-y-4" aria-labelledby="analytics-h">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <h2 id="analytics-h" class="font-display font-bold text-gray-900 text-lg">Occupancy analytics</h2>
        <form method="GET" class="flex items-center gap-2 text-sm">
            @foreach(array_diff_key($q, ['granularity' => 1]) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
            <label for="o-gran" class="text-gray-600">View by</label>
            <select id="o-gran" name="granularity" class="form-input py-1.5 text-sm w-auto" onchange="this.form.submit()">
                @foreach(\App\Services\Occupancy\OccupancyDashboard::GRANULARITIES as $k => $l)<option value="{{ $k }}" @selected($granularity === $k)>{{ $l }}</option>@endforeach
            </select>
            <noscript><button class="btn-secondary py-1.5 px-3 text-sm">Show</button></noscript>
        </form>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
        <div class="{{ $section }} xl:col-span-2">
            <h3 class="font-semibold text-gray-900 text-sm">Occupancy trend</h3>
            <p class="text-xs text-gray-500 mb-4">Share of operational room-nights occupied{{ $trend['has_previous'] ? ', against the period before' : '' }}{{ $trend['has_last_year'] ? ' and the same period last year' : '' }}</p>
            @php
                $series = [['name' => 'This period', 'values' => array_column($trend['rows'], 'rate'), 'color' => 'var(--series-1)']];
                if ($trend['has_previous']) { $series[] = ['name' => 'Period before', 'values' => array_column($trend['rows'], 'previous'), 'color' => 'var(--series-2)']; }
                if ($trend['has_last_year']) { $series[] = ['name' => 'Same period last year', 'values' => array_column($trend['rows'], 'last_year'), 'color' => '#3b6ea8', 'dash' => true]; }
            @endphp
            <x-chart.line :labels="array_column($trend['rows'], 'label')" :series="$series" format="pct" unit="Period" title="Occupancy trend" empty="No operational rooms in this selection." />
        </div>
        <div class="{{ $section }}">
            <h3 class="font-semibold text-gray-900 text-sm">This period</h3>
            <dl class="mt-3 grid grid-cols-2 gap-3 text-sm">
                <div><dt class="text-xs text-gray-500">Occupancy</dt><dd class="text-xl font-semibold tabular-nums">{{ $pct($periodTotals['rate']) }}</dd></div>
                <div><dt class="text-xs text-gray-500">Period before</dt><dd class="text-xl font-semibold tabular-nums text-gray-600">{{ $trend['has_previous'] ? $pct($trend['previous']['rate']) : '—' }}</dd></div>
                <div><dt class="text-xs text-gray-500">Occupied room-nights</dt><dd class="font-semibold tabular-nums">{{ number_format($periodTotals['occupied']) }}</dd></div>
                <div><dt class="text-xs text-gray-500">Available room-nights</dt><dd class="font-semibold tabular-nums">{{ number_format($periodTotals['available']) }}</dd></div>
                <div><dt class="text-xs text-gray-500">Operational room-nights</dt><dd class="font-semibold tabular-nums">{{ number_format($periodTotals['operational']) }}</dd></div>
                <div><dt class="text-xs text-gray-500">Pending (not counted)</dt><dd class="font-semibold tabular-nums">{{ number_format($periodTotals['pending']) }}</dd></div>
            </dl>
            @if($trend['peaks'])
            <div class="mt-4 text-xs">
                <p class="font-semibold text-gray-700">Busiest</p>
                <p class="text-gray-600">@foreach($trend['peaks'] as $p){{ $p['label'] }} ({{ $pct($p['rate']) }})@if(! $loop->last), @endif @endforeach</p>
                <p class="font-semibold text-gray-700 mt-2">Quietest</p>
                <p class="text-gray-600">@foreach($trend['lows'] as $p){{ $p['label'] }} ({{ $pct($p['rate']) }})@if(! $loop->last), @endif @endforeach</p>
            </div>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
        <div class="{{ $section }}">
            <h3 class="font-semibold text-gray-900 text-sm">By conservation area</h3>
            <p class="text-xs text-gray-500 mb-4">Occupancy in the period · click an area for its own dashboard</p>
            @if($areaRows->isEmpty())
                <p class="text-sm text-gray-500 py-6 text-center">No area with accommodation in this selection.</p>
            @else
            @php
                $ranked = $areaRows->filter(fn ($r) => $r['rate'] !== null)->sortByDesc('rate');
                $topId = $ranked->count() > 1 && $ranked->first()['rate'] > 0 ? $ranked->first()['area']->id : null;
                $lowId = $ranked->count() > 1 && $ranked->first()['rate'] > 0 ? $ranked->last()['area']->id : null;
            @endphp
            <ul class="space-y-3">
                @foreach($areaRows as $r)
                <li>
                    <a href="{{ route('admin.occupancy.index', array_merge($q, ['area' => $r['area']->id, 'accommodation' => null])) }}" class="block rounded-lg border border-gray-100 p-3 hover:border-forest-300">
                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                            <span class="font-semibold text-gray-900">{{ $r['area']->short_name }}
                                @if($r['area']->id === $topId)<span class="ml-1 text-[11px] font-semibold text-forest-800 bg-forest-50 rounded-full px-2 py-0.5">Highest</span>@endif
                                @if($r['area']->id === $lowId)<span class="ml-1 text-[11px] font-semibold text-gray-700 bg-gray-100 rounded-full px-2 py-0.5">Lowest</span>@endif
                                @if($r['near_full'])<span class="ml-1 text-[11px] font-semibold text-orange-800 bg-orange-50 rounded-full px-2 py-0.5">Near capacity</span>@endif
                            </span>
                            <span class="text-sm font-semibold tabular-nums">{{ $pct($r['rate']) }}</span>
                        </div>
                        <div class="mt-2 h-2 rounded-full bg-gray-100 overflow-hidden" aria-hidden="true"><div class="h-full rounded-full" style="width: {{ min(100, $r['rate'] ?? 0) }}%; background: var(--series-1, #2e7d4f)"></div></div>
                        <p class="mt-2 text-xs text-gray-600 tabular-nums">
                            {{ $r['rooms'] }} rooms · {{ $r['occupied'] }} of {{ $r['operational'] }} room-nights occupied, {{ $r['available'] }} available
                            · next 30 days: {{ $pct($r['future_confirmed']) }} confirmed{{ $r['estimated'] ? ', ' . $pct($r['projected']) . ' forecast' : '' }}
                            @if($r['revenue'] !== null) · {{ $rm($r['revenue']) }}@endif
                        </p>
                    </a>
                </li>
                @endforeach
            </ul>
            @endif
        </div>
        <div class="{{ $section }}">
            <h3 class="font-semibold text-gray-900 text-sm">By accommodation type</h3>
            <p class="text-xs text-gray-500 mb-4">Occupancy in the period</p>
            <x-chart.bars :rows="$typeRows->map(fn ($r) => ['label' => $r['name'], 'sub' => $r['area'], 'value' => $r['rate'] ?? 0, 'tip' => $r['occupied'] . ' of ' . $r['operational'] . ' room-nights · ' . $r['rooms'] . ' rooms'])"
                format="pct" title="Occupancy by accommodation type" empty="No occupied rooms in this period." />
        </div>
    </div>
</section>

{{-- ===== 3. Room availability ===== --}}
@include('admin.occupancy._calendar')

{{-- ===== 4. Forecasting ===== --}}
@include('admin.occupancy._forecast')

{{-- ===== 5. Demand & seasonal analysis ===== --}}
<section id="demand" class="scroll-mt-20 space-y-4" aria-labelledby="demand-h">
    <h2 id="demand-h" class="font-display font-bold text-gray-900 text-lg">Demand & seasonal analysis</h2>
    @if(! $demand['enough'])
        <div class="{{ $section }} text-sm text-gray-600">
            Not enough bookings yet to show demand patterns: {{ $demand['count'] }} of {{ $demand['min'] }} bookings (not cancelled) in the last two years.
            This section fills in by itself as bookings come in.
        </div>
    @else
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
        @include('admin.dashboard._tile', ['label' => 'Average length of stay', 'value' => $demand['avg_stay'] !== null ? $demand['avg_stay'] . ' nights' : '—'])
        @include('admin.dashboard._tile', ['label' => 'Average booking lead time', 'value' => $demand['avg_lead'] !== null ? $demand['avg_lead'] . ' days' : '—', 'note' => 'From booking to arrival'])
        @include('admin.dashboard._tile', ['label' => 'Busiest month', 'value' => $demand['busiest'] ?? '—', 'note' => 'Arrivals, last two years'])
        @include('admin.dashboard._tile', ['label' => 'Bookings analysed', 'value' => number_format($demand['count']), 'note' => 'Not cancelled, last two years'])
    </div>
    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
        <div class="{{ $section }}">
            <h3 class="font-semibold text-gray-900 text-sm">Arrivals by month</h3>
            <p class="text-xs text-gray-500 mb-4">Bookings not cancelled, by month of arrival{{ $demand['has_last_year'] ? ', against the year before' : '' }}</p>
            @php
                $ds = [['name' => 'Last 12 months', 'values' => array_column($demand['months'], 'this'), 'color' => 'var(--series-1)']];
                if ($demand['has_last_year']) { $ds[] = ['name' => 'Year before', 'values' => array_column($demand['months'], 'last'), 'color' => 'var(--series-2)']; }
            @endphp
            <x-chart.line :labels="array_column($demand['months'], 'label')" :series="$ds" title="Arrivals by month" />
        </div>
        <div class="{{ $section }}">
            <h3 class="font-semibold text-gray-900 text-sm">Arrival day of the week</h3>
            <p class="text-xs text-gray-500 mb-4">Which days guests arrive</p>
            <x-chart.bars :rows="$demand['weekdays']" title="Arrivals by day of the week" />
        </div>
        <div class="{{ $section }}">
            <h3 class="font-semibold text-gray-900 text-sm">Most booked conservation areas</h3>
            <p class="text-xs text-gray-500 mb-4">Bookings not cancelled</p>
            <x-chart.bars :rows="$demand['by_area']" title="Bookings by conservation area" />
        </div>
        <div class="{{ $section }}">
            <h3 class="font-semibold text-gray-900 text-sm">Most booked accommodation</h3>
            <p class="text-xs text-gray-500 mb-4">Room bookings not cancelled</p>
            <x-chart.bars :rows="$demand['by_type']" title="Bookings by accommodation type" empty="No room bookings yet." />
        </div>
        <div class="{{ $section }} xl:col-span-2">
            <h3 class="font-semibold text-gray-900 text-sm">Booking pickup</h3>
            <p class="text-xs text-gray-500 mb-4">Share of the rooms finally occupied that were already confirmed this many days before the night (last 12 months)</p>
            <x-chart.bars :rows="$demand['curve']" format="pct" title="Booking pickup curve" empty="Not enough past room bookings to show how far ahead rooms are booked." />
        </div>
    </div>
    @endif
</section>

{{-- ===== 6. Revenue analytics ===== --}}
<section id="revenue" class="scroll-mt-20 space-y-4" aria-labelledby="revenue-h">
    <h2 id="revenue-h" class="font-display font-bold text-gray-900 text-lg">Revenue analytics</h2>
    @if(! $revenueAnalytics)
        <div class="{{ $section }} text-sm text-gray-600">Revenue figures need the financial information permission in every area of this selection.</div>
    @elseif(! $revenueAnalytics['has_data'])
        <div class="{{ $section }} text-sm text-gray-600">No room revenue or payments in the last 12 months yet.</div>
    @else
    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
        <div class="{{ $section }}">
            <h3 class="font-semibold text-gray-900 text-sm">Room-linked revenue and money collected</h3>
            <p class="text-xs text-gray-500 mb-4">Revenue by night stayed (before tax); collected by payment date (all bookings)</p>
            <x-chart.line :labels="array_column($revenueAnalytics['months'], 'label')" format="rm" title="Room-linked revenue and money collected per month"
                :series="[['name' => 'Room-linked revenue', 'values' => array_column($revenueAnalytics['months'], 'room_revenue'), 'color' => 'var(--series-1)'],
                          ['name' => 'Collected', 'values' => array_column($revenueAnalytics['months'], 'collected'), 'color' => 'var(--series-2)']]" />
        </div>
        <div class="{{ $section }}">
            <h3 class="font-semibold text-gray-900 text-sm">ADR and RevPAR</h3>
            <p class="text-xs text-gray-500 mb-4">ADR = room-linked revenue ÷ room-nights sold · RevPAR = room-linked revenue ÷ operational room-nights</p>
            <x-chart.line :labels="array_column($revenueAnalytics['months'], 'label')" format="rm" title="ADR and RevPAR per month"
                :series="[['name' => 'ADR', 'values' => array_column($revenueAnalytics['months'], 'adr'), 'color' => 'var(--series-1)'],
                          ['name' => 'RevPAR', 'values' => array_column($revenueAnalytics['months'], 'revpar'), 'color' => 'var(--series-2)']]" />
        </div>
        <div class="{{ $section }}">
            <h3 class="font-semibold text-gray-900 text-sm">Room-linked revenue by conservation area</h3>
            <p class="text-xs text-gray-500 mb-4">Last 12 months</p>
            <x-chart.bars :rows="$revenueAnalytics['by_area']" format="rm" title="Room-linked revenue by conservation area" />
        </div>
        <div class="{{ $section }}">
            <h3 class="font-semibold text-gray-900 text-sm">Room-linked revenue by accommodation</h3>
            <p class="text-xs text-gray-500 mb-4">Last 12 months</p>
            <x-chart.bars :rows="$revenueAnalytics['by_type']" format="rm" title="Room-linked revenue by accommodation type" />
        </div>
    </div>
    <p class="text-[11px] text-gray-500">Room-linked revenue is the value of bookings that take rooms, spread evenly over their nights, without tax. A package is priced as a whole (room, meals, guiding and activities), so package bookings count at their full package price.</p>
    @endif
</section>

{{-- ===== 7. Insights & alerts ===== --}}
<section id="insights" class="scroll-mt-20 space-y-4" aria-labelledby="insights-h">
    <h2 id="insights-h" class="font-display font-bold text-gray-900 text-lg">Management insights & alerts</h2>
    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
        <div class="{{ $section }}">
            <h3 class="font-semibold text-gray-900 text-sm mb-3">Alerts</h3>
            @php
                $levels = [
                    'critical' => ['Critical', 'bg-red-50 border-red-200 text-red-900', 'exclamation'],
                    'serious' => ['Attention', 'bg-orange-50 border-orange-200 text-orange-900', 'exclamation'],
                    'warning' => ['Watch', 'bg-amber-50 border-amber-200 text-amber-900', 'information'],
                    'info' => ['Opportunity', 'bg-sky-50 border-sky-200 text-sky-900', 'sparkles'],
                ];
            @endphp
            @forelse($alerts as $a)
                @php [$lvl, $cls, $icon] = $levels[$a['level']]; @endphp
                <div class="rounded-lg border p-3 mb-2 text-sm {{ $cls }}">
                    <p class="font-semibold flex items-center gap-1.5"><x-icon :name="$icon" class="w-4 h-4" /> <span class="text-[11px] uppercase tracking-wider">{{ $lvl }}</span> · {{ $a['title'] }}</p>
                    <p class="mt-1">{{ $a['text'] }}</p>
                </div>
            @empty
                <p class="text-sm text-gray-500">No alerts for {{ strtolower($horizon['label']) }}.</p>
            @endforelse
        </div>
        <div class="{{ $section }}">
            <h3 class="font-semibold text-gray-900 text-sm mb-3">Insights</h3>
            @if($insights)
            <ul class="space-y-2 text-sm text-gray-700 list-disc pl-5">
                @foreach($insights as $i)<li>{{ $i }}</li>@endforeach
            </ul>
            @else
                <p class="text-sm text-gray-500">Not enough booking data yet to draw insights. They appear here as room bookings come in.</p>
            @endif

            <details class="mt-5 text-sm" @if($errors->hasAny(['high', 'near_full', 'full', 'low'])) open @endif>
                <summary class="cursor-pointer font-medium text-gray-700">Alert thresholds: high {{ $thresholds['high'] }}%, near full {{ $thresholds['near_full'] }}%, fully booked {{ $thresholds['full'] }}%, low {{ $thresholds['low'] }}%</summary>
                @can('settings.edit')
                <form method="POST" action="{{ route('admin.occupancy.settings') }}" class="mt-3 grid grid-cols-2 sm:grid-cols-4 gap-3 items-end">
                    @csrf
                    @foreach(['high' => 'High demand', 'near_full' => 'Near full', 'full' => 'Fully booked', 'low' => 'Low demand'] as $k => $l)
                    <div>
                        <label class="form-label text-xs" for="th-{{ $k }}">{{ $l }} (%)</label>
                        <input id="th-{{ $k }}" type="number" name="{{ $k }}" min="0" max="100" value="{{ old($k, $thresholds[$k]) }}" class="form-input py-2 text-sm">
                    </div>
                    @endforeach
                    @if($errors->hasAny(['high', 'near_full', 'full', 'low']))
                        <div class="col-span-full text-xs text-red-700">@foreach(['high', 'near_full', 'full', 'low'] as $k)@foreach($errors->get($k) as $e)<p>{{ $e }}</p>@endforeach @endforeach</div>
                    @endif
                    <button type="submit" class="btn-primary py-2 px-4 text-sm col-span-full sm:col-span-1 justify-self-start">Save thresholds</button>
                </form>
                @else
                <p class="mt-2 text-xs text-gray-500">An administrator with the system settings permission can change these.</p>
                @endcan
            </details>
        </div>
    </div>
</section>

{{-- ===== 8. Detailed report ===== --}}
@include('admin.occupancy._report')

<p class="text-xs text-gray-500">How every figure is worked out: docs/occupancy-forecasting.md. Pending bookings are never counted as occupied; forecasts are estimates and are labelled as such.</p>
</div>
@endsection
