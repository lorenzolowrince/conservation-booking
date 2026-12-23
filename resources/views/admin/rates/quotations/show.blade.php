@extends('layouts.admin')

@section('title', $quotation->quotation_no)
@section('page_title', 'Quotation '.$quotation->quotation_no)

@section('content')
<div class="flex flex-wrap items-center gap-3 mb-5">
    <a href="{{ route('admin.rates.quotations.index') }}" class="text-sm text-forest-700 hover:underline">← All quotations</a>
    <div class="flex flex-wrap gap-2 sm:ml-auto">
        <a href="{{ route('admin.rates.quotations.show', [$quotation, 'print' => 1]) }}" target="_blank" class="btn-secondary text-sm py-2 px-4">Print / PDF</a>
        <a href="{{ route('admin.rates.quotations.edit', $quotation) }}" class="btn-secondary text-sm py-2 px-4">Edit</a>
        <form method="POST" action="{{ route('admin.rates.quotations.destroy', $quotation) }}" onsubmit="return confirm('Delete quotation {{ $quotation->quotation_no }}?')">
            @csrf @method('DELETE')
            <button class="btn-ghost text-sm text-red-600">Delete</button>
        </form>
    </div>
</div>

<div class="bg-white rounded-xl border border-gray-200 p-6 max-w-4xl">
    <div class="flex flex-wrap justify-between gap-2 mb-6 pb-4 border-b border-gray-100">
        <div>
            <div class="text-lg font-semibold text-gray-900">{{ $quotation->quotation_no }}</div>
            <div class="text-xs text-gray-500">Rates: {{ $quotation->rateCard->name }} · created {{ $quotation->created_at->toMalaysia()->format('d M Y') }}{{ $quotation->creator ? ' by '.$quotation->creator->name : '' }}</div>
        </div>
    </div>
    @include('admin.rates.quotations._document')
</div>
@endsection
