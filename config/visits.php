<?php

// Website Visits: first-party, cookieless visitor counting (docs/website-visits.md).
return [
    // Off: the script is not loaded and POST /v answers 503.
    'enabled' => env('VISITS_ENABLED', true),

    // "Today" for counting unique visitors (and for the dashboard) is the Malaysian day.
    'timezone' => 'Asia/Kuala_Lumpur',

    // A visit ends after this many minutes without activity.
    'visit_timeout' => 30,

    // Largest request body accepted by POST /v, in bytes.
    'max_payload' => 4096,

    // Pages whose address holds a personal reference: counted under the
    // shortened path only (e.g. /booking/confirmation/DVCA2026... -> /booking/confirmation).
    'collapsed_paths' => ['/booking/confirmation'],

    // Paths never counted, even if the script is loaded there.
    'excluded_paths' => ['/admin', '/login', '/register', '/password', '/forgot-password', '/reset-password', '/verify-email', '/confirm-password', '/profile'],
];
