@extends('layouts.admin')

@section('title', 'Booking Types by Area')
@section('page_title', 'Visitor Rates · Booking Types by Area')

@section('content')
@include('admin.rates.partials.errors')

<div class="flex flex-wrap justify-between items-center gap-3 mb-5">
    <p class="text-gray-500 text-sm max-w-2xl">Tick the booking types each conservation area offers. The booking form only shows ticked types. This applies to every rate card.</p>
    <a href="{{ route('admin.areas.create') }}" class="btn-secondary text-sm py-2 px-4">+ Add Area</a>
</div>

<form method="POST" action="{{ route('admin.rates.booking-types.update') }}" data-track-changes class="bg-white rounded-xl border border-gray-200 overflow-hidden max-w-4xl">
    @csrf @method('PUT')
    <div class="relative overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    <th scope="col" class="text-left px-4 py-3 font-semibold text-gray-600 text-xs uppercase tracking-wide">Conservation area</th>
                    @foreach($types as $type)
                    <th scope="col" class="text-center px-4 py-3 font-semibold text-gray-600 text-xs uppercase tracking-wide">{{ $type->name }}</th>
                    @endforeach
                    <th class="px-4 py-3"><span class="sr-only">Edit area</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($areas as $area)
                <tr class="hover:bg-gray-50">
                    <th scope="row" class="text-left px-4 py-3 font-medium text-gray-900">
                        {{ $area->name }} <span class="text-xs text-gray-400 font-normal">{{ $area->code }}</span>
                        @unless($area->is_active)<span class="badge bg-gray-100 text-gray-500 ml-1">Inactive</span>@endunless
                    </th>
                    @foreach($types as $type)
                    @php $on = (bool) ($area->bookingTypes->firstWhere('id', $type->id)?->pivot->is_active ?? false); @endphp
                    <td class="text-center px-4 py-3">
                        <input type="checkbox" name="offers[{{ $area->id }}][{{ $type->id }}]" value="1" @checked($on)
                               aria-label="{{ $area->short_name }} offers {{ $type->name }}" class="w-5 h-5 rounded text-forest-600">
                    </td>
                    @endforeach
                    <td class="px-4 py-3 text-right"><a href="{{ route('admin.areas.edit', $area) }}" class="text-forest-700 text-xs font-medium hover:underline">Edit area</a></td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="flex items-center justify-end gap-3 px-4 py-3 border-t border-gray-100 bg-gray-50/60">
        <span data-unsaved class="hidden text-xs font-medium text-amber-700 mr-auto">Unsaved changes are highlighted.</span>
        <button type="submit" class="btn-primary text-sm py-2 px-5">Save</button>
    </div>
</form>
@include('admin.rates.partials.track-changes')
@endsection
