{{-- Tracking status badge. @param \App\Analytics\Models\Website $website --}}
@php
    $st = $website->status();
    [$label, $cls] = match ($st) {
        'receiving' => ['Receiving data', 'bg-green-50 text-green-800 ring-green-200'],
        'quiet' => ['Nothing for '.$website->last_event_at->diffForHumans(null, true), 'bg-amber-50 text-amber-800 ring-amber-200'],
        'waiting' => ['Waiting for first visit', 'bg-sky-50 text-sky-800 ring-sky-200'],
        'paused' => ['Paused', 'bg-gray-100 text-gray-700 ring-gray-200'],
        'archived' => ['Archived', 'bg-gray-100 text-gray-500 ring-gray-200'],
    };
@endphp
<span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset {{ $cls }}">
    <span @class(['w-1.5 h-1.5 rounded-full', 'bg-green-500' => $st === 'receiving', 'bg-amber-500' => $st === 'quiet', 'bg-sky-500' => $st === 'waiting', 'bg-gray-400' => in_array($st, ['paused', 'archived'])]) aria-hidden="true"></span>
    {{ $label }}
</span>
