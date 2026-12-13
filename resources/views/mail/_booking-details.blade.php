@php
    $cell = fn ($v) => str_replace(['|', "\n"], ['/', ' '], (string) $v);
    $dayVisit = $b->booking_type === 'day_visit' || $b->check_in_date->isSameDay($b->check_out_date);
    $nights = $b->check_in_date->diffInDays($b->check_out_date);
@endphp
<x-mail::table>
| | |
|:--|:--|
| **Reference** | {{ $cell($b->booking_ref) }} |
| **Conservation area** | {{ $cell($b->conservationArea?->name) }} |
@if($b->package)
| **Package** | {{ $cell($b->package->name) }} |
@endif
@if($b->accommodationType)
| **Accommodation** | {{ $cell($b->accommodationType->name) }} |
@endif
@if($dayVisit)
| **Visit date** | {{ $b->check_in_date->format('l, j F Y') }} |
@else
| **Arrival** | {{ $b->check_in_date->format('l, j F Y') }} |
| **Departure** | {{ $b->check_out_date->format('l, j F Y') }} ({{ $nights }} {{ \Illuminate\Support\Str::plural('night', $nights) }}) |
@endif
| **Guests** | {{ $b->num_adults }} {{ \Illuminate\Support\Str::plural('adult', $b->num_adults) }}@if($b->num_children), {{ $b->num_children }} {{ \Illuminate\Support\Str::plural('child', $b->num_children) }}@endif |
| **Status** | {{ ucfirst($b->status) }} |
</x-mail::table>
