@extends('admin.rates.print-layout')

@section('title', 'Quotation '.$quotation->quotation_no)

@section('heading')
    <div class="text-lg font-semibold">Quotation</div>
    <div class="text-sm font-medium">{{ $quotation->quotation_no }}</div>
    <div class="text-xs text-gray-600">Date: {{ $quotation->updated_at->toMalaysia()->format('d M Y') }}</div>
@endsection

@section('content')
    @include('admin.rates.quotations._document')
    <p class="mt-8 text-[11px] text-gray-500">Prices in Malaysian Ringgit, based on {{ $quotation->rateCard->name }}. Subject to availability until confirmed.</p>
@endsection
