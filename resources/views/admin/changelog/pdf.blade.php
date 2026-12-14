<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>System Changelog – {{ $report->label() }}</title>
<style>
    @page { margin: 16mm 13mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1d1c19; }
    h1 { font-size: 16px; margin: 0 0 3px; color: #2b4b34; }
    h2 { font-size: 11px; margin: 14px 0 6px; color: #2b4b34; }
    h3 { font-size: 9.5px; margin: 10px 0 3px; color: #6e695e; text-transform: uppercase; letter-spacing: .4px; }
    .meta { color: #6e695e; margin-bottom: 8px; }
    table { width: 100%; border-collapse: collapse; }
    tr { page-break-inside: avoid; }
    th { text-align: left; background: #f0eee9; padding: 3px 5px; font-weight: bold; }
    td { padding: 3px 5px; border-bottom: 1px solid #e3e0d8; vertical-align: top; }
    .num { text-align: right; }
    .badge { display: inline-block; padding: 1px 5px; border-radius: 3px; color: #fff; font-size: 7.5px; font-weight: bold; }
    .muted { color: #6e695e; }
    .desc { color: #3d3a33; white-space: pre-line; margin-top: 2px; }
    .summary td { border: none; padding: 2px 8px 2px 0; }
</style>
</head>
<body>
    <h1>System Changelog</h1>
    <div class="meta">
        {{ $report->label() }}@if($report->search) · search “{{ $report->search }}”@endif @if($report->category) · {{ \App\Models\ChangelogEntry::CATEGORIES[$report->category][0] }}@endif<br>
        Printed by {{ $printedBy }} at {{ $printedAt->format('j M Y, H:i') }} (Malaysia time)
    </div>

    <h2>Summary</h2>
    <table class="summary">
        <tr>
            <td><strong>{{ $summary['total'] }}</strong> changes</td>
            <td>{{ $summary['files'] }} files changed</td>
            <td>+{{ number_format($summary['insertions']) }} / −{{ number_format($summary['deletions']) }} lines</td>
            <td>{{ $summary['active_days'] }} active days</td>
            <td>{{ $summary['deployed'] }} deployed</td>
            <td>{{ $summary['manual'] }} added by hand</td>
        </tr>
    </table>
    <table class="summary" style="margin-top:4px">
        <tr>
            @foreach(\App\Models\ChangelogEntry::CATEGORIES as $key => [$label])
            <td><span class="badge" style="background: {{ \App\Models\ChangelogEntry::CATEGORY_HEX[$key] }}">{{ $label }}</span> {{ $summary['by_category'][$key] }}</td>
            @endforeach
        </tr>
    </table>

    <h2>Breakdown by {{ $breakdown['unit'] }}</h2>
    <table>
        <thead>
            <tr>
                <th>{{ ucfirst($breakdown['unit']) }}</th>
                @foreach(\App\Models\ChangelogEntry::CATEGORIES as [$label])<th class="num">{{ $label }}</th>@endforeach
                <th class="num">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($breakdown['rows'] as $row)
            <tr>
                <td>{{ $row['label'] }}</td>
                @foreach($row['counts'] as $n)<td class="num">{{ $n ?: '' }}</td>@endforeach
                <td class="num"><strong>{{ $row['total'] }}</strong></td>
            </tr>
            @endforeach
            <tr>
                <th>Total</th>
                @foreach($breakdown['totals'] as $n)<th class="num">{{ $n }}</th>@endforeach
                <th class="num">{{ $breakdown['total'] }}</th>
            </tr>
        </tbody>
    </table>

    <h2>Changes</h2>
    @forelse($groups as $group)
    <h3>{{ $group['label'] }}</h3>
    <table>
        @foreach($group['entries'] as $e)
        <tr>
            <td style="width: 36px" class="muted">{{ $e->local_committed_at->format('H:i') }}</td>
            <td style="width: 78px"><span class="badge" style="background: {{ \App\Models\ChangelogEntry::CATEGORY_HEX[$e->category] ?? '#9a958a' }}">{{ $e->category_label }}</span></td>
            <td>
                <strong>{{ $e->display_title }}</strong>@if($e->hidden) <span class="muted">(hidden)</span>@endif
                @if($e->description)<div class="desc">{{ \Illuminate\Support\Str::limit($e->description, 600) }}</div>@endif
            </td>
            <td style="width: 110px" class="muted">
                {{ $e->isManual() ? 'Manual' : $e->short_hash . ' · +' . $e->insertions . ' −' . $e->deletions }}<br>
                {{ $e->deployed_at ? 'Deployed ' . $e->local_deployed_at->format('j M H:i') : ($e->isManual() ? '' : 'Not yet deployed') }}
            </td>
        </tr>
        @endforeach
    </table>
    @empty
    <p class="muted">No changes in this period.</p>
    @endforelse
</body>
</html>
