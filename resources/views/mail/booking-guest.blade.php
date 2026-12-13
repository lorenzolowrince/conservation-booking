<x-mail::message>
# {{ \App\Services\BookingMailer::SUBJECTS[$kind] }}

Dear {{ $b->contact_name }},

@switch($kind)
@case('received')
Thank you for your booking request for **{{ $area?->name }}**. It is now **pending**: our team will check it and email you as soon as it is confirmed.
@break
@case('confirmed')
Good news: your booking for **{{ $area?->name }}** is **confirmed**. We look forward to welcoming you.
@break
@case('cancelled')
Your booking for **{{ $area?->name }}** has been **cancelled**, and the places it held have been released.
@break
@case('lapsed')
Your booking request for **{{ $area?->name }}** was not confirmed in time and has lapsed. You are welcome to make a new request.
@break
@case('changed')
Your booking for **{{ $area?->name }}** has been changed. These are the new details:
@break
@endswitch

@include('mail._booking-details')

@if(in_array($kind, ['received', 'confirmed', 'changed']))
@php
    $lines = $b->priceLines;
    $rateCard = $b->isRateCardPriced();
    $toConfirm = $b->priceToConfirmCount();
    $unpriced = $lines->isEmpty() && (float) $b->total_amount === 0.0 && in_array($b->booking_type, ['customised', 'day_trip'], true);
@endphp
@if($unpriced)
**Price:** {{ $b->booking_type === 'customised' ? 'our team prices customised tours and will send you a quotation.' : 'our team will confirm the price of your day trip.' }}
@else
<x-mail::table>
| Price | RM |
|:--|--:|
@if($rateCard)
@foreach($lines as $line)
| {{ str_replace('|', '/', $line->description) }} ({{ $line->unit_price === null ? '× ' . $line->qty : $line->qty . ' × ' . number_format((float) $line->unit_price, 2) }}) | {{ $line->unit_price === null ? 'To confirm' : number_format((float) $line->amount, 2) }} |
@endforeach
@endif
@if(! $rateCard || (float) $b->tax > 0)
| Subtotal | {{ number_format((float) $b->subtotal, 2) }} |
| {{ $rateCard ? 'SST & tourism tax (included)' : 'SST (6%)' }} | {{ number_format((float) $b->tax, 2) }} |
@endif
| **Total** | **{{ number_format((float) $b->total_amount, 2) }}** |
</x-mail::table>
@if($toConfirm)
{{ $toConfirm }} {{ \Illuminate\Support\Str::plural('child', $toConfirm) }} aged 0–6: price to be confirmed by our team, not yet in the total.
@endif
@if($kind === 'confirmed' && $money['net'] > 0)
Received so far: RM {{ number_format($money['net'], 2) }}. Balance due: **RM {{ number_format($money['balance'], 2) }}**.
@endif
@if($kind === 'received')
Payment details are given once your booking is confirmed.
@elseif($money['balance'] > 0)
Our team will tell you how and when to pay. If you have not heard from us, please get in touch.
@endif
@endif
@endif

@unless(in_array($kind, ['cancelled', 'lapsed']))
<x-mail::button :url="$viewUrl">
View your booking
</x-mail::button>
@endunless

@if($area?->contact_phone || $area?->contact_email)
**Questions?** Contact {{ $area->short_name }}@if($area->contact_phone): {{ $area->contact_phone }}@endif @if($area->contact_email)· {{ $area->contact_email }}@endif.
@else
**Questions?** Reply to this email or [contact us]({{ route('contact') }}). Please quote your booking reference **{{ $b->booking_ref }}**.
@endif

Yayasan Sabah Conservation
</x-mail::message>
