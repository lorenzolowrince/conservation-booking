<x-mail::brand-message>
# New enquiry from the website

**{{ $e->name }}** sent an enquiry: **{{ $e->type_label }}**.

@include('mail._enquiry-details')

<x-mail::table>
| | |
|:--|:--|
| **Email** | {{ $e->email }} |
| **Contact number** | {{ str_replace('|', '/', $e->phone) }} |
| **Nationality** | {{ str_replace('|', '/', $e->nationality) }} |
</x-mail::table>

@if($e->message)
**Message:**

{{ $e->message }}
@endif

<x-mail::button :url="route('admin.enquiries.show', $e)">
Open the enquiry
</x-mail::button>

Replying to this email writes to {{ $e->name }}.
</x-mail::brand-message>
