<?php

namespace App\Services;

use App\Models\ChangelogEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Figures for Admin > System Changelog and its downloads: the period asked
 * for, the header tiles, the summary, the breakdown and the list query.
 * Periods are worked out in Malaysian time, then turned into UTC for the
 * query. Hidden entries are never counted.
 */
class ChangelogReport
{
    public const PERIODS = ['day' => 'Day', 'week' => 'Week', 'month' => 'Month', 'year' => 'Year', 'range' => 'Date range'];

    public string $period;

    public Carbon $from;   // display time, start of the first day

    public Carbon $to;     // display time, end of the last day

    public Carbon $anchor;

    public ?string $search;

    public ?string $category;

    public bool $showHidden;

    public string $group;  // day | deploy

    public static function fromRequest(Request $request, bool $mayShowHidden): self
    {
        $r = new self();
        $tz = ChangelogEntry::DISPLAY_TIMEZONE;
        $r->period = array_key_exists((string) $request->query('period'), self::PERIODS) ? $request->query('period') : 'month';
        $r->anchor = self::date($request->query('date')) ?? now($tz)->startOfDay();

        if ($r->period === 'range') {
            $from = self::date($request->query('from')) ?? $r->anchor->copy()->startOfMonth();
            $to = self::date($request->query('to')) ?? $r->anchor->copy();
            if ($from->gt($to)) {
                [$from, $to] = [$to, $from];
            }
            $r->from = $from->startOfDay();
            $r->to = $to->endOfDay();
        } else {
            [$r->from, $r->to] = match ($r->period) {
                'day' => [$r->anchor->copy()->startOfDay(), $r->anchor->copy()->endOfDay()],
                'week' => [$r->anchor->copy()->startOfWeek(Carbon::MONDAY), $r->anchor->copy()->endOfWeek(Carbon::SUNDAY)],
                'year' => [$r->anchor->copy()->startOfYear(), $r->anchor->copy()->endOfYear()],
                default => [$r->anchor->copy()->startOfMonth(), $r->anchor->copy()->endOfMonth()],
            };
        }

        $r->search = trim((string) $request->query('q')) ?: null;
        $r->search = $r->search ? mb_substr($r->search, 0, 100) : null;
        $r->category = array_key_exists((string) $request->query('category'), ChangelogEntry::CATEGORIES) ? $request->query('category') : null;
        $r->showHidden = $mayShowHidden && $request->boolean('show_hidden');
        $r->group = $request->query('group') === 'deploy' ? 'deploy' : 'day';

        return $r;
    }

    /** A strict Y-m-d date in display time, or null. */
    public static function date(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            $d = Carbon::createFromFormat('!Y-m-d', $value, ChangelogEntry::DISPLAY_TIMEZONE);
        } catch (\Throwable) {
            return null;
        }

        return $d && $d->format('Y-m-d') === $value ? $d : null;
    }

    public function label(): string
    {
        return match ($this->period) {
            'day' => $this->from->format('l, j F Y'),
            'week' => 'Week of ' . $this->from->format('j M') . ' – ' . $this->to->format('j M Y'),
            'month' => $this->from->format('F Y'),
            'year' => $this->from->format('Y'),
            default => $this->from->format('j M Y') . ' – ' . $this->to->format('j M Y'),
        };
    }

    /** Previous and next anchors for the arrows (null for a date range). */
    public function step(int $direction): ?string
    {
        $a = $this->anchor->copy();

        return match ($this->period) {
            'day' => $a->addDays($direction)->toDateString(),
            'week' => $a->addWeeks($direction)->toDateString(),
            'month' => $a->startOfMonth()->addMonthsNoOverflow($direction)->toDateString(),
            'year' => $a->startOfYear()->addYears($direction)->toDateString(),
            default => null,
        };
    }

    /** Rows in the period, with the list filters (search, category, hidden). */
    public function query(): Builder
    {
        return ChangelogEntry::query()
            ->whereBetween('committed_at', [$this->from->copy()->utc(), $this->to->copy()->utc()])
            ->when(! $this->showHidden, fn ($q) => $q->where('hidden', false))
            ->when($this->category, fn ($q) => $q->where('category', $this->category))
            ->when($this->search, function ($q) {
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $this->search) . '%';
                $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('summary', 'like', $like)->orWhere('description', 'like', $like));
            });
    }

    /** Rows counted in the figures: the period's visible rows, with the search and category filters. */
    private function counted(): Collection
    {
        return (clone $this->query())->where('hidden', false)->get(['id', 'committed_at', 'deployed_at', 'category', 'source', 'files_changed', 'insertions', 'deletions']);
    }

    /** Header tiles: today, this week, this month, this year, all time (visible rows). */
    public static function tiles(): array
    {
        $tz = ChangelogEntry::DISPLAY_TIMEZONE;
        $now = now($tz);
        $count = fn (?Carbon $from) => ChangelogEntry::visible()
            ->when($from, fn ($q) => $q->where('committed_at', '>=', $from->copy()->utc()))->count();

        return [
            'Today' => $count($now->copy()->startOfDay()),
            'This week' => $count($now->copy()->startOfWeek(Carbon::MONDAY)),
            'This month' => $count($now->copy()->startOfMonth()),
            'This year' => $count($now->copy()->startOfYear()),
            'All time' => $count(null),
        ];
    }

    public function summary(): array
    {
        $rows = $this->counted();
        $byCategory = [];
        foreach (array_keys(ChangelogEntry::CATEGORIES) as $key) {
            $byCategory[$key] = $rows->where('category', $key)->count();
        }

        return [
            'total' => $rows->count(),
            'by_category' => $byCategory,
            'files' => (int) $rows->sum('files_changed'),
            'insertions' => (int) $rows->sum('insertions'),
            'deletions' => (int) $rows->sum('deletions'),
            'active_days' => $rows->map(fn ($r) => $r->committed_at->copy()->timezone(ChangelogEntry::DISPLAY_TIMEZONE)->toDateString())->unique()->count(),
            'deployed' => $rows->whereNotNull('deployed_at')->count(),
            'manual' => $rows->where('source', ChangelogEntry::SOURCE_MANUAL)->count(),
        ];
    }

    /** Year → months, month → weeks, long ranges → months, otherwise days. */
    public function breakdownUnit(): string
    {
        return match (true) {
            $this->period === 'year' => 'month',
            $this->period === 'month' => 'week',
            $this->period === 'range' && $this->from->diffInDays($this->to) > 62 => 'month',
            default => 'day',
        };
    }

    /** @return array{unit: string, rows: list<array{label: string, counts: array<string,int>, total: int}>, totals: array<string,int>, total: int, max: int} */
    public function breakdown(): array
    {
        $unit = $this->breakdownUnit();
        $buckets = [];
        $cursor = $this->from->copy();
        while ($cursor->lte($this->to)) {
            [$start, $end, $label] = match ($unit) {
                'month' => [$cursor->copy()->startOfMonth()->max($this->from), $cursor->copy()->endOfMonth()->min($this->to), $cursor->format('F Y')],
                'week' => [$cursor->copy(), $cursor->copy()->endOfWeek(Carbon::SUNDAY)->min($this->to), null],
                default => [$cursor->copy()->startOfDay(), $cursor->copy()->endOfDay(), $cursor->format('D j M')],
            };
            $label ??= $start->format('j M') . ($start->isSameDay($end) ? '' : ' – ' . $end->format('j M'));
            $buckets[] = ['start' => $start, 'end' => $end, 'label' => $label, 'counts' => array_fill_keys(array_keys(ChangelogEntry::CATEGORIES), 0)];
            $cursor = $end->copy()->addSecond()->startOfDay();
        }

        foreach ($this->counted() as $row) {
            $at = $row->committed_at->copy()->timezone(ChangelogEntry::DISPLAY_TIMEZONE);
            foreach ($buckets as &$b) {
                if ($at->between($b['start'], $b['end'])) {
                    if (isset($b['counts'][$row->category])) {
                        $b['counts'][$row->category]++;
                    }
                    break;
                }
            }
            unset($b);
        }

        $rows = array_map(fn ($b) => ['label' => $b['label'], 'counts' => $b['counts'], 'total' => array_sum($b['counts'])], $buckets);
        $totals = array_fill_keys(array_keys(ChangelogEntry::CATEGORIES), 0);
        foreach ($rows as $r) {
            foreach ($r['counts'] as $k => $n) {
                $totals[$k] += $n;
            }
        }

        return ['unit' => $unit, 'rows' => $rows, 'totals' => $totals, 'total' => array_sum($totals),
            'max' => max([1, ...array_column($rows, 'total')])];
    }

    /** Query string of the current filter, for links and downloads. */
    public function params(array $extra = []): array
    {
        return array_filter([
            'period' => $this->period,
            'date' => $this->period === 'range' ? null : $this->anchor->toDateString(),
            'from' => $this->period === 'range' ? $this->from->toDateString() : null,
            'to' => $this->period === 'range' ? $this->to->toDateString() : null,
            'q' => $this->search,
            'category' => $this->category,
            'show_hidden' => $this->showHidden ? 1 : null,
            'group' => $this->group === 'deploy' ? 'deploy' : null,
        ] + $extra, fn ($v) => $v !== null && $v !== '');
    }

    public function fileName(string $ext): string
    {
        return 'System_Changelog_' . $this->from->format('Y-m-d') . '-' . $this->to->format('Y-m-d') . '.' . $ext;
    }
}
