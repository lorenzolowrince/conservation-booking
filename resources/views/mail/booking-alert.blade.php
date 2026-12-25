<x-mail::brand-message>
# New booking on the website

**{{ $b->contact_name }}** booked **{{ $b->conservationArea?->name }}**. It is waiting for confirmation.

@include('mail._booking-details')

<x-mail::table>
| | |
|:--|:--|
| **Email** | {{ $b->contact_email }} |
| **Phone** | {{ str_replace('|', '/', (string) $b->contact_phone) }} |
| **Nationality** | {{ str_replace('|', '/', (string) $b->contact_nationality) }} |
| **Price** | RM {{ number_format((float) $b->total_amount, 2) }} |
</x-mail::table>

@if($b->special_requests)
**Special requests:** {{ $b->special_requests }}
@endif

<x-mail::button :url="route('admin.bookings.show', $b)">
Open the booking
</x-mail::button>

You receive this because you administer bookings for {{ $b->conservationArea?->short_name }}. Replying to this email writes to the guest.
</x-mail::brand-message>
