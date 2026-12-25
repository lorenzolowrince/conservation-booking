<x-mail::brand-message>
# Reset your password

You are receiving this email because we received a password reset request for your account.

<x-mail::button :url="$url">
Reset password
</x-mail::button>

This password reset link will expire in {{ $minutes }} minutes.

If you did not request a password reset, no further action is required.

If the button does not work, copy this address into your web browser:<br>
[{{ $url }}]({{ $url }})

Borneo Refugia Adventure<br>
A wholly-owned company of Yayasan Sabah
</x-mail::brand-message>
