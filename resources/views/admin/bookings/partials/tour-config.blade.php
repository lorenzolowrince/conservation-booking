{{-- Customised tour: what the group built on the booking form (docs/customised-tours.md). --}}
@if($booking->tour_config)
@php
    $t = $booking->tour_config;
    $mealNames = ['B' => 'Breakfast', 'L' => 'Lunch', 'D' => 'Dinner', 'FULL' => 'Full meals', 'TEA' => 'Tea break', 'OWN' => 'Own food'];
    $quotation = $booking->quotation;
@endphp
<div class="bg-white rounded-xl border border-gray-200 p-6">
    <div class="flex items-start justify-between gap-3 mb-4">
        <h2 class="font-display font-bold text-gray-900">Customised Tour</h2>
        @if($quotation)
            @can('quotations.view', $quotation)
            <a href="{{ route('admin.rates.quotations.show', $quotation) }}" class="text-sm font-medium text-forest-700 hover:underline">Quotation {{ $quotation->quotation_no }} &rarr;</a>
            @else
            <span class="text-sm text-gray-500">Quotation {{ $quotation->quotation_no }}</span>
            @endcan
        @endif
    </div>
    <dl class="grid grid-cols-2 gap-4 text-sm">
        @foreach([
            'Client / group' => $t['group_name'] ?? null,
            'Visitor type' => isset($t['guests_summary']) ? collect($t['guests_summary']['types'])->map(fn ($n, $name) => "{$n} × {$name}")->join(', ') : ($t['visitor_type'] ?? null),
            'Visitor category' => isset($t['guests_summary']) ? collect($t['guests_summary']['categories'])->map(fn ($n, $name) => "{$n} × {$name}")->join(', ') : ($t['visitor_category'] ?? null),
            'Group' => isset($t['guests_summary']) ? (function ($g) {
                return "{$g['total']} guests: {$g['adults']} adults, {$g['children']} children · {$g['male']} male, {$g['female']} female · {$g['local']} local, {$g['international']} international";
            })($t['guests_summary']) : null,
            'Nights / days' => isset($t['nights']) ? $t['nights'].' / '.$t['days'] : null,
            'Accommodation' => isset($t['accommodation']) ? $t['accommodation'].(isset($t['units']) && ! isset($t['stays']) ? ' × '.$t['units'] : '') : 'None',
            'Guides' => isset($t['guide']) ? ($t['guides'] ?? '').' × '.$t['guide'] : null,
        ] as $label => $value)
            @continue($value === null || $value === '')
            <div>
                <dt class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">{{ $label }}</dt>
                <dd class="font-semibold break-words">{{ $value }}</dd>
            </div>
        @endforeach
        @if(! empty($t['extras']) || ! empty($t['items']))
        <div class="col-span-2">
            <dt class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">Also chosen</dt>
            <dd class="font-semibold">{{ collect(($t['extras'] ?? []) + ($t['items'] ?? []))->map(fn ($n, $name) => "{$n} × {$name}")->join(', ') }}</dd>
        </div>
        @endif
        @if(! empty($t['activities']))
        <div class="col-span-2">
            <dt class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">Optional activities requested (paid at the destination)</dt>
            <dd class="font-semibold">{{ collect($t['activities'])->map(fn ($n, $name) => "{$n} × {$name}")->join(', ') }}</dd>
        </div>
        @endif
        <div class="col-span-2">
            <dt class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">Meal plan</dt>
            <dd class="font-semibold">
                @forelse($t['meals'] ?? [] as $day => $codes)
                    <span class="block">Day {{ $day + 1 }}: {{ collect($codes)->map(fn ($c) => $mealNames[$c] ?? $c)->join(', ') }}</span>
                @empty
                    No meals
                @endforelse
            </dd>
        </div>
    </dl>

    @php $guests = $booking->guests()->with('visitorCategory', 'visitorType')->get(); @endphp
    @if($guests->isNotEmpty())
    <h3 class="font-semibold text-gray-900 text-sm mt-6 mb-2">Guest list</h3>
    <div class="relative overflow-x-auto -mx-6 px-6">
        <table class="w-full text-sm">
            <thead class="text-xs text-gray-500 uppercase tracking-wide border-b border-gray-200">
                <tr>
                    <th class="text-left py-2 pr-3 font-semibold">#</th>
                    <th class="text-left py-2 pr-3 font-semibold">Name</th>
                    <th class="text-left py-2 pr-3 font-semibold">MyKad / passport</th>
                    <th class="text-left py-2 pr-3 font-semibold">Born · age</th>
                    <th class="text-left py-2 pr-3 font-semibold">Gender</th>
                    <th class="text-left py-2 pr-3 font-semibold">Category</th>
                    <th class="text-left py-2 pr-3 font-semibold">Visitor type</th>
                    <th class="text-left py-2 pr-3 font-semibold">Accommodation</th>
                    <th class="text-left py-2 font-semibold">Copy</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($guests as $n => $g)
                <tr>
                    <td class="py-2 pr-3 text-gray-500 tabular-nums">{{ $n + 1 }}</td>
                    <td class="py-2 pr-3 font-medium whitespace-nowrap">{{ $g->full_name }}</td>
                    <td class="py-2 pr-3 whitespace-nowrap">{{ $g->ic_passport }}<span class="block text-xs text-gray-500">{{ $g->origin === 'INTL' ? 'Passport · '.\App\Support\Countries::name($g->nationality) : 'MyKad · Local' }}</span></td>
                    <td class="py-2 pr-3 whitespace-nowrap">{{ $g->date_of_birth?->format('d M Y') }}<span class="block text-xs text-gray-500">{{ $g->age }} on arrival</span></td>
                    <td class="py-2 pr-3">{{ ['M' => 'Male', 'F' => 'Female'][$g->gender] ?? '' }}</td>
                    <td class="py-2 pr-3 whitespace-nowrap">{{ str_replace('_', ' ', $g->visitorCategory?->code ?? '') }}</td>
                    <td class="py-2 pr-3">{{ $g->visitorType?->name }}</td>
                    <td class="py-2 pr-3">{{ $g->accommodation ?? '—' }}</td>
                    <td class="py-2">@if($g->document_file)<a href="{{ route('admin.bookings.guests.document', [$booking, $g]) }}" target="_blank" rel="noopener" class="text-forest-700 font-medium hover:underline">View</a>@else<span class="text-gray-400">—</span>@endif</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</div>
@endif
