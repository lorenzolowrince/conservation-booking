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
            'Visitor type' => $t['visitor_type'] ?? null,
            'Visitor category' => $t['visitor_category'] ?? null,
            'Nights / days' => isset($t['nights']) ? $t['nights'].' / '.$t['days'] : null,
            'Accommodation' => isset($t['accommodation']) ? $t['accommodation'].(isset($t['units']) ? ' × '.$t['units'] : '') : 'None',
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
</div>
@endif
