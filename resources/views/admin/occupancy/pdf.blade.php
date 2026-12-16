<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $meta['title'] }}</title>
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1d1c19; }
    h1 { font-size: 16px; margin: 0 0 4px; color: #2b4b34; }
    h2 { font-size: 11.5px; margin: 16px 0 6px; color: #2b4b34; }
    .meta { color: #6e695e; margin-bottom: 8px; }
    table { width: 100%; border-collapse: collapse; page-break-inside: auto; }
    tr { page-break-inside: avoid; }
    th { text-align: left; background: #f0eee9; padding: 4px 5px; font-weight: bold; }
    td { padding: 3px 5px; border-bottom: 1px solid #e3e0d8; }
    .note { color: #6e695e; font-style: italic; }
    ul { margin: 4px 0 0 14px; padding: 0; }
</style>
</head>
<body>
    <h1>{{ $meta['title'] }}</h1>
    <div class="meta">Period: {{ $meta['period'] }} · Areas: {{ $meta['areas'] }} · Generated {{ $meta['generated'] }} (Malaysia time)</div>
    <p class="note">Occupancy counts confirmed, checked-in and completed bookings over operational rooms; pending bookings are shown apart and never counted. Forecast figures are estimates.</p>

    @if($alerts)
    <h2>Alerts</h2>
    <ul>@foreach($alerts as $a)<li><strong>{{ $a['title'] }}:</strong> {{ $a['text'] }}</li>@endforeach</ul>
    @endif
    @if($insights)
    <h2>Insights</h2>
    <ul>@foreach($insights as $i)<li>{{ $i }}</li>@endforeach</ul>
    @endif

    @foreach($tables as $title => [$head, $rows])
    <h2>{{ $title }}</h2>
    @if(empty($rows))
        <p class="note">Nothing to show.</p>
    @else
    <table>
        <thead><tr>@foreach($head as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
        <tbody>@foreach($rows as $r)<tr>@foreach($r as $cell)<td>{{ $cell }}</td>@endforeach</tr>@endforeach</tbody>
    </table>
    @endif
    @endforeach
</body>
</html>
