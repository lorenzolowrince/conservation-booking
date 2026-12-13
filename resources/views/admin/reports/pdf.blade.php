<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $meta['title'] }}</title>
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 9.5px; color: #1d1c19; }
    h1 { font-size: 16px; margin: 0 0 4px; color: #2b4b34; }
    h2 { font-size: 11.5px; margin: 16px 0 6px; color: #2b4b34; }
    .meta { color: #6e695e; margin-bottom: 8px; }
    table { width: 100%; border-collapse: collapse; page-break-inside: auto; }
    tr { page-break-inside: avoid; }
    th { text-align: left; background: #f0eee9; padding: 4px 6px; font-weight: bold; }
    td { padding: 3px 6px; border-bottom: 1px solid #e3e0d8; }
    .num { text-align: right; }
    .note { color: #6e695e; font-style: italic; }
</style>
</head>
<body>
    <h1>{{ $meta['title'] }}</h1>
    <div class="meta">
        Period: {{ $meta['period'] }} · Areas: {{ $meta['areas'] }}<br>
        Generated {{ $meta['generated'] }} by {{ $meta['by'] }}
    </div>
    @if($meta['finance_note'])<p class="note">{{ $meta['finance_note'] }}</p>@endif
    @if($finance)<p class="note">Booking value is what bookings are worth; collected is money actually received, less refunds.</p>@endif

    @foreach($tables as $title => [$head, $rows])
    <h2>{{ $title }}</h2>
    @if(empty($rows))
        <p class="note">Nothing for this selection.</p>
    @else
    <table>
        <thead><tr>@foreach($head as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
        <tbody>
            @foreach($rows as $row)
            <tr>@foreach($row as $v)<td class="{{ is_int($v) || is_float($v) ? 'num' : '' }}">{{ is_float($v) ? number_format($v, 2) : (is_int($v) ? number_format($v) : $v) }}</td>@endforeach</tr>
            @endforeach
        </tbody>
    </table>
    @endif
    @endforeach
</body>
</html>
