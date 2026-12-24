<x-mail::brand-message>
# {{ $kind === 'received' && $toPay ? \App\Services\BookingMailer::SUBJECT_PAYMENT_PENDING : \App\Services\BookingMailer::SUBJECTS[$kind] }}

@php
    $cell = fn ($v) => str_replace(['|', "\n"], ['/', ' '], (string) $v);
@endphp
Dear {{ $b->contact_name }},

@switch($kind)
@case('received')
Thank you for your booking request for **{{ $area?->name }}**. It is now **pending**{{ $toPay ? ': please pay using the details below and upload your receipt, and we will confirm your booking once we have checked your payment.' : ': our team will check it and email you as soon as it is confirmed.' }}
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
@if($rateCard && ! $b->showsItemisedPrice())
@foreach($b->publicPriceRows() as [$label, $amount])
| {{ $label }} | {{ number_format($amount, 2) }} |
@endforeach
@elseif($rateCard)
@foreach($lines as $line)
| {{ str_replace('|', '/', $line->description) }} ({{ $line->unit_price === null ? '× ' . $line->qty : $line->qty . ' × ' . number_format((float) $line->unit_price, 2) }}) | {{ $line->unit_price === null ? 'To confirm' : number_format((float) $line->amount, 2) }} |
@endforeach
@endif
@if(! $rateCard || ((float) $b->tax > 0 && $b->showsItemisedPrice()))
| Subtotal | {{ number_format((float) $b->subtotal, 2) }} |
| {{ $b->taxLabel() }} | {{ number_format((float) $b->tax, 2) }} |
@endif
| **Total** | **{{ number_format((float) $b->total_amount, 2) }}** |
</x-mail::table>
@if($toConfirm)
{{ $toConfirm }} {{ \Illuminate\Support\Str::plural('child', $toConfirm) }} aged 0–6: price to be confirmed by our team, not yet in the total.
@endif
@if($kind === 'confirmed' && $money['net'] > 0)
Received so far: RM {{ number_format($money['net'], 2) }}. Balance due: **RM {{ number_format($money['balance'], 2) }}**.
@endif
@if($kind === 'received' && ! $toPay)
Our team will confirm the amount and email you how to pay.
@elseif($kind !== 'received' && $money['balance'] > 0 && ! $toPay)
Our team will tell you how and when to pay. If you have not heard from us, please get in touch.
@endif
@endif
@endif

@if($toPay && in_array($kind, ['received', 'changed', 'confirmed']))
## How to pay

**Amount to pay: {{ \App\Support\Money::rm($money['balance']) }}**

@if(\App\Support\PaymentDetails::hasBank())
**Bank transfer**

<x-mail::table>
| | |
|:--|:--|
| Bank | {{ $cell(\App\Support\PaymentDetails::bankName()) }} |
@if(\App\Support\PaymentDetails::accountName())
| Account name | {{ $cell(\App\Support\PaymentDetails::accountName()) }} |
@endif
| Account number | **{{ $cell(\App\Support\PaymentDetails::accountNumber()) }}** |
| Transfer description | **{{ $b->booking_ref }}** |
</x-mail::table>

Please put your booking reference **{{ $b->booking_ref }}** in the transfer description.
@endif
@if($qrUrl)

**DuitNow QR**{{ \App\Support\PaymentDetails::qrPayee() ? ' – ' . \App\Support\PaymentDetails::qrPayee() : '' }}

<img src="{{ $qrUrl }}" alt="DuitNow QR code" width="200" height="200" style="width:200px;height:200px;border:1px solid #e5e7eb;border-radius:8px;padding:6px;background:#fff">

Accepted by all participating banks and e-wallets in Malaysia.
@endif
@unless(\App\Support\PaymentDetails::configured())
Our team will send you the payment details. Please quote your booking reference **{{ $b->booking_ref }}** when you pay.
@endunless

Once you have paid, upload your receipt so we can confirm your booking:

<x-mail::button :url="$uploadUrl" color="success">
Upload payment receipt
</x-mail::button>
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

Borneo Refugia Adventure<br>
A wholly-owned company of Yayasan Sabah
</x-mail::brand-message>
