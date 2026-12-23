@php
    $now = $overview['now'];
    $change = fn ($k) => $overview['change'][$k] === null ? '' : ' (' . ($overview['change'][$k] >= 0 ? '+' : '-') . number_format(abs($overview['change'][$k]), 0) . '% on the month before)';
@endphp
Website visits for {{ $period }}, borneorefugia.com.my

Visitors:        {{ number_format($now['visitors']) }}{{ $change('visitors') }}
Visits:          {{ number_format($now['visits']) }}{{ $change('visits') }}
Page views:      {{ number_format($now['views']) }}{{ $change('views') }}
Bounce rate:     {{ $now['bounce_rate'] === null ? '-' : number_format($now['bounce_rate'], 1) . '%' }}

Most viewed pages
@forelse($pages as $p)
- {{ $p['path'] }}: {{ number_format($p['views']) }} views
@empty
- None
@endforelse

How visitors found the website
@forelse($channels as $c)
- {{ $c['label'] }}: {{ number_format($c['visits']) }} visits ({{ number_format($c['share'], 0) }}%)
@empty
- None
@endforelse

Top countries
@forelse($countries as $c)
- {{ $c['label'] }}: {{ number_format($c['visits']) }} visits
@empty
- None
@endforelse

Visitors are counted once a day, so someone who visited on three days counts
three times. Bots and signed-in staff are not counted.

Full figures: {{ $link }}

You receive this because you were chosen on Admin > Website Visits. Ask a
Super Admin to remove you there.
