@php($tz = \App\Services\SystemStatus::DISPLAY_TIMEZONE)
<x-mail::brand-message>
@if($kind === 'assigned')
# Complaint assigned to you

Complaint **{{ $g->reference }}** has been assigned to you{{ $g->assigned_department ? ' ('.$g->assigned_department.')' : '' }}. Please review it and record your remarks in the admin panel.
@else
# New complaint from the website

**{{ $g->name }}** submitted a complaint: **{{ $g->category_label }}**.
@endif

<x-mail::table>
| | |
|:--|:--|
| **Reference** | {{ $g->reference }} |
| **Subject** | {{ str_replace('|', '/', $g->subject) }} |
| **Category** | {{ $g->category_label }} |
| **Conservation area** | {{ $g->area_label }} |
| **Booking reference** | {{ $g->booking_ref ?: 'None given' }} |
| **Priority** | {{ $g->priority_label }} |
| **Submitted** | {{ $g->created_at->timezone($tz)->format('d M Y, h:i A') }} |
</x-mail::table>

<x-mail::button :url="route('admin.grievances.show', $g)">
Open the complaint
</x-mail::button>

The complainant's details and the full complaint are in the admin panel, available to authorised staff only.
</x-mail::brand-message>
