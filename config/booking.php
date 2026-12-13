<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Pending Booking Hold Window
    |--------------------------------------------------------------------------
    |
    | How long (in minutes) a "pending" booking holds its inventory before
    | the bookings:expire-stale scheduled command auto-cancels it. 0 (the
    | default) = never: a request stays pending until staff confirm or
    | cancel it.
    |
    */

    'pending_hold_minutes' => (int) env('BOOKING_PENDING_HOLD_MINUTES', 0),

    /*
    | Booking emails (see docs/booking-emails.md). Set BOOKING_EMAILS=false to
    | stop all of them without touching the mail settings.
    */
    'emails' => (bool) env('BOOKING_EMAILS', true),

    /** How long the "view your booking" link in guest emails keeps working. */
    'email_link_days' => (int) env('BOOKING_EMAIL_LINK_DAYS', 365),

];
