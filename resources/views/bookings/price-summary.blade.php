{{--
    Price summary of a booking, from the totals and the price lines saved when
    it was made (Visitor Rates). Used by the public confirmation page and the
    admin booking page. $totalLabel and $totalClass let each page keep its look.
    A customised tour's lines are for the admin team only ($itemised = true on
    the admin page): guests see the tour price, SST, tourism tax and total.
--}}
@php
    $lines = $booking->priceLines;
    $rateCard = $booking->isRateCardPriced();
    $itemised = $itemised ?? $booking->showsItemisedPrice();
    $toConfirm = $booking->priceToConfirmCount();
    $unpriced = $lines->isEmpty() && (float) $booking->total_amount === 0.0 && in_array($booking->booking_type, ['customised', 'day_trip'], true);
@endphp
@if($rateCard && $itemised)
<ul class="space-y-1.5 pb-2 mb-1 border-b border-gray-200 text-sm text-gray-600">
    @foreach($lines as $line)
    <li class="flex justify-between gap-4">
        <span class="min-w-0">{{ $line->description }}
            <span class="text-gray-500 whitespace-nowrap">{{ $line->unit_price === null ? '× ' . $line->qty : $line->qty . ' × RM ' . number_format($line->unit_price, 2) }}</span></span>
        <span class="tabular-nums shrink-0">{{ $line->unit_price === null ? 'To confirm' : 'RM ' . number_format($line->amount, 2) }}</span>
    </li>
    @endforeach
</ul>
@endif
@if($unpriced)
<p class="text-sm text-gray-600">
    {{ $booking->booking_type === 'customised' ? 'Customised tour: our team prices it and sends a quotation.' : 'Day-trip price is confirmed by our team.' }}
</p>
@elseif($rateCard && ! $itemised)
@foreach($booking->publicPriceRows() as [$label, $amount])
<div class="flex justify-between text-sm text-gray-600">
    <span>{{ $label }}</span><span class="tabular-nums">RM {{ number_format($amount, 2) }}</span>
</div>
@endforeach
@elseif(! $rateCard || (float) $booking->tax > 0)
<div class="flex justify-between text-sm text-gray-600">
    <span>Subtotal</span><span class="tabular-nums">RM {{ number_format($booking->subtotal, 2) }}</span>
</div>
<div class="flex justify-between text-sm text-gray-600">
    <span>{{ $booking->taxLabel() }}</span><span class="tabular-nums">RM {{ number_format($booking->tax, 2) }}</span>
</div>
@endif
<div class="{{ $totalClass ?? 'flex justify-between font-bold text-gray-900 pt-2 border-t border-gray-200' }}">
    <span>{{ $totalLabel ?? 'Total' }}</span><span class="text-forest-700 tabular-nums">{{ \App\Support\Money::rm($booking->payableAmount()) }}</span>
</div>
@if($toConfirm)
<p class="text-xs text-amber-700">{{ $toConfirm }} {{ Str::plural('child', $toConfirm) }} aged 0–6: price to be confirmed by staff, not yet in the total.</p>
@endif
