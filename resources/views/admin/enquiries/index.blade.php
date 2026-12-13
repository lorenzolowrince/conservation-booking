@extends('layouts.admin')

@section('title', 'Enquiries')
@section('page_title', 'Enquiries')

@php
    $badge = [
        'new' => 'bg-amber-50 text-amber-800 ring-amber-200',
        'in_progress' => 'bg-sky-50 text-sky-800 ring-sky-200',
        'closed' => 'bg-gray-100 text-gray-600 ring-gray-200',
    ];
    $types = config('site.enquiry_types');
@endphp

@section('content')

<p class="text-sm text-gray-600 mb-5 max-w-3xl">
    Enquiries sent from the website's “Plan Your Journey” / “Make an Enquiry” form. The visitor gets an acknowledgement email; replying to the alert email writes to them directly. Set the status here so the team knows who is handling what.
</p>

<div class="grid grid-cols-3 gap-3 mb-6 max-w-2xl">
    @foreach(\App\Models\Enquiry::STATUSES as $key => $label)
        <a href="{{ route('admin.enquiries.index', ['status' => $key]) }}"
           class="bg-white rounded-xl border p-4 hover:border-forest-400 transition-colors {{ $status === $key ? 'border-forest-600 ring-1 ring-forest-600' : 'border-gray-200' }}">
            <div class="text-xs text-gray-500">{{ $label }}</div>
            <div class="text-2xl font-display font-bold text-gray-900 tabular-nums mt-0.5">{{ (int) ($counts[$key] ?? 0) }}</div>
        </a>
    @endforeach
</div>

<form method="GET" class="flex flex-wrap items-end gap-3 mb-6">
    <div>
        <label class="form-label text-xs" for="e-status">Status</label>
        <select id="e-status" name="status" class="form-input py-2 text-sm">
            <option value="open" @selected($status === 'open')>Open (new and in progress)</option>
            @foreach(\App\Models\Enquiry::STATUSES as $key => $label)<option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>@endforeach
            <option value="all" @selected($status === 'all')>All</option>
        </select>
    </div>
    <div>
        <label class="form-label text-xs" for="e-type">Type of enquiry</label>
        <select id="e-type" name="type" class="form-input py-2 text-sm">
            <option value="">Any type</option>
            @foreach($types as $key => $label)<option value="{{ $key }}" @selected($type === $key)>{{ $label }}</option>@endforeach
        </select>
    </div>
    <div>
        <label class="form-label text-xs" for="e-q">Search</label>
        <input id="e-q" type="search" name="q" value="{{ $search }}" placeholder="Reference, name, email, phone" class="form-input py-2 text-sm w-64">
    </div>
    <button type="submit" class="btn-primary py-2 px-4 text-sm">Apply</button>
    @if(request()->query())<a href="{{ route('admin.enquiries.index') }}" class="btn-secondary py-2 px-4 text-sm">Clear</a>@endif
</form>

<section class="bg-white rounded-xl border border-gray-200 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs text-gray-600">
                <tr>
                    <th class="text-left px-4 py-2 font-semibold">Received</th>
                    <th class="text-left px-4 py-2 font-semibold">Enquiry</th>
                    <th class="text-left px-4 py-2 font-semibold">From</th>
                    <th class="text-left px-4 py-2 font-semibold">Destination / date</th>
                    <th class="text-right px-4 py-2 font-semibold">Visitors</th>
                    <th class="text-left px-4 py-2 font-semibold">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                @forelse($enquiries as $e)
                <tr class="text-gray-800 {{ $e->status === 'new' ? 'bg-amber-50/30' : '' }}">
                    <td class="px-4 py-2.5 whitespace-nowrap text-xs text-gray-600">{{ $e->created_at->timezone(\App\Services\SystemStatus::DISPLAY_TIMEZONE)->format('d M Y H:i') }}</td>
                    <td class="px-4 py-2.5">
                        <a href="{{ route('admin.enquiries.show', $e) }}" class="font-semibold text-forest-700 hover:underline">{{ $e->reference }}</a>
                        <span class="block text-xs text-gray-500">{{ $e->type_label }}</span>
                    </td>
                    <td class="px-4 py-2.5">{{ $e->name }}<span class="block text-xs text-gray-500">{{ $e->nationality }}</span></td>
                    <td class="px-4 py-2.5">{{ $e->destination }}<span class="block text-xs text-gray-500">{{ $e->travel_date?->format('d M Y') ?? 'No date given' }}</span></td>
                    <td class="px-4 py-2.5 text-right tabular-nums">{{ $e->visitors }}</td>
                    <td class="px-4 py-2.5">
                        <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 {{ $badge[$e->status] ?? $badge['closed'] }}">{{ $e->status_label }}</span>
                        @if($e->handler)<span class="block text-xs text-gray-500 mt-0.5">{{ $e->handler->name }}</span>@endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="px-4 py-10 text-center text-gray-500">No enquiries for this selection.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($enquiries->hasPages())<div class="p-4 border-t border-gray-100">{{ $enquiries->links() }}</div>@endif
</section>
@endsection
