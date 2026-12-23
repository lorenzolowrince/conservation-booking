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

    // Country of each visit, from DB-IP's free "IP to Country Lite" database
    // (CC BY 4.0: pages showing countries must credit DB-IP), downloaded
    // monthly by `php artisan visits:geo-update`. The IP address is used
    // only for this lookup; just the two-letter country code is kept.
    'geo' => [
        'path' => storage_path('app/visits/dbip-country-lite.mmdb'),
        'url' => 'https://download.db-ip.com/free/dbip-country-lite-%s.mmdb.gz', // %s = YYYY-MM
    ],

    // Visits and page views older than this are deleted every night
    // (`php artisan visits:prune`), so year-on-year comparison still works.
    'keep_months' => 25,

    // Paths never counted, even if the script is loaded there.
    'excluded_paths' => ['/admin', '/login', '/register', '/password', '/forgot-password', '/reset-password', '/verify-email', '/confirm-password', '/profile'],
];
