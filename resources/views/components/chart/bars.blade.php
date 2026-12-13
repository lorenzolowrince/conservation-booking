{{--
    Horizontal bars, one series. Each row: ['label' => , 'value' => , 'sub' => optional, 'tip' => optional extra line].
    format: count | rm | pct. Values are printed at each bar's tip; a table view follows.
--}}
@props(['rows', 'title', 'format' => 'count', 'color' => 'var(--series-1)', 'empty' => 'Nothing to show for this selection.'])
@php
    $rows = collect($rows)->values();
    $fmt = fn ($v) => match ($format) {
        'rm' => 'RM ' . number_format((float) $v, 0),
        'pct' => number_format((float) $v, 1) . '%',
        default => number_format((float) $v),
    };
    $max = $format === 'pct' ? 100 : max(1, (float) $rows->max('value'));
@endphp
<figure class="viz-root" x-data="{ tip: null }" @mouseleave="tip = null">
    <figcaption class="sr-only">{{ $title }}</figcaption>
    @if($rows->isEmpty() || (float) $rows->sum('value') === 0.0)
        <p class="text-sm text-gray-500 py-6 text-center">{{ $empty }}</p>
    @else
    <ul class="space-y-2.5" role="list">
        @foreach($rows as $r)
        @php $share = max(0, (float) $r['value']) / $max; @endphp
        <li class="grid grid-cols-[minmax(5.5rem,11rem)_1fr] items-center gap-3 text-sm">
            <span class="truncate" style="color: var(--viz-text)" title="{{ $r['label'] }}{{ ! empty($r['sub']) ? ' · ' . $r['sub'] : '' }}">
                {{ $r['label'] }}
                @if(! empty($r['sub']))<span class="block text-[11px] leading-tight" style="color: var(--viz-muted)">{{ $r['sub'] }}</span>@endif
            </span>
            <span class="flex items-center gap-2 min-w-0">
                @if((float) $r['value'] > 0)
                <span class="viz-bar shrink-0" tabindex="0" style="width: calc((100% - 5.5rem) * {{ round($share, 4) }}); background: {{ $color }}"
                      aria-label="{{ $r['label'] }}: {{ $fmt($r['value']) }}{{ ! empty($r['tip']) ? ', ' . $r['tip'] : '' }}"
                      @mouseenter="tip = { x: $el.offsetLeft + $el.offsetWidth, y: $el.offsetTop, label: @js($r['label']), value: @js($fmt($r['value'])), extra: @js($r['tip'] ?? null) }"
                      @focus="tip = { x: $el.offsetLeft + $el.offsetWidth, y: $el.offsetTop, label: @js($r['label']), value: @js($fmt($r['value'])), extra: @js($r['tip'] ?? null) }"
                      @blur="tip = null"></span>
                @endif
                <span class="text-xs whitespace-nowrap" style="color: var(--viz-muted); font-variant-numeric: tabular-nums">{{ $fmt($r['value']) }}</span>
            </span>
        </li>
        @endforeach
    </ul>
    <div class="viz-tip" x-show="tip" x-cloak :style="tip && `left: ${tip.x + 8}px; top: ${tip.y - 6}px`">
        <div class="font-semibold" x-text="tip?.value"></div>
        <div style="color: var(--viz-muted)" x-text="tip?.label"></div>
        <div style="color: var(--viz-muted)" x-show="tip?.extra" x-text="tip?.extra"></div>
    </div>
    <details class="mt-3 text-xs" style="color: var(--viz-muted)">
        <summary class="cursor-pointer select-none">Show as table</summary>
        <table class="w-full mt-2">
            <thead><tr class="text-left"><th class="py-1 pr-2 font-semibold">Item</th><th class="py-1 text-right font-semibold">Value</th></tr></thead>
            <tbody>
                @foreach($rows as $r)
                <tr class="border-t" style="border-color: var(--viz-grid)">
                    <td class="py-1 pr-2" style="color: var(--viz-text)">{{ $r['label'] }}@if(! empty($r['sub'])) <span>({{ $r['sub'] }})</span>@endif @if(! empty($r['tip'])) · {{ $r['tip'] }}@endif</td>
                    <td class="py-1 text-right" style="color: var(--viz-text); font-variant-numeric: tabular-nums">{{ $fmt($r['value']) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </details>
    @endif
</figure>
