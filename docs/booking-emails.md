# Booking emails

## What is sent

| When | To | Subject |
|---|---|---|
| A booking is made on the website | Guest | Booking received – payment pending (with the bank details, QR and upload link; "We have received your booking request" when no price is set yet) |
| A booking is made on the website | Admins of the area and Super Administrators | New booking {ref}: {area}, {date} |
| Staff create a booking in the admin panel* | Guest | We have received your booking request |
| Staff set a booking to Confirmed* | Guest | Your booking is confirmed |
| Staff set a booking to Cancelled* | Guest | Your booking has been cancelled |
| Staff change the dates, guests or accommodation* | Guest | Your booking has been changed |
| A pending request passes the hold time (only if one is set) | Guest | Your booking request has lapsed |

\* Staff can untick **Email the guest** on the form. The box is ticked by
default. Setting a booking to Pending or Completed sends nothing.

Staff alerts go to active users with the Super Administrator role, and to
active Admins who can approve bookings in the booking's area. Staff and
Viewers do not get them. The alert's reply-to is the guest.

## What the guest email contains

It is sent as "Borneo Refugia Adventure" with the logo and website colours,
using the same layout as the enquiry acknowledgement (docs/enquiries.md).
Staff alerts use it too.

The booking details (reference, area, package, accommodation, dates, guests,
status) and the price, laid out as on the website: lines still to be priced
say "To confirm", tax is shown where it applies, and a confirmed booking
shows what is still due. While a booking is unpaid, the received, changed and
confirmed emails include how to pay (docs/rooms-and-payments.md).

**View your booking** opens the booking's page on any device without signing
in. The link is signed and valid for 365 days (`BOOKING_EMAIL_LINK_DAYS`). A
changed or copied link is refused, and the guest is sent to Track Booking.

Replies go to the area's contact email when it is set.

## When sending fails

Sending never stops the booking action. The email is sent straight away. If
the mail server cannot be reached (15-second time-out), the email is put on
the queue. The scheduler runs `queue:work --stop-when-empty` every minute,
and each email is tried up to 5 times: after 1 minute, 5 minutes, 15 minutes
and 1 hour. The booking's timeline shows **Email sent** or **Email not sent
yet**. Emails that fail every try are listed by `php artisan queue:failed`.

## Settings (.env)

| Setting | Meaning |
|---|---|
| `BOOKING_EMAILS` | `false` turns every booking email off. Default `true`. |
| `BOOKING_EMAIL_LINK_DAYS` | Days the View your booking link works. Default 365. |
| `BOOKING_PENDING_HOLD_MINUTES` | `0` (default) keeps pending requests until staff act. A number cancels unconfirmed requests older than that, and emails the guest. |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_SCHEME`, `MAIL_USERNAME`, `MAIL_PASSWORD` | The mailbox that sends. Only in the server's .env, never in the repository. |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | The sending address, and the name shown on the failed-update alert, monthly visits report and account emails (e.g. password reset). Booking, enquiry and grievance emails always show "Borneo Refugia Adventure". |
| `MAIL_TIMEOUT` | Seconds to wait for the mail server. Default 15. |

With `MAIL_MAILER=log`, emails are written to `storage/logs/laravel.log`
instead of being sent.

## Code

`App\Services\BookingMailer`, `App\Mail\BookingGuestMail`,
`App\Mail\NewBookingAlertMail`, views in `resources/views/mail/`.
Tests: `tests/Feature/BookingEmailsTest.php`.
