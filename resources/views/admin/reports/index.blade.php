@extends('layouts.admin')

@section('title', 'Reports & Analytics')
@section('page_title', 'Reports & Analytics')

@section('content')

@include('admin.dashboard._filters')

<div class="flex flex-wrap items-center justify-between gap-3 mb-6">
    <p class="text-sm text-gray-600">
        {{ $filter->periodLabel() }} · {{ $meta['areas'] }}
        @if($meta['finance_note'])<span class="block text-xs text-gray-500">{{ $meta['finance_note'] }}</span>@endif
    </p>
    @can('reports.export')
    <div class="flex gap-2">
        @foreach(['xlsx' => 'Excel', 'pdf' => 'PDF', 'csv' => 'CSV'] as $fmt => $label)
        <a href="{{ route('admin.reports.export', request()->only(['period', 'from', 'to', 'area', 'status', 'package', 'accommodation']) + ['format' => $fmt]) }}"
           class="btn-secondary py-2 px-3 text-sm">Export {{ $label }}</a>
        @endforeach
    </div>
    @endcan
</div>

<section class="mb-8" aria-labelledby="sum-h">
    <h2 id="sum-h" class="font-display font-bold text-gray-900 mb-3">Reservations</h2>
    <div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-6 gap-3">
        @include('admin.dashboard._tile', ['label' => 'Total', 'value' => number_format($kpis['reservations'])])
        @include('admin.dashboard._tile', ['label' => 'Pending', 'value' => number_format($kpis['pending'])])
        @include('admin.dashboard._tile', ['label' => 'Confirmed', 'value' => number_format($kpis['confirmed'])])
        @include('admin.dashboard._tile', ['label' => 'Completed', 'value' => number_format($kpis['completed'])])
        @include('admin.dashboard._tile', ['label' => 'Cancelled', 'value' => number_format($kpis['cancelled'])])
        @include('admin.dashboard._tile', ['label' => 'Upcoming', 'value' => number_format($kpis['upcoming']), 'note' => 'Arriving from today'])
    </div>
</section>

@include('admin.dashboard._finance', ['finance' => $finance])

<div class="grid grid-cols-1 xl:grid-cols-2 gap-4 mb-8">
    @if($byArea->count() > 1)
    <section class="bg-white rounded-xl border border-gray-200 p-5">
        <h2 class="font-semibold text-gray-900 text-sm mb-4">Reservations by conservation area</h2>
        <x-chart.bars :rows="$byArea" title="Reservations by conservation area" />
    </section>
    @endif
    <section class="bg-white rounded-xl border border-gray-200 p-5">
        <h2 class="font-semibold text-gray-900 text-sm mb-4">Booking status</h2>
        <x-chart.bars :rows="$byStatus" title="Bookings by status" />
    </section>
    <section class="bg-white rounded-xl border border-gray-200 p-5">
        <h2 class="font-semibold text-gray-900 text-sm">Monthly booking trend</h2>
        <p class="text-xs text-gray-500 mb-4">Bookings by month of arrival</p>
        <x-chart.line :labels="array_column($monthly['months'], 'label')" title="Bookings per month of arrival"
            :series="[['name' => 'Bookings', 'values' => array_column($monthly['months'], 'bookings'), 'color' => 'var(--series-1)']]" />
    </section>
    @if($finance)
    <section class="bg-white rounded-xl border border-gray-200 p-5">
        <h2 class="font-semibold text-gray-900 text-sm">Booking value and money collected per month</h2>
        <p class="text-xs text-gray-500 mb-4">Value by month of arrival; collected by payment date</p>
        <x-chart.line :labels="array_column($monthly['months'], 'label')" format="rm" title="Booking value and money collected per month"
            :series="[
                ['name' => 'Booking value', 'values' => array_column($monthly['months'], 'value'), 'color' => 'var(--series-1)'],
                ['name' => 'Collected', 'values' => array_column($monthly['months'], 'collected'), 'color' => 'var(--series-2)'],
            ]" />
    </section>
    @endif
    <section class="bg-white rounded-xl border border-gray-200 p-5">
        <h2 class="font-semibold text-gray-900 text-sm">Accommodation occupancy</h2>
        <p class="text-xs text-gray-500 mb-4">{{ $filter->from ? $filter->periodLabel() : 'This month' }} · share of unit-nights booked</p>
        <x-chart.bars :rows="$occupancy->map(fn ($r) => ['label' => $r['label'], 'sub' => $r['area'], 'value' => $r['value'], 'tip' => $r['used'] . ' of ' . $r['offered'] . ' unit-nights'])" format="pct" title="Accommodation occupancy" />
    </section>
    <section class="bg-white rounded-xl border border-gray-200 p-5">
        <h2 class="font-semibold text-gray-900 text-sm">Package popularity</h2>
        <p class="text-xs text-gray-500 mb-4">Bookings not cancelled</p>
        <x-chart.bars :rows="$popularity->map(fn ($r) => ['label' => $r['label'], 'sub' => $r['area'], 'value' => $r['value'], 'tip' => $r['guests'] . ' guests'])" title="Package popularity" />
    </section>
    @if($finance && $revenueByArea->count() > 1)
    <section class="bg-white rounded-xl border border-gray-200 p-5 xl:col-span-2">
        <h2 class="font-semibold text-gray-900 text-sm mb-4">Revenue by conservation area</h2>
        <x-chart.pair-bars :rows="$revenueByArea" title="Booking value and money collected by conservation area" />
    </section>
    @endif
</div>

@foreach(['Revenue by accommodation', 'Revenue by package', 'Payments by method', 'Website bookings by channel', 'Upcoming reservations'] as $title)
    @isset($tables[$title])
    <section class="bg-white rounded-xl border border-gray-200 mb-6">
        <div class="p-5 border-b border-gray-100"><h2 class="font-display font-bold text-gray-900">{{ $title }}</h2></div>
        @include('admin.reports._table', ['head' => $tables[$title][0], 'rows' => $tables[$title][1], 'numeric' => match ($title) {
            'Upcoming reservations' => 6, 'Payments by method', 'Website bookings by channel' => 1, default => 2 }])
    </section>
    @endisset
@endforeach

@endsection
