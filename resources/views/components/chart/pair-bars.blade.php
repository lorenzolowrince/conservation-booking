{{--
    Two series side by side per row, same unit (RM): booking value and collected.
    Rows: ['label' =>, 'value' =>, 'collected' =>]. A legend names both; values print at the tips.
--}}
@props(['rows', 'title', 'names' => ['Booking value', 'Collected'], 'keys' => ['value', 'collected'], 'empty' => 'Nothing to show for this selection.'])
@php
    $rows = collect($rows)->values();
    $fmt = fn ($v) => 'RM ' . number_format((float) $v, 0);
    $max = max(1, (float) $rows->max(fn ($r) => max((float) $r[$keys[0]], (float) $r[$keys[1]])));
    $colors = ['var(--series-1)', 'var(--series-2)'];
@endphp
<figure class="viz-root" x-data="{ tip: null }" @mouseleave="tip = null">
    <figcaption class="sr-only">{{ $title }}</figcaption>
    @if($rows->isEmpty() || $rows->sum($keys[0]) + $rows->sum($keys[1]) == 0)
        <p class="text-sm text-gray-500 py-6 text-center">{{ $empty }}</p>
    @else
    <div class="flex gap-4 text-xs mb-3" style="color: var(--viz-text)">
        @foreach($names as $i => $name)
        <span><span class="viz-swatch mr-1" style="background: {{ $colors[$i] }}"></span>{{ $name }}</span>
        @endforeach
    </div>
    <ul class="space-y-3" role="list">
        @foreach($rows as $r)
        <li class="grid grid-cols-[minmax(5.5rem,11rem)_1fr] items-center gap-3 text-sm">
            <span class="truncate" style="color: var(--viz-text)" title="{{ $r['label'] }}">{{ $r['label'] }}</span>
            <span class="flex flex-col gap-[2px] min-w-0">
                @foreach($keys as $i => $key)
                <span class="flex items-center gap-2">
                    @if((float) $r[$key] > 0)
                    <span class="viz-bar shrink-0" tabindex="0" style="height: 12px; width: calc((100% - 5.5rem) * {{ round(max(0, (float) $r[$key]) / $max, 4) }}); background: {{ $colors[$i] }}"
                          aria-label="{{ $r['label'] }}, {{ $names[$i] }}: {{ $fmt($r[$key]) }}"
                          @mouseenter="tip = { x: $el.offsetLeft + $el.offsetWidth, y: $el.offsetTop, label: @js($r['label'] . ' · ' . $names[$i]), value: @js($fmt($r[$key])) }"
                          @focus="tip = { x: $el.offsetLeft + $el.offsetWidth, y: $el.offsetTop, label: @js($r['label'] . ' · ' . $names[$i]), value: @js($fmt($r[$key])) }"
                          @blur="tip = null"></span>
                    @endif
                    <span class="text-[11px] whitespace-nowrap" style="color: var(--viz-muted); font-variant-numeric: tabular-nums">{{ $fmt($r[$key]) }}</span>
                </span>
                @endforeach
            </span>
        </li>
        @endforeach
    </ul>
    <div class="viz-tip" x-show="tip" x-cloak :style="tip && `left: ${tip.x + 8}px; top: ${tip.y - 8}px`">
        <div class="font-semibold" x-text="tip?.value"></div>
        <div style="color: var(--viz-muted)" x-text="tip?.label"></div>
    </div>
    <details class="mt-3 text-xs" style="color: var(--viz-muted)">
        <summary class="cursor-pointer select-none">Show as table</summary>
        <table class="w-full mt-2">
            <thead><tr class="text-left"><th class="py-1 pr-2 font-semibold">Item</th>@foreach($names as $n)<th class="py-1 text-right font-semibold">{{ $n }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach($rows as $r)
                <tr class="border-t" style="border-color: var(--viz-grid); color: var(--viz-text)">
                    <td class="py-1 pr-2">{{ $r['label'] }}</td>
                    @foreach($keys as $key)<td class="py-1 text-right" style="font-variant-numeric: tabular-nums">{{ $fmt($r[$key]) }}</td>@endforeach
                </tr>
                @endforeach
            </tbody>
        </table>
    </details>
    @endif
</figure>
