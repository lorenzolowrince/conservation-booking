{{-- The quotation itself: shared by the admin page and the print view. --}}
@php
    $q = $quotation;
    $q->loadMissing('lines.visitorCategory');
    $short = fn ($c) => ucwords(strtolower(str_replace('_', ' ', $c->code)));
    $mixed = $q->lines->contains(fn ($l) => $l->visitor_category_id && $l->visitor_category_id !== $q->visitor_category_id);
@endphp
<div class="grid sm:grid-cols-2 gap-6 text-sm mb-6">
    <dl class="space-y-1">
        <div><dt class="inline text-gray-500">Client:</dt> <dd class="inline font-medium">{{ $q->client_name }}</dd></div>
        @if($q->contact_name)<div><dt class="inline text-gray-500">Contact:</dt> <dd class="inline">{{ $q->contact_name }}</dd></div>@endif
        @if($q->contact_phone)<div><dt class="inline text-gray-500">Phone:</dt> <dd class="inline">{{ $q->contact_phone }}</dd></div>@endif
        @if($q->contact_email)<div><dt class="inline text-gray-500">Email:</dt> <dd class="inline">{{ $q->contact_email }}</dd></div>@endif
        @if($q->booking)<div><dt class="inline text-gray-500">Booking:</dt> <dd class="inline">{{ $q->booking->booking_ref }}</dd></div>@endif
    </dl>
    <dl class="space-y-1">
        <div><dt class="inline text-gray-500">Area:</dt> <dd class="inline font-medium">{{ $q->conservationArea->name }}</dd></div>
        <div><dt class="inline text-gray-500">Stay:</dt> <dd class="inline">{{ $q->arrival_date->format('d M Y') }} – {{ $q->departure_date->format('d M Y') }} ({{ $q->nights }} {{ Str::plural('night', $q->nights) }})</dd></div>
        <div><dt class="inline text-gray-500">Category:</dt> <dd class="inline">{{ $mixed ? $q->lines->map(fn ($l) => $l->visitorCategory ?? $q->visitorCategory)->unique('id')->sortBy('sort_order')->map->name->join(', ') : $q->visitorCategory->name }}</dd></div>
        @if($q->visitor_type)<div><dt class="inline text-gray-500">Visitor type:</dt> <dd class="inline">{{ $q->visitor_type }}</dd></div>@endif
        <div><dt class="inline text-gray-500">Group:</dt> <dd class="inline">{{ $q->adults }} {{ Str::plural('adult', $q->adults) }}, {{ $q->children }} {{ Str::plural('child', $q->children) }}{{ $q->intl_pax ? ' ('.$q->intl_pax.' international)' : '' }}, {{ $q->guides }} {{ Str::plural('guide', $q->guides) }}</dd></div>
    </dl>
</div>

<table class="w-full text-sm mb-6">
    <thead>
        <tr class="border-b-2 border-gray-300">
            <th class="text-left py-2 pr-3 font-semibold">Item</th>
            <th class="text-left py-2 px-3 font-semibold">Unit</th>
            <th class="text-right py-2 px-3 font-semibold">Qty</th>
            <th class="text-right py-2 px-3 font-semibold">Rate RM</th>
            <th class="text-right py-2 pl-3 font-semibold">Amount RM</th>
        </tr>
    </thead>
    @foreach($q->lines->groupBy('section') as $section => $lines)
    <tbody class="break-inside-avoid">
        <tr><th colspan="5" class="text-left pt-3 pb-1 text-xs uppercase tracking-wide text-forest-800">{{ $section }}</th></tr>
        @foreach($lines as $line)
        <tr class="border-b border-gray-100">
            <td class="py-1.5 pr-3">{{ $line->description }}@if($mixed) <span class="text-gray-500">({{ $short($line->visitorCategory ?? $q->visitorCategory) }})</span>@endif</td>
            <td class="py-1.5 px-3 text-gray-600">{{ $line->unit }}</td>
            <td class="py-1.5 px-3 text-right tabular-nums">{{ rtrim(rtrim($line->qty, '0'), '.') }}</td>
            <td class="py-1.5 px-3 text-right tabular-nums">{{ number_format($line->rate, 2) }}</td>
            <td class="py-1.5 pl-3 text-right tabular-nums">{{ number_format($line->amount, 2) }}</td>
        </tr>
        @endforeach
    </tbody>
    @endforeach
</table>

<div class="flex justify-end">
    <dl class="w-full sm:w-80 text-sm">
        <div class="flex justify-between py-1"><dt>Subtotal</dt><dd class="tabular-nums">{{ number_format($q->subtotal, 2) }}</dd></div>
        @if((float) $q->discount_amount > 0)
        <div class="flex justify-between py-1"><dt>Less discount <span class="block text-xs text-gray-500">Ref: {{ $q->discount_reference }}</span></dt><dd class="tabular-nums">− {{ number_format($q->discount_amount, 2) }}</dd></div>
        @endif
        <div class="flex justify-between py-1"><dt>Admin charge ({{ rtrim(rtrim($q->admin_charge_pct, '0'), '.') }}%)</dt><dd class="tabular-nums">{{ number_format($q->admin_charge, 2) }}</dd></div>
        <div class="flex justify-between py-1 border-t border-gray-200 font-medium"><dt>Total before SST</dt><dd class="tabular-nums">{{ number_format($q->total_before_sst, 2) }}</dd></div>
        <div class="flex justify-between py-1"><dt>SST ({{ rtrim(rtrim($q->sst_pct, '0'), '.') }}%)</dt><dd class="tabular-nums">{{ number_format($q->sst_amount, 2) }}</dd></div>
        @if((float) $q->ttx_amount > 0)
        <div class="flex justify-between py-1"><dt>Tourism tax @if($q->ttx_rooms)<span class="block text-xs text-gray-500">{{ $q->ttx_rooms }} {{ Str::plural('room', $q->ttx_rooms) }} × {{ $q->nights }} {{ Str::plural('night', $q->nights) }}</span>@endif</dt><dd class="tabular-nums">{{ number_format($q->ttx_amount, 2) }}</dd></div>
        @endif
        <div class="flex justify-between py-2 border-t-2 border-gray-300 text-base font-semibold"><dt>Total</dt><dd class="tabular-nums">RM {{ number_format($q->total, 2) }}</dd></div>
        @if((float) $q->deposit > 0)
        <div class="flex justify-between py-1"><dt>Less deposit</dt><dd class="tabular-nums">− {{ number_format($q->deposit, 2) }}</dd></div>
        @endif
        <div class="flex justify-between py-2 border-t border-gray-200 font-semibold text-forest-800"><dt>Balance payable</dt><dd class="tabular-nums">RM {{ number_format($q->balance, 2) }}</dd></div>
    </dl>
</div>

@if($q->notes)
<div class="mt-6 text-sm"><h3 class="font-semibold mb-1">Notes</h3><p class="whitespace-pre-line text-gray-700">{{ $q->notes }}</p></div>
@endif
