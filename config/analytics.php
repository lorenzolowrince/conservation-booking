<?php

/*
|--------------------------------------------------------------------------
| Website analytics (App\Analytics)
|--------------------------------------------------------------------------
| A self-contained, multi-website analytics module. Every registered website
| (analytics_websites) gets a public tracking ID and installs /a/script.js.
| See docs/analytics.md.
*/

return [

    // Master switch: off = the receiving endpoint accepts nothing and this
    // site stops including the tracking script.
    'enabled' => env('ANALYTICS_ENABLED', true),

    // A visit (session) ends after this many minutes without activity.
    'session_timeout' => 30,

    // Raw visits, page views and events are deleted after this many months
    // (each website can set its own); daily totals are kept.
    'retention_months' => 13,

    // Country lookup: DB-IP "IP to Country Lite" (CC BY 4.0), downloaded
    // monthly by `php artisan analytics:geo-update`. Pages that show country
    // data must credit "IP data by DB-IP".
    'geo' => [
        'path' => storage_path('app/analytics/dbip-country-lite.mmdb'),
        'url' => 'https://download.db-ip.com/free/dbip-country-lite-%s.mmdb.gz', // %s = YYYY-MM
    ],

    // Requests per minute to the receiving endpoint.
    'rate_limit' => [
        'per_ip' => 120,
        'per_website' => 6000,
    ],

    // Custom event properties: at most this many, short scalar values only.
    'max_properties' => 10,

    // Requests larger than this (bytes) are refused.
    'max_payload' => 8192,

    // Version of public/a/script.js (keep in step with the file header).
    'script_version' => '1.0.0',
];
