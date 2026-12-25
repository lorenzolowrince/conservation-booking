@php($tz = \App\Services\SystemStatus::DISPLAY_TIMEZONE)
<x-mail::brand-message>
# Dear {{ $g->name }},

@if($kind === 'received')
Thank you for contacting us. Your complaint has been successfully submitted and registered. Our team will review your submission and take the necessary action.
@elseif($kind === 'resolved')
We have completed our review of your complaint. Our response is below.
@else
The status of your complaint has been updated to **{{ $g->status_label }}**. {{ \App\Models\Grievance::STATUS_MEANING[$g->status] ?? '' }}
@endif

<x-mail::table>
| | |
|:--|:--|
| **Complaint reference** | {{ $g->reference }} |
| **Subject** | {{ str_replace('|', '/', $g->subject) }} |
| **Category** | {{ $g->category_label }} |
| **Submitted** | {{ $g->created_at->timezone($tz)->format('d M Y, h:i A') }} |
| **Status** | {{ $g->status_label }} |
</x-mail::table>

@if($response)
**{{ $kind === 'resolved' ? 'Our response' : 'Message from our team' }}:**

{{ $response }}
@endif

Please retain your complaint reference number, **{{ $g->reference }}**, for future enquiries. You can reply to this email if you have anything to add.

Borneo Refugia Adventure<br>
A wholly-owned company of Yayasan Sabah
</x-mail::brand-message>
