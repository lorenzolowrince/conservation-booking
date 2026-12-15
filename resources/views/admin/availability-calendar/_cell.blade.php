{{-- One date for one accommodation or package. Needs $cell, $styles, $icons, $isPackage, $today, $compact. --}}
@php
    $st = $styles[$cell['status']];
    $short = ['available' => 'Available', 'limited' => 'Limited', 'full' => 'Full', 'blocked' => 'Blocked', 'unlimited' => 'Unlimited', 'none' => 'None'][$cell['status']];
    $message = \App\Services\AvailabilityMatrix::message($cell, $isPackage);
    $payload = [
        'date' => $cell['date']->format('l, j F Y'),
        'iso' => $cell['date']->toDateString(),
        'status' => $cell['status'],
        'label' => \App\Services\AvailabilityMatrix::STATUSES[$cell['status']][0],
        'bg' => $st['bg'], 'fg' => $st['fg'],
        'message' => $message,
        'total' => in_array($cell['status'], ['unlimited', 'none'], true) ? null : $cell['total'],
        'used' => $cell['used'], 'remaining' => $cell['remaining'], 'occupancy' => $cell['occupancy'],
        'confirmed' => $cell['confirmed'], 'confirmed_used' => $cell['confirmed_used'],
        'pending' => $cell['pending'], 'pending_used' => $cell['pending_used'],
        'block_reason' => $cell['block_reason'],
    ];
    [$line1, $line2] = match ($cell['status']) {
        'blocked' => ['Closed', $cell['block_reason'] ? \Illuminate\Support\Str::limit($cell['block_reason'], 14) : 'Not bookable'],
        'unlimited' => [$cell['used'].' booked', 'No limit'],
        'none' => ['–', 'Not set up'],
        default => [$cell['used'].' / '.$cell['total'], $cell['remaining'].' Available'],
    };
    $isToday = $cell['date']->isSameDay($today);
    $aria = $cell['date']->format('j F').': '.$payload['label'].'. '.$message;
@endphp
@if(! $compact)
<td class="border-b border-gray-200 p-1 align-top {{ $isToday ? 'bg-emerald-50 border-x-2 border-x-emerald-500' : '' }}">
    <button type="button" data-cell="{{ json_encode($payload) }}"
            @click="open($el)" @mouseenter="hover($el)" @mouseleave="leave()" @focus="hover($el)"
            :class="dim('{{ $cell['status'] }}') && 'opacity-25'"
            class="w-full min-h-[4.25rem] rounded-md px-1.5 py-1.5 text-left transition hover:brightness-95 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-1"
            style="background: {{ $st['bg'] }}; color: {{ $st['fg'] }}" aria-label="{{ $aria }}">
        <span class="block text-[13px] font-semibold tabular-nums leading-tight">{{ $line1 }}</span>
        <span class="block text-[11px] leading-tight mt-0.5 truncate">{{ $line2 }}</span>
        <span class="mt-1 flex items-center gap-1 text-[10px] font-semibold uppercase tracking-wide">{!! $icons[$cell['status']] !!}{{ $short }}</span>
    </button>
</td>
@else
<button type="button" data-cell="{{ json_encode($payload) }}" @click="open($el)"
        class="w-full rounded-lg px-3 py-2.5 text-left flex items-center gap-3 {{ $isToday ? 'ring-2 ring-emerald-500' : '' }}"
        style="background: {{ $st['bg'] }}; color: {{ $st['fg'] }}" aria-label="{{ $aria }}">
    <span class="flex items-center gap-1.5 text-xs font-semibold">{!! $icons[$cell['status']] !!}{{ $payload['label'] }}</span>
    <span class="ml-auto text-right">
        <span class="block text-sm font-semibold tabular-nums">{{ $line1 }}</span>
        <span class="block text-[11px]">{{ $line2 }}</span>
    </span>
</button>
@endif
