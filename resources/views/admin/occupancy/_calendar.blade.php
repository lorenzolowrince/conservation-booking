{{-- Room inventory calendar: accommodation types by night, occupied / operational rooms. --}}
@php
    $states = [
        'available' => ['Available', 'bg-emerald-50 text-emerald-900 border-emerald-200'],
        'booked' => ['Confirmed bookings', 'bg-sky-50 text-sky-900 border-sky-200'],
        'limited' => ['Limited', 'bg-amber-100 text-amber-950 border-amber-300'],
        'full' => ['Fully booked', 'bg-red-100 text-red-900 border-red-300'],
        'closed' => ['Maintenance / closed', 'bg-gray-200 text-gray-700 border-gray-300'],
    ];
@endphp
<section id="calendar" class="scroll-mt-20 space-y-3" aria-labelledby="calendar-h">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 id="calendar-h" class="font-display font-bold text-gray-900 text-lg">Room availability</h2>
            <p class="text-xs text-gray-500">{{ $calendar['dates']->first()->format('d M') }} – {{ $calendar['dates']->last()->format('d M Y') }} · occupied / operational rooms per night</p>
        </div>
        <div class="flex gap-2 text-sm">
            <a href="{{ route('admin.occupancy.index', array_merge($q, ['cal' => $calendar['prev']])) }}#calendar" class="btn-secondary py-1.5 px-3"><x-icon name="arrow-left" class="w-4 h-4" /> Previous 14 days</a>
            <a href="{{ route('admin.occupancy.index', array_merge($q, ['cal' => null])) }}#calendar" class="btn-secondary py-1.5 px-3">Today</a>
            <a href="{{ route('admin.occupancy.index', array_merge($q, ['cal' => $calendar['next']])) }}#calendar" class="btn-secondary py-1.5 px-3">Next 14 days <x-icon name="arrow-right" class="w-4 h-4" /></a>
            @can('availability.view')
            <a href="{{ route('admin.availability-calendar', ['start' => $calendar['start']->toDateString(), 'days' => 30, 'area_id' => $filter->single()]) }}" class="btn-secondary py-1.5 px-3">Full calendar</a>
            @endcan
        </div>
    </div>

    <ul class="flex flex-wrap gap-2 text-xs" aria-label="Legend">
        @foreach($states as [$label, $cls])<li class="px-2 py-0.5 rounded border {{ $cls }}">{{ $label }}</li>@endforeach
    </ul>

    @if($calendar['rows']->isEmpty())
        <div class="bg-white rounded-xl border border-gray-200 p-5 text-sm text-gray-500">No accommodation in this selection.</div>
    @else
    <div class="bg-white rounded-xl border border-gray-200 overflow-x-auto">
        <table class="min-w-full text-xs">
            <caption class="sr-only">Occupied and operational rooms by accommodation type and night</caption>
            <thead>
                <tr class="bg-gray-50">
                    <th scope="col" class="sticky left-0 z-10 bg-gray-50 text-left font-semibold text-gray-700 px-3 py-2 min-w-[11rem]">Accommodation</th>
                    @foreach($calendar['dates'] as $d)
                    <th scope="col" class="px-1 py-2 font-semibold text-center whitespace-nowrap {{ $d->isSameDay($today) ? 'text-forest-800' : 'text-gray-600' }} {{ $d->isWeekend() ? 'bg-gray-100' : '' }}">
                        {{ $d->format('D') }}<br>{{ $d->format('d M') }}
                    </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach($calendar['rows'] as $row)
                <tr class="border-t border-gray-100">
                    <th scope="row" class="sticky left-0 z-10 bg-white text-left font-medium text-gray-900 px-3 py-2">
                        {{ $row['type']->name }}
                        <span class="block text-[11px] font-normal text-gray-500">{{ $row['type']->conservationArea?->short_name }} · {{ $row['type']->total_units }} rooms</span>
                    </th>
                    @foreach($row['cells'] as $date => $cell)
                    @php [$label, $cls] = $states[$cell['state']]; @endphp
                    <td class="p-1">
                        @php
                            $tip = \Illuminate\Support\Carbon::parse($date)->format('D d M') . ': ' . $label . '. '
                                . ($cell['state'] === 'closed' ? $cell['capacity'] . ' rooms closed' . ($cell['maintenance'] ? ' for maintenance' : '') . '.'
                                    : $cell['occupied'] . ' of ' . $cell['operational'] . ' rooms occupied, ' . max(0, $cell['operational'] - $cell['occupied']) . ' available'
                                      . ($cell['pending'] ? ', ' . $cell['pending'] . ' held by pending bookings' : '') . '.');
                        @endphp
                        @can('bookings.view')
                        <a href="{{ route('admin.bookings.index', ['from' => \Illuminate\Support\Carbon::parse($date)->addDay()->toDateString(), 'to' => $date, 'resource' => 'accommodation:' . $row['type']->id]) }}"
                           class="block rounded border px-1.5 py-1.5 text-center tabular-nums font-semibold hover:ring-2 hover:ring-forest-400 {{ $cls }}" title="{{ $tip }}" aria-label="{{ $row['type']->name }}, {{ $tip }}">
                        @else
                        <span class="block rounded border px-1.5 py-1.5 text-center tabular-nums font-semibold {{ $cls }}" title="{{ $tip }}">
                        @endcan
                            @if($cell['state'] === 'closed')—@else{{ $cell['occupied'] }}/{{ $cell['operational'] }}@endif
                            @if($cell['pending'])<span class="block text-[10px] font-normal">+{{ $cell['pending'] }} pend.</span>@endif
                        @can('bookings.view')</a>@else</span>@endcan
                    </td>
                    @endforeach
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="text-[11px] text-gray-500">Click a night to see its bookings. Blue: some rooms confirmed, plenty left. Amber: {{ $thresholds['near_full'] }}% or more taken, or a quarter of the rooms or fewer left. Grey: the accommodation is closed by a blocked date.</p>
    @endif
</section>
