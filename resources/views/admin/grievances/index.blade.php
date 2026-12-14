@extends('layouts.admin')

@section('title', 'Grievance / Complaints')
@section('page_title', 'Grievance / Complaints')

@php
    $statusBadge = \App\Models\Grievance::STATUS_BADGES;
    $priorityBadge = \App\Models\Grievance::PRIORITY_CLASSES;
    $tz = \App\Services\SystemStatus::DISPLAY_TIMEZONE;
    $sortLink = function (string $key, string $label) use ($sort, $dir) {
        $next = $sort === $key && $dir === 'asc' ? 'desc' : 'asc';
        $url = request()->fullUrlWithQuery(['sort' => $key, 'dir' => $next, 'page' => null]);
        $arrow = $sort === $key ? ($dir === 'asc' ? '▲' : '▼') : '';
        $aria = $sort === $key ? ($dir === 'asc' ? 'ascending' : 'descending') : 'none';

        return ['url' => $url, 'label' => $label, 'arrow' => $arrow, 'aria' => $aria];
    };
    $columns = [
        'reference' => 'Reference', 'name' => 'Complainant', 'subject' => 'Subject', 'category' => 'Category',
        'area' => 'Conservation Area', 'submitted' => 'Submitted', 'officer' => 'Assigned Officer',
        'priority' => 'Priority', 'status' => 'Status',
    ];
    $filtered = collect($f)->filter()->isNotEmpty();
@endphp

@section('content')

<p class="text-sm text-gray-600 mb-5 max-w-3xl">
    Complaints submitted through the website's Grievance / Complaints form. You see the complaints of your conservation areas. Complaints are never deleted: when handling is complete, resolve and then close them.
</p>

{{-- Summary --}}
<div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-6 gap-3 mb-6">
    @foreach($summary as $key => $s)
        @php($active = ($f['status'] ?? null) === $key || ($key === 'total' && ! $f['status']))
        <a href="{{ route('admin.grievances.index', $key === 'total' ? [] : ['status' => $key]) }}"
           class="bg-white rounded-xl border p-4 hover:border-forest-400 transition-colors {{ $active ? 'border-forest-600 ring-1 ring-forest-600' : 'border-gray-200' }}">
            <div class="text-xs text-gray-500">{{ $s['label'] }}</div>
            <div class="text-2xl font-display font-bold text-gray-900 tabular-nums mt-0.5">{{ $s['count'] }}</div>
        </a>
    @endforeach
</div>

{{-- Filters --}}
<form method="GET" class="bg-white rounded-xl border border-gray-200 p-4 mb-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-8 gap-3 items-end">
    <input type="hidden" name="sort" value="{{ $sort }}"><input type="hidden" name="dir" value="{{ $dir }}">
    <div class="sm:col-span-2">
        <label class="form-label text-xs" for="g-q">Search</label>
        <input id="g-q" type="search" name="q" value="{{ $f['q'] }}" placeholder="Reference or complainant name" class="form-input py-2 text-sm">
    </div>
    <div>
        <label class="form-label text-xs" for="g-category">Category</label>
        <select id="g-category" name="category" class="form-input py-2 text-sm">
            <option value="">All categories</option>
            @foreach(\App\Models\Grievance::CATEGORIES as $key => $label)<option value="{{ $key }}" @selected($f['category'] === $key)>{{ $label }}</option>@endforeach
        </select>
    </div>
    <div>
        <label class="form-label text-xs" for="g-area">Conservation area</label>
        <select id="g-area" name="area" class="form-input py-2 text-sm">
            <option value="">All my areas</option>
            @foreach($areas as $a)<option value="{{ $a->id }}" @selected($f['area'] === $a->id)>{{ $a->short_name }}</option>@endforeach
            @if($noAreaVisible)<option value="none" @selected($f['area'] === 'none')>Not area-specific</option>@endif
        </select>
    </div>
    <div>
        <label class="form-label text-xs" for="g-status">Status</label>
        <select id="g-status" name="status" class="form-input py-2 text-sm">
            <option value="">Any status</option>
            <option value="pending" @selected($f['status'] === 'pending')>Pending (under review or awaiting info)</option>
            @foreach(\App\Models\Grievance::STATUSES as $key => $label)<option value="{{ $key }}" @selected($f['status'] === $key)>{{ $label }}</option>@endforeach
        </select>
    </div>
    <div>
        <label class="form-label text-xs" for="g-from">Submitted from</label>
        <input id="g-from" type="date" name="from" value="{{ $f['from'] }}" class="form-input py-2 text-sm">
    </div>
    <div>
        <label class="form-label text-xs" for="g-to">Submitted to</label>
        <input id="g-to" type="date" name="to" value="{{ $f['to'] }}" class="form-input py-2 text-sm">
    </div>
    <div>
        <label class="form-label text-xs" for="g-assigned">Assigned</label>
        <select id="g-assigned" name="assigned" class="form-input py-2 text-sm">
            <option value="">Anyone</option>
            <option value="me" @selected($f['assigned'] === 'me')>Assigned to me</option>
            <option value="none" @selected($f['assigned'] === 'none')>Not assigned</option>
        </select>
    </div>
    <div class="flex gap-2 sm:col-span-2 lg:col-span-4 xl:col-span-8">
        <button type="submit" class="btn-primary py-2 px-4 text-sm">Apply</button>
        @if($filtered)<a href="{{ route('admin.grievances.index') }}" class="btn-secondary py-2 px-4 text-sm">Clear</a>@endif
    </div>
</form>

<section class="bg-white rounded-xl border border-gray-200 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-[13px]">
            <thead class="bg-gray-50 text-xs text-gray-600">
                <tr>
                    @foreach($columns as $key => $label)
                        @php($s = $sortLink($key, $label))
                        <th class="text-left px-3 py-2 font-semibold whitespace-nowrap" aria-sort="{{ $s['aria'] }}">
                            <a href="{{ $s['url'] }}" class="hover:text-gray-900 inline-flex items-center gap-1">{{ $label }} <span class="text-[10px]" aria-hidden="true">{{ $s['arrow'] }}</span></a>
                        </th>
                    @endforeach
                    <th class="text-right px-3 py-2 font-semibold">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                @forelse($grievances as $g)
                <tr class="text-gray-800 align-top {{ $g->status === 'submitted' ? 'bg-amber-50/30' : '' }}">
                    <td class="px-3 py-2.5 whitespace-nowrap"><a href="{{ route('admin.grievances.show', $g) }}" class="font-semibold text-forest-700 hover:underline">{{ $g->reference }}</a></td>
                    <td class="px-3 py-2.5">{{ $g->name }}</td>
                    <td class="px-3 py-2.5 min-w-40 max-w-xs"><span class="line-clamp-2">{{ $g->subject }}</span></td>
                    <td class="px-3 py-2.5 text-xs text-gray-600">{{ $g->category_label }}</td>
                    <td class="px-3 py-2.5 text-xs text-gray-600">{{ $g->area_label }}</td>
                    <td class="px-3 py-2.5 whitespace-nowrap text-xs text-gray-600">{{ $g->created_at->timezone($tz)->format('d M Y') }}<span class="block text-gray-400">{{ $g->created_at->timezone($tz)->format('H:i') }}</span></td>
                    <td class="px-3 py-2.5 text-xs">{!! $g->officer ? e($g->officer->name) : '<span class="text-gray-400">Not assigned</span>' !!}</td>
                    <td class="px-3 py-2.5 text-xs {{ $priorityBadge[$g->priority] ?? '' }}">{{ $g->priority_label }}</td>
                    <td class="px-3 py-2.5"><span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 whitespace-nowrap {{ $statusBadge[$g->status] ?? $statusBadge['closed'] }}">{{ $g->status_label }}</span></td>
                    <td class="px-3 py-2.5 text-right"><a href="{{ route('admin.grievances.show', $g) }}" class="btn-secondary py-1.5 px-3 text-xs">View</a></td>
                </tr>
                @empty
                <tr><td colspan="10" class="px-4 py-12 text-center text-gray-500">
                    @if($filtered)
                        No complaints match these filters. <a href="{{ route('admin.grievances.index') }}" class="text-forest-700 font-medium hover:underline">Clear the filters</a>
                    @else
                        No complaints yet. Complaints submitted on the website's Grievance / Complaints page will appear here.
                    @endif
                </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($grievances->hasPages())<div class="p-4 border-t border-gray-100">{{ $grievances->links() }}</div>@endif
</section>
@endsection
