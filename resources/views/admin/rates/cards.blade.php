@extends('layouts.admin')

@section('title', 'Rate Cards')
@section('page_title', 'Visitor Rates · Rate Cards')

@section('content')
@php
    $statusClass = ['ACTIVE' => 'bg-green-100 text-green-800', 'DRAFT' => 'bg-amber-100 text-amber-800', 'ARCHIVED' => 'bg-gray-100 text-gray-600'];
    $th = 'text-left px-4 py-3 font-semibold text-gray-600 text-xs uppercase tracking-wide';
@endphp

@include('admin.rates.partials.errors')

<p class="text-gray-500 text-sm mb-5 max-w-3xl">
    Each rate card holds one year's visitor rates. Bookings use the ACTIVE card that covers the visit date.
    To change next year's rates: clone the current card, edit the draft, regenerate package prices, review them, then activate.
</p>

<div class="bg-white rounded-xl border border-gray-200 overflow-hidden mb-6">
    <div class="relative overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    <th class="{{ $th }}">Name</th>
                    <th class="{{ $th }}">Year</th>
                    <th class="{{ $th }}">Valid</th>
                    <th class="{{ $th }}">Status</th>
                    <th class="{{ $th }}">Approved</th>
                    <th class="{{ $th }}"><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($cards as $c)
                <tr class="{{ $selected?->id === $c->id ? 'bg-forest-50/40' : 'hover:bg-gray-50' }} align-top">
                    <td class="px-4 py-3">
                        <a href="{{ route('admin.rates.cards.index', ['card' => $c->id]) }}" class="font-medium text-gray-900 hover:text-forest-700">{{ $c->name }}</a>
                        @if($c->clonedFrom)<div class="text-xs text-gray-500">Cloned from {{ $c->clonedFrom->name }}</div>@endif
                        @if($c->notes)<div class="text-xs text-gray-500">{{ $c->notes }}</div>@endif
                    </td>
                    <td class="px-4 py-3 text-gray-600">{{ $c->year }}</td>
                    <td class="px-4 py-3 text-gray-600 whitespace-nowrap">{{ $c->valid_from->format('d M Y') }} – {{ $c->valid_to->format('d M Y') }}</td>
                    <td class="px-4 py-3"><span class="badge {{ $statusClass[$c->status] }}">{{ $c->status }}</span></td>
                    <td class="px-4 py-3 text-xs text-gray-500">
                        @if($c->approved_at){{ $c->approver?->name ?? '—' }}<br>{{ $c->approved_at->toMalaysia()->format('d M Y H:i') }}@else — @endif
                    </td>
                    <td class="px-4 py-3">
                        <div class="flex flex-wrap gap-x-4 gap-y-2 justify-end" x-data="{ panel: null }">
                            <button type="button" @click="panel = panel === 'clone' ? null : 'clone'" class="text-forest-700 text-xs font-medium hover:underline">Clone</button>
                            @if($c->status !== 'ACTIVE')
                            <button type="button" @click="panel = panel === 'activate' ? null : 'activate'" class="text-forest-700 text-xs font-medium hover:underline">Activate</button>
                            @endif
                            @if($c->status === 'DRAFT')
                            <form method="POST" action="{{ route('admin.rates.cards.destroy', $c) }}" onsubmit="return confirm('Delete the draft “{{ $c->name }}” and all its rates?')">
                                @csrf @method('DELETE')
                                <button class="text-red-600 text-xs font-medium hover:underline">Delete</button>
                            </form>
                            @endif

                            <form x-show="panel === 'clone'" x-cloak method="POST" action="{{ route('admin.rates.cards.clone', $c) }}"
                                  class="w-full mt-2 p-3 rounded-lg bg-gray-50 border border-gray-200 grid grid-cols-2 gap-2 text-left">
                                @csrf
                                <p class="col-span-2 text-xs text-gray-600">Copies every rate into a new DRAFT card. Package prices are regenerated; manual overrides are not copied.</p>
                                <label class="col-span-2 text-xs font-medium text-gray-700">Name
                                    <input name="name" required maxlength="120" class="rate-select w-full mt-1" value="Visitor Rates {{ $c->year + 1 }}"></label>
                                <label class="text-xs font-medium text-gray-700">Year
                                    <input name="year" type="number" required min="2000" max="2100" class="rate-select w-full mt-1" value="{{ $c->year + 1 }}"></label>
                                <label class="text-xs font-medium text-gray-700">Increase all rates by %
                                    <input name="increase_pct" type="number" step="0.01" min="-50" max="100" class="rate-select w-full mt-1" placeholder="0"></label>
                                <label class="text-xs font-medium text-gray-700">Valid from
                                    <input name="valid_from" type="date" required class="rate-select w-full mt-1" value="{{ $c->valid_from->copy()->addYear()->toDateString() }}"></label>
                                <label class="text-xs font-medium text-gray-700">Valid to
                                    <input name="valid_to" type="date" required class="rate-select w-full mt-1" value="{{ $c->valid_to->copy()->addYear()->toDateString() }}"></label>
                                <div class="col-span-2 flex justify-end"><button class="btn-primary text-xs py-1.5 px-4">Create draft</button></div>
                            </form>

                            @if($c->status !== 'ACTIVE')
                            <form x-show="panel === 'activate'" x-cloak method="POST" action="{{ route('admin.rates.cards.activate', $c) }}"
                                  class="w-full mt-2 p-3 rounded-lg bg-amber-50 border border-amber-200 text-left space-y-2">
                                @csrf
                                <p class="text-xs text-amber-900">
                                    Bookings with a visit date from {{ $c->valid_from->format('d M Y') }} to {{ $c->valid_to->format('d M Y') }} will be priced from this card.
                                    Any ACTIVE card overlapping these dates becomes ARCHIVED. Check the package prices first.
                                </p>
                                <label class="flex items-center gap-2 text-xs font-medium text-amber-900">
                                    <input type="checkbox" name="confirm" value="1" required class="w-4 h-4 rounded text-amber-600"> I have reviewed this card and approve it
                                </label>
                                <div class="flex justify-end"><button class="btn-primary text-xs py-1.5 px-4">Activate</button></div>
                            </form>
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="px-4 py-10 text-center text-gray-400">No rate cards yet. Create one below, or run the 2026 seeder.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="grid lg:grid-cols-3 gap-6">
    <form method="POST" action="{{ route('admin.rates.cards.store') }}" class="bg-white rounded-xl border border-gray-200 p-5 space-y-3 self-start">
        @csrf
        <h2 class="font-semibold text-gray-900">New empty card</h2>
        <p class="text-xs text-gray-500">Usually you will clone an existing card instead, which copies all its rates.</p>
        <div><label class="form-label" for="new-name">Name</label><input id="new-name" name="name" required maxlength="120" class="form-input" value="{{ old('name') }}"></div>
        <div><label class="form-label" for="new-year">Year</label><input id="new-year" name="year" type="number" required min="2000" max="2100" class="form-input" value="{{ old('year', now()->year + 1) }}"></div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="form-label" for="new-from">Valid from</label><input id="new-from" name="valid_from" type="date" required class="form-input" value="{{ old('valid_from') }}"></div>
            <div><label class="form-label" for="new-to">Valid to</label><input id="new-to" name="valid_to" type="date" required class="form-input" value="{{ old('valid_to') }}"></div>
        </div>
        <button class="btn-secondary text-sm py-2 px-4">Create draft</button>
    </form>

    <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100">
            <h2 class="font-semibold text-gray-900">Change log{{ $selected ? ': '.$selected->name : '' }}</h2>
            <p class="text-xs text-gray-500">Latest 100 changes to this card, plus booking-type changes (which apply to every card).</p>
        </div>
        <div class="relative overflow-x-auto max-h-[32rem]">
            <table class="w-full text-xs">
                <thead class="bg-gray-50 sticky top-0">
                    <tr>
                        <th class="text-left px-4 py-2 font-semibold text-gray-600">When</th>
                        <th class="text-left px-4 py-2 font-semibold text-gray-600">Who</th>
                        <th class="text-left px-4 py-2 font-semibold text-gray-600">What</th>
                        <th class="text-left px-4 py-2 font-semibold text-gray-600">Old</th>
                        <th class="text-left px-4 py-2 font-semibold text-gray-600">New</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($log as $entry)
                    <tr>
                        <td class="px-4 py-2 whitespace-nowrap text-gray-500">{{ $entry->changed_at?->toMalaysia()->format('d M Y H:i') }}</td>
                        <td class="px-4 py-2 text-gray-700">{{ $entry->user?->name ?? 'System' }}</td>
                        <td class="px-4 py-2 text-gray-700">{{ str_replace('_', ' ', $entry->table_name) }} #{{ $entry->record_id }} · {{ str_replace('_', ' ', $entry->field_name) }}</td>
                        <td class="px-4 py-2 text-gray-500">{{ $entry->old_value ?? '—' }}</td>
                        <td class="px-4 py-2 text-gray-900">{{ $entry->new_value ?? '—' }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-gray-400">No changes recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
