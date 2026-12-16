@extends('layouts.admin')

@section('title', 'Quotations')
@section('page_title', 'Visitor Rates · Quotations')

@section('content')
@include('admin.partials.area-filter')
@php $th = 'text-left px-4 py-3 font-semibold text-gray-600 text-xs uppercase tracking-wide'; @endphp
<div class="flex flex-wrap justify-between items-center gap-3 mb-5">
    <form method="GET" class="flex gap-2">
        <label for="q" class="sr-only">Search quotations</label>
        <input id="q" name="q" value="{{ request('q') }}" placeholder="Quotation no. or client" class="rate-select w-64">
        <button class="btn-ghost text-sm py-1.5 px-3 ring-1 ring-gray-300">Search</button>
    </form>
    <a href="{{ route('admin.rates.quotations.create') }}" class="btn-primary text-sm py-2 px-4">+ New quotation</a>
</div>

<div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
    <div class="relative overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    <th class="{{ $th }}">No.</th><th class="{{ $th }}">Client</th><th class="{{ $th }}">Area</th>
                    <th class="{{ $th }}">Arrival</th><th class="{{ $th }}">Category</th><th class="{{ $th }}">Pax</th>
                    <th class="{{ $th }} text-right">Total RM</th><th class="{{ $th }} text-right">Balance RM</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($quotations as $q)
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-3"><a href="{{ route('admin.rates.quotations.show', $q) }}" class="font-medium text-forest-700 hover:underline">{{ $q->quotation_no }}</a></td>
                    <td class="px-4 py-3 text-gray-900">{{ $q->client_name }}</td>
                    <td class="px-4 py-3 text-gray-500 text-xs">{{ $q->conservationArea->short_name }}</td>
                    <td class="px-4 py-3 text-gray-600 whitespace-nowrap">{{ $q->arrival_date->format('d M Y') }} · {{ $q->nights }}N</td>
                    <td class="px-4 py-3 text-gray-600">{{ str_replace('_', ' ', $q->visitorCategory->code) }}</td>
                    <td class="px-4 py-3 text-gray-600">{{ $q->adults + $q->children }}</td>
                    <td class="px-4 py-3 text-right tabular-nums font-medium">{{ number_format($q->total, 2) }}</td>
                    <td class="px-4 py-3 text-right tabular-nums">{{ number_format($q->balance, 2) }}</td>
                </tr>
                @empty
                <tr><td colspan="8" class="px-4 py-10 text-center text-gray-400">No quotations yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($quotations->hasPages())<div class="p-4 border-t border-gray-100">{{ $quotations->links() }}</div>@endif
</div>
@endsection
