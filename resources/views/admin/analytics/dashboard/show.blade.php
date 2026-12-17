@extends('layouts.admin')

@section('title', $website->name.' — '.\App\Analytics\Http\Admin\DashboardController::TABS[$tab].' — Analytics')
@section('page_title', 'Websites & Analytics')

@php
    use App\Analytics\Http\Admin\DashboardController;
    use App\Analytics\Reports\Period;
    use App\Analytics\Reports\Report;

    $keep = $period->query() + $report->filters;
    // Link to a tab (or this one) keeping the period and filters; $change adds or removes (null) query values.
    $link = fn (?string $to = null, array $change = []) => route('admin.websites.analytics', ['website' => $website, 'tab' => ($to ?? $tab) === 'overview' ? null : ($to ?? $tab)] + array_filter(array_merge($keep, $change), fn ($v) => $v !== null));
    $num = fn ($v) => $v === null ? '—' : number_format((float) $v);
    $pct = fn ($v, $dp = 1) => $v === null ? '—' : number_format((float) $v, $dp).'%';
    $dur = function ($s) {
        if ($s === null) { return '—'; }
        $s = (int) round($s);
        return $s >= 3600 ? intdiv($s, 3600).'h '.str_pad((string) intdiv($s % 3600, 60), 2, '0', STR_PAD_LEFT).'m'
            : ($s >= 60 ? intdiv($s, 60).'m '.str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT).'s' : $s.'s');
    };
    $tz = str_replace('_', ' ', $period->timezone);
@endphp

@section('content')
<a href="{{ route('admin.websites.index') }}" class="text-sm text-forest-700 hover:underline">&larr; Websites</a>

{{-- Header: which website, and switch to another --}}
<div class="mt-3 mb-5 flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-3 min-w-0">
        @if($website->logoUrl())
            <img src="{{ $website->logoUrl() }}" alt="" class="w-11 h-11 rounded-lg object-contain bg-white ring-1 ring-gray-200">
        @else
            <span class="w-11 h-11 rounded-lg bg-forest-50 text-forest-700 text-lg font-semibold flex items-center justify-center ring-1 ring-forest-100" aria-hidden="true">{{ mb_strtoupper(mb_substr($website->name, 0, 1)) }}</span>
        @endif
        <div class="min-w-0">
            <h2 class="text-xl font-display font-bold text-gray-900 truncate">{{ $website->name }}</h2>
            <div class="flex flex-wrap items-center gap-2 text-sm">
                @include('admin.analytics.websites._status')
                <a href="{{ route('admin.websites.show', $website) }}" class="text-forest-700 hover:underline">{{ $canEdit ? 'Settings & installation' : 'Website details' }}</a>
            </div>
        </div>
    </div>
    @if($switchTo->count() > 1)
    <div>
        <label for="switch-site" class="form-label text-xs">Website</label>
        <select id="switch-site" class="form-input py-2 text-sm max-w-[16rem]"
                x-data x-on:change="window.location = $event.target.value">
            @foreach($switchTo as $w)
            <option value="{{ route('admin.websites.analytics', ['website' => $w, 'tab' => $tab === 'overview' ? null : $tab] + $period->query()) }}" @selected($w->id === $website->id)>
                {{ $w->name }}{{ $w->archived_at ? ' (archived)' : '' }}
            </option>
            @endforeach
        </select>
    </div>
    @endif
</div>

{{-- Sections --}}
<nav class="mb-5 -mx-1 overflow-x-auto" aria-label="Analytics sections">
    <ul class="flex gap-1 border-b border-gray-200 min-w-max px-1">
        @foreach(DashboardController::TABS as $key => $label)
        <li>
            <a href="{{ $link($key) }}" @if($key === $tab) aria-current="page" @endif
               @class(['inline-flex items-center gap-1.5 px-3 py-2 text-sm font-medium border-b-2 -mb-px whitespace-nowrap',
                       'border-forest-600 text-forest-800' => $key === $tab,
                       'border-transparent text-gray-600 hover:text-gray-900 hover:border-gray-300' => $key !== $tab])>
                @if($key === 'live')<span class="w-2 h-2 rounded-full bg-forest-600" aria-hidden="true"></span>@endif
                {{ $label }}
            </a>
        </li>
        @endforeach
    </ul>
</nav>

@if($tab !== 'live')
{{-- Date range and filters: one row above everything they change --}}
<form method="GET" action="{{ $link() }}" class="flex flex-wrap items-end gap-3 mb-3" x-data="{ period: @js($period->key) }">
    <div>
        <label class="form-label text-xs" for="f-period">Dates</label>
        <select id="f-period" name="period" class="form-input py-2 text-sm" x-model="period"
                x-on:change="if (period !== 'custom') $el.form.requestSubmit()">
            @foreach(Period::PRESETS as $key => $label)
            <option value="{{ $key }}" @selected($period->key === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <template x-if="period === 'custom'">
        <div class="flex items-end gap-2">
            <div><label class="form-label text-xs" for="f-from">From</label><input id="f-from" type="date" name="from" required value="{{ $period->start->format('Y-m-d') }}" class="form-input py-2 text-sm"></div>
            <div><label class="form-label text-xs" for="f-to">To</label><input id="f-to" type="date" name="to" required value="{{ $period->end->subDay()->format('Y-m-d') }}" class="form-input py-2 text-sm"></div>
            <button type="submit" class="btn-primary py-2 px-4 text-sm">Show</button>
        </div>
    </template>
    @foreach($report->filters as $key => $value)
        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
    @endforeach
    <noscript><button type="submit" class="btn-secondary py-2 px-4 text-sm">Show</button></noscript>
</form>

<div class="mb-6 flex flex-wrap items-center gap-x-3 gap-y-2 text-sm text-gray-600">
    <span><strong class="font-semibold text-gray-900">{{ $period->label() }}</strong>
        <span class="text-gray-500">· compared with {{ $period->previousLabel() }} · times in {{ $tz }}</span></span>
    @foreach($report->filters as $key => $value)
    <a href="{{ $link(null, [$key => null]) }}" class="inline-flex items-center gap-1.5 rounded-full bg-forest-50 text-forest-800 ring-1 ring-forest-200 px-2.5 py-0.5 text-xs font-medium hover:bg-forest-100"
       aria-label="Remove filter {{ Report::FILTERS[$key] }}: {{ $report->filterLabel($key, $value) }}">
        {{ Report::FILTERS[$key] }}: {{ $report->filterLabel($key, $value) }}
        <svg class="w-3 h-3" viewBox="0 0 12 12" aria-hidden="true"><path d="M3 3l6 6M9 3l-6 6" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
    </a>
    @endforeach
    @if(count($report->filters) > 1)
    <a href="{{ $link(null, array_fill_keys(array_keys($report->filters), null)) }}" class="text-xs text-forest-700 hover:underline">Clear filters</a>
    @endif
</div>
@endif

@if($website->last_event_at === null)
<div class="mb-6 rounded-xl border border-gray-200 bg-gray-50 p-4 text-sm text-gray-700">
    No visits have been received from this website yet. Once the tracking snippet is on its pages, figures appear here within seconds of the first visit.
    <a href="{{ route('admin.websites.show', $website) }}" class="text-forest-700 font-medium hover:underline">See installation</a>
</div>
@endif

@include('admin.analytics.dashboard._'.$tab)
@endsection
