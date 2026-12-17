@extends('layouts.admin')

@section('title', 'Websites & Analytics')
@section('page_title', 'Websites & Analytics')

@section('content')

<div class="flex flex-wrap items-start justify-between gap-4 mb-5">
    <p class="text-sm text-gray-600 max-w-3xl">
        Websites whose visits are counted. Each one has its own tracking ID and its own data; no website can see another's.
        @if($seesAll) You see every website. @else You see the websites you have been given access to. @endif
    </p>
    @can('analytics-website.register')
        <a href="{{ route('admin.websites.create') }}" class="btn-primary py-2 px-4 text-sm">Register website</a>
    @endcan
</div>

<form method="GET" class="flex flex-wrap items-end gap-3 mb-6">
    <div>
        <label class="form-label text-xs" for="w-status">Show</label>
        <select id="w-status" name="status" class="form-input py-2 text-sm">
            <option value="current" @selected($status === 'current')>Current websites</option>
            <option value="archived" @selected($status === 'archived')>Archived</option>
            <option value="all" @selected($status === 'all')>All</option>
        </select>
    </div>
    <div>
        <label class="form-label text-xs" for="w-q">Search</label>
        <input id="w-q" type="search" name="q" value="{{ $search }}" placeholder="Name, address or tracking ID" class="form-input py-2 text-sm w-64">
    </div>
    <button type="submit" class="btn-primary py-2 px-4 text-sm">Apply</button>
    @if(request()->query())<a href="{{ route('admin.websites.index') }}" class="btn-secondary py-2 px-4 text-sm">Clear</a>@endif
</form>

<section class="bg-white rounded-xl border border-gray-200 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs text-gray-600">
                <tr>
                    <th class="text-left px-4 py-2 font-semibold">Website</th>
                    <th class="text-left px-4 py-2 font-semibold">Tracking ID</th>
                    <th class="text-left px-4 py-2 font-semibold">Status</th>
                    <th class="text-right px-4 py-2 font-semibold">Page views, last 7 days</th>
                    <th class="text-left px-4 py-2 font-semibold">Last visit received</th>
                    @unless($seesAll)<th class="text-left px-4 py-2 font-semibold">Your access</th>@endunless
                    <th class="px-4 py-2"><span class="sr-only">Analytics</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($websites as $w)
                <tr class="text-gray-800 hover:bg-gray-50/60">
                    <td class="px-4 py-3">
                        <a href="{{ route('admin.websites.show', $w) }}" class="flex items-center gap-3 group">
                            @if($w->logoUrl())
                                <img src="{{ $w->logoUrl() }}" alt="" class="w-8 h-8 rounded-lg object-contain bg-gray-50 ring-1 ring-gray-200">
                            @else
                                <span class="w-8 h-8 rounded-lg bg-forest-50 text-forest-700 font-semibold flex items-center justify-center ring-1 ring-forest-100" aria-hidden="true">{{ mb_strtoupper(mb_substr($w->name, 0, 1)) }}</span>
                            @endif
                            <span class="min-w-0">
                                <span class="block font-semibold text-gray-900 group-hover:text-forest-700">{{ $w->name }}@if($w->is_own_site) <span class="ml-1 text-[11px] font-medium text-forest-700 bg-forest-50 rounded px-1.5 py-0.5">This site</span>@endif</span>
                                <span class="block text-xs text-gray-500 truncate max-w-xs">{{ preg_replace('#^https?://#', '', $w->url) }}</span>
                            </span>
                        </a>
                    </td>
                    <td class="px-4 py-3 font-mono text-xs text-gray-700 whitespace-nowrap">{{ $w->tracking_id }}</td>
                    <td class="px-4 py-3 whitespace-nowrap">@include('admin.analytics.websites._status', ['website' => $w])</td>
                    <td class="px-4 py-3 text-right tabular-nums">{{ number_format($w->views_7d) }}</td>
                    <td class="px-4 py-3 text-gray-600 whitespace-nowrap">{{ $w->last_event_at ? $w->last_event_at->diffForHumans() : 'Never' }}</td>
                    @unless($seesAll)<td class="px-4 py-3 text-gray-600 whitespace-nowrap">{{ \App\Analytics\Access\WebsiteAccess::ROLES[$roles[$w->id] ?? ''] ?? '—' }}</td>@endunless
                    <td class="px-4 py-3 text-right whitespace-nowrap"><a href="{{ route('admin.websites.analytics', $w) }}" class="text-sm font-medium text-forest-700 hover:underline">Analytics<span class="sr-only"> for {{ $w->name }}</span></a></td>
                </tr>
                @empty
                <tr>
                    <td colspan="7" class="px-4 py-10 text-center text-gray-500">
                        @if($search !== '' || $status !== 'current')
                            No websites match.
                        @elseif($seesAll)
                            No websites registered yet.
                        @else
                            No websites have been shared with you yet. A central administrator can give you access.
                        @endif
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

@endsection
