<x-mail::brand-message>
# Thank you, {{ $e->name }}

We've received your enquiry and our team will reply to this email address as soon as possible.

@include('mail._enquiry-details')

@if($e->message)
**Your message:**

{{ $e->message }}
@endif

Please quote **{{ $e->reference }}** if you contact us about this enquiry.

Borneo Refugia Adventure<br>
A wholly-owned company of Yayasan Sabah
</x-mail::brand-message>
