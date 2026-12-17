{{--
    One headline figure with its change against the comparison period.
    $label, $value (formatted), $change (per cent or null), $before (formatted), optional $note.
    The arrow and words carry the direction; no colour says "good" or "bad", since
    for some figures (bounce rate) up is not better.
--}}
<div class="bg-white rounded-xl border border-gray-200 p-4">
    <div class="text-xs text-gray-500">{{ $label }}</div>
    <div class="text-2xl font-display font-bold text-gray-900 tabular-nums mt-0.5">{{ $value }}</div>
    <div class="text-[11px] text-gray-500 mt-0.5 tabular-nums">
        @if($change === null)
            {{ $before === '—' || $before === '0' ? 'Nothing to compare with' : 'Before: '.$before }}
        @else
            <span class="font-semibold text-gray-700">
                @if(abs($change) < 0.05)
                    No change
                @else
                    <span aria-hidden="true">{{ $change > 0 ? '▲' : '▼' }}</span>
                    <span class="sr-only">{{ $change > 0 ? 'Up' : 'Down' }}</span>
                    {{ number_format(abs($change), abs($change) >= 10 ? 0 : 1) }}%
                @endif
            </span>
            · before: {{ $before }}
        @endif
    </div>
    @if(! empty($note))<div class="text-[11px] text-gray-500 mt-1">{{ $note }}</div>@endif
</div>
