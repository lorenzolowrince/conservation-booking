@extends('layouts.admin')

@section('title', 'Activities')
@section('page_title', 'Activities Management')

@section('content')
<div class="flex flex-wrap justify-between items-end gap-3 mb-5">
    <form method="GET" class="flex items-end gap-2">
        @if($areas->count() > 1)
        <div>
            <label class="form-label text-xs" for="a-area">Conservation area</label>
            <select id="a-area" name="area" class="form-input py-2 text-sm" onchange="this.form.submit()">
                <option value="">All my areas</option>
                @foreach($areas as $a)<option value="{{ $a->id }}" @selected((string) request('area') === (string) $a->id)>{{ $a->short_name }}</option>@endforeach
            </select>
        </div>
        <noscript><button class="btn-secondary py-2 px-3 text-sm">Show</button></noscript>
        @endif
    </form>
    @can('activities.create')
    <a href="{{ route('admin.activities.create', ['area' => request('area')]) }}" class="btn-primary text-sm py-2 px-4">+ Add activity</a>
    @endcan
</div>
<p class="text-sm text-gray-600 mb-4 max-w-3xl">Activities appear on the area's public page when they are active. Enter only activities the area really offers. An activity linked to a rate-card add-on always shows that add-on's current price.</p>

<div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200 text-xs text-gray-600">
                <tr>
                    <th class="text-left px-4 py-3 font-semibold uppercase tracking-wide">Activity</th>
                    <th class="text-left px-4 py-3 font-semibold uppercase tracking-wide">Area</th>
                    <th class="text-left px-4 py-3 font-semibold uppercase tracking-wide">Duration</th>
                    <th class="text-left px-4 py-3 font-semibold uppercase tracking-wide">Group size</th>
                    <th class="text-right px-4 py-3 font-semibold uppercase tracking-wide">Price (Malaysian)</th>
                    <th class="text-left px-4 py-3 font-semibold uppercase tracking-wide">Status</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50" style="font-variant-numeric: tabular-nums">
                @forelse($activities as $act)
                @php $price = $act->price(); @endphp
                <tr>
                    <td class="px-4 py-3">
                        <span class="font-medium text-gray-900">{{ $act->name }}</span>
                        @if($act->schedule)<span class="block text-xs text-gray-500">{{ $act->schedule }}</span>@endif
                    </td>
                    <td class="px-4 py-3 text-gray-600">{{ $act->conservationArea?->short_name }}</td>
                    <td class="px-4 py-3 text-gray-600">{{ $act->durationLabel() ?? '—' }}</td>
                    <td class="px-4 py-3 text-gray-600">{{ $act->capacityLabel() ?? '—' }}</td>
                    <td class="px-4 py-3 text-right whitespace-nowrap">
                        @if($price && $price['malaysian'] !== null)
                            RM {{ number_format($price['malaysian'], 2) }} <span class="text-xs text-gray-500">{{ $price['unit'] }}</span>
                        @else — @endif
                        @if($price['from_rate_card'] ?? false)<span class="block text-[11px] text-gray-500">From rate card ({{ $act->add_on_code }})</span>
                        @elseif($act->add_on_code)<span class="block text-[11px] text-amber-700">Add-on {{ $act->add_on_code }} not on today's card</span>@endif
                    </td>
                    <td class="px-4 py-3">
                        <span class="badge {{ $act->is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">{{ $act->is_active ? 'Active' : 'Hidden' }}</span>
                    </td>
                    <td class="px-4 py-3 text-right whitespace-nowrap">
                        @can('activities.edit', $act)<a href="{{ route('admin.activities.edit', $act) }}" class="text-forest-700 text-xs font-medium hover:underline">Edit</a>@endcan
                        @can('activities.delete', $act)
                        <form action="{{ route('admin.activities.destroy', $act) }}" method="POST" class="inline ml-2" onsubmit="return confirm('Delete {{ addslashes($act->name) }}? To take it off the website for now, edit it and untick Active instead.')">
                            @csrf @method('DELETE')
                            <button type="submit" class="text-red-600 text-xs font-medium hover:underline">Delete</button>
                        </form>
                        @endcan
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" class="px-4 py-10 text-center text-gray-500">No activities yet.@can('activities.create') <a href="{{ route('admin.activities.create', ['area' => request('area')]) }}" class="text-forest-700 underline">Add the first one</a>.@endcan</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($activities->hasPages())<div class="p-4 border-t border-gray-100">{{ $activities->links() }}</div>@endif
</div>
@endsection
