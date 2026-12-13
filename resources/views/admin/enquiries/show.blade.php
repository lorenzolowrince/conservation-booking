@extends('layouts.admin')

@section('title', 'Enquiry ' . $enquiry->reference)
@section('page_title', 'Enquiry: ' . $enquiry->reference)

@php
    $tz = \App\Services\SystemStatus::DISPLAY_TIMEZONE;
    $badge = [
        'new' => 'bg-amber-50 text-amber-800 ring-amber-200',
        'in_progress' => 'bg-sky-50 text-sky-800 ring-sky-200',
        'closed' => 'bg-gray-100 text-gray-600 ring-gray-200',
    ];
    $replySubject = 'Re: Your enquiry ' . $enquiry->reference . ' (' . $enquiry->type_label . ')';
@endphp

@section('content')

<a href="{{ route('admin.enquiries.index') }}" class="inline-flex items-center gap-1.5 text-sm text-forest-700 hover:underline mb-5">
    <x-icon name="arrow-left" class="w-4 h-4" /> All enquiries
</a>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="lg:col-span-2 space-y-6">
        <section class="bg-white rounded-xl border border-gray-200 p-6">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
                <h2 class="font-display font-bold text-gray-900">{{ $enquiry->type_label }}</h2>
                <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold ring-1 {{ $badge[$enquiry->status] ?? $badge['closed'] }}">{{ $enquiry->status_label }}</span>
            </div>
            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                @foreach([
                    'Full name' => $enquiry->name,
                    'Nationality' => $enquiry->nationality,
                    'Preferred destination' => $enquiry->destination,
                    'Preferred travel date' => $enquiry->travel_date?->format('D, d M Y') ?? 'Not given',
                    'Number of visitors' => $enquiry->visitors,
                    'Received' => $enquiry->created_at->timezone($tz)->format('d M Y H:i'),
                ] as $label => $value)
                <div>
                    <dt class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">{{ $label }}</dt>
                    <dd class="font-semibold text-gray-900 break-words">{{ $value }}</dd>
                </div>
                @endforeach
                <div>
                    <dt class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">Email</dt>
                    <dd><a href="mailto:{{ $enquiry->email }}?subject={{ rawurlencode($replySubject) }}" class="font-semibold text-forest-700 hover:underline break-all">{{ $enquiry->email }}</a></dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">Contact number</dt>
                    <dd><a href="tel:{{ preg_replace('/[^+\d]/', '', $enquiry->phone) }}" class="font-semibold text-forest-700 hover:underline">{{ $enquiry->phone }}</a></dd>
                </div>
            </dl>

            <div class="mt-5 pt-5 border-t border-gray-100">
                <div class="text-xs text-gray-400 uppercase tracking-wide mb-1">Message</div>
                @if($enquiry->message)
                    <div class="text-gray-800 text-sm bg-gray-50 rounded-lg p-3 whitespace-pre-line break-words">{{ $enquiry->message }}</div>
                @else
                    <p class="text-sm text-gray-500">No message.</p>
                @endif
            </div>

            <div class="mt-5 flex flex-wrap gap-2">
                <a href="mailto:{{ $enquiry->email }}?subject={{ rawurlencode($replySubject) }}" class="btn-primary py-2 px-4 text-sm"><x-icon name="mail" class="w-4 h-4" /> Reply by email</a>
                @can('bookings.create')
                    <a href="{{ route('admin.bookings.create') }}" class="btn-secondary py-2 px-4 text-sm"><x-icon name="calendar" class="w-4 h-4" /> Create a booking</a>
                @endcan
            </div>
        </section>

        <section class="bg-white rounded-xl border border-gray-200 p-6">
            <h2 class="font-display font-bold text-gray-900 mb-4">History</h2>
            <ol class="space-y-3 text-sm">
                @forelse($history as $h)
                    <li class="flex gap-3">
                        <span class="text-xs text-gray-500 whitespace-nowrap w-32 shrink-0 pt-0.5">{{ $h->created_at->timezone($tz)->format('d M Y H:i') }}</span>
                        <span class="text-gray-800">{{ $h->description }} @if($h->user)<span class="text-gray-500">({{ $h->user->name }})</span>@endif</span>
                    </li>
                @empty
                    <li class="text-gray-500">No history.</li>
                @endforelse
            </ol>
        </section>
    </div>

    <aside class="space-y-6">
        @can('enquiries.edit')
        <form method="POST" action="{{ route('admin.enquiries.update', $enquiry) }}" class="bg-white rounded-xl border border-gray-200 p-6">
            @csrf @method('PATCH')
            <h2 class="font-display font-bold text-gray-900 mb-4">Handling</h2>
            <label for="en-status" class="form-label">Status</label>
            <select id="en-status" name="status" class="form-input">
                @foreach(\App\Models\Enquiry::STATUSES as $key => $label)
                    <option value="{{ $key }}" @selected(old('status', $enquiry->status) === $key)>{{ $label }}</option>
                @endforeach
            </select>
            @error('status')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror

            <label for="en-note" class="form-label mt-4">Team note <span class="font-normal text-gray-500">(not shown to the visitor)</span></label>
            <textarea id="en-note" name="staff_note" rows="5" maxlength="5000" class="form-input" placeholder="e.g. Quoted 3D2N package by email on 15 Dec.">{{ old('staff_note', $enquiry->staff_note) }}</textarea>
            @error('staff_note')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror

            <button type="submit" class="btn-primary w-full justify-center mt-4">Save</button>
            @if($enquiry->handler)
                <p class="text-xs text-gray-500 mt-3">Last updated by {{ $enquiry->handler->name }}, {{ $enquiry->handled_at?->timezone($tz)->format('d M Y H:i') }}.</p>
            @endif
        </form>
        @else
            @if($enquiry->staff_note)
            <section class="bg-white rounded-xl border border-gray-200 p-6">
                <h2 class="font-display font-bold text-gray-900 mb-2">Team note</h2>
                <p class="text-sm text-gray-700 whitespace-pre-line">{{ $enquiry->staff_note }}</p>
            </section>
            @endif
        @endcan

        @can('enquiries.delete')
        <form method="POST" action="{{ route('admin.enquiries.destroy', $enquiry) }}" class="bg-white rounded-xl border border-red-100 p-6"
              onsubmit="return confirm('Delete enquiry {{ $enquiry->reference }}? This cannot be undone.')">
            @csrf @method('DELETE')
            <h2 class="font-display font-bold text-gray-900 mb-1">Delete</h2>
            <p class="text-xs text-gray-500 mb-3">For spam or duplicates. Genuine enquiries are better closed, so the record stays.</p>
            <button type="submit" class="btn-secondary w-full justify-center text-red-700">Delete enquiry</button>
        </form>
        @endcan
    </aside>
</div>
@endsection
