{{--
    Notice shown while booking is paused. Self-contained (inline CSS, no
    compiled assets, no database) because deploy/hostinger.sh pre-renders it
    with `artisan down --render=system.maintenance`: during the update it is
    served by public/index.php without starting the application.

    It polls /system-status and reloads once the system is back to normal.
--}}
@php
    $notice = \App\Services\SystemStatus::noticeFor($state ?? \App\Services\SystemStatus::UPDATING);
    $title = $title ?? $notice['title'];
    $message = $message ?? $notice['message'];
    // Estimated completion time, read when the page is rendered (also when it
    // is pre-rendered at the start of a deployment). Never fails the page.
    $estimate = $estimate ?? rescue(fn () => app(\App\Services\SystemStatus::class)->estimateText(), null, false);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ ucwords(strtolower($title)) }} — Yayasan Sabah Conservation</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        html, body { margin: 0; height: 100%; }
        body {
            font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background: #052e16 radial-gradient(ellipse at top, #14532d 0%, #052e16 70%);
            color: #f0fdf4;
            display: flex; align-items: center; justify-content: center;
            padding: 24px;
        }
        .card {
            width: 100%; max-width: 560px; text-align: center;
            background: rgba(255,255,255,0.06);
            border: 1px solid rgba(255,255,255,0.12);
            border-radius: 20px; padding: 40px 28px;
        }
        .brand { font-size: 13px; letter-spacing: .08em; text-transform: uppercase; color: #86efac; margin: 0 0 28px; }
        .spinner {
            width: 56px; height: 56px; margin: 0 auto 28px;
            border-radius: 50%;
            border: 5px solid rgba(255,255,255,0.15);
            border-top-color: #4ade80;
            animation: spin 1s linear infinite;
        }
        @keyframes spin { to { transform: rotate(360deg); } }
        @media (prefers-reduced-motion: reduce) { .spinner { animation-duration: 3s; } }
        h1 { font-size: 22px; letter-spacing: .06em; margin: 0 0 16px; font-weight: 700; color: #fff; }
        p { font-size: 16px; line-height: 1.6; margin: 0 0 12px; color: #dcfce7; }
        .bar { height: 4px; background: rgba(255,255,255,0.12); border-radius: 4px; overflow: hidden; margin: 28px 0 16px; }
        .bar span { display: block; height: 100%; width: 40%; background: #4ade80; border-radius: 4px; animation: slide 1.6s ease-in-out infinite; }
        @keyframes slide { 0% { transform: translateX(-100%); } 100% { transform: translateX(250%); } }
        @media (prefers-reduced-motion: reduce) { .bar span { animation: none; width: 100%; opacity: .5; } }
        .eta { font-weight: 600; color: #fff; }
        .small { font-size: 13px; color: #86efac; margin: 0; }
    </style>
</head>
<body>
    <main class="card" role="main">
        <p class="brand">Yayasan Sabah Conservation</p>
        <div class="spinner" role="progressbar" aria-label="Update in progress"></div>
        <h1>{{ $title }}</h1>
        <p>{{ $message }}</p>
        @if($estimate)<p class="eta">{{ $estimate }}</p>@endif
        <div class="bar" aria-hidden="true"><span></span></div>
        <p class="small" aria-live="polite" id="status-note">This page refreshes by itself when the system is ready.</p>
    </main>
    <script>
        (function () {
            // Reload once the backend reports normal operation. A 503 (site
            // fully down for the update) or a network error means "not yet".
            function check() {
                fetch('/system-status', { cache: 'no-store', headers: { 'Accept': 'application/json' } })
                    .then(function (r) { return r.ok ? r.json() : null; })
                    .then(function (s) { if (s && s.blocked === false) { location.reload(); } })
                    .catch(function () {})
                    .then(function () { setTimeout(check, 10000); });
            }
            setTimeout(check, 10000);
        })();
    </script>
</body>
</html>
