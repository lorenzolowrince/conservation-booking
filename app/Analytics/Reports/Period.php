<?php

namespace App\Analytics\Reports;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * The date range a dashboard shows, in the website's own time zone, and the
 * period it is compared with: the same length of time just before. When the
 * range runs up to now (today, last 7 days...), the comparison is cut at the
 * same point, so a half-finished day is never compared with a whole one.
 */
final class Period
{
    public const PRESETS = [
        'today' => 'Today',
        'yesterday' => 'Yesterday',
        '7d' => 'Last 7 days',
        '30d' => 'Last 30 days',
        '90d' => 'Last 90 days',
        'month' => 'This month',
        'lastmonth' => 'Last month',
        '12m' => 'Last 12 months',
        'custom' => 'Choose dates…',
    ];

    public const DEFAULT = '30d';

    /** Longest custom range, in days. */
    public const MAX_DAYS = 1100;

    private function __construct(
        public readonly string $key,
        public readonly string $timezone,
        /** First moment, local time. */
        public readonly CarbonImmutable $start,
        /** End of the range (exclusive), local time; may be in the future. */
        public readonly CarbonImmutable $end,
        public readonly CarbonImmutable $now,
    ) {}

    public static function fromRequest(Request $request, string $timezone, ?CarbonImmutable $now = null): self
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone($timezone);
        $key = (string) $request->query('period', self::DEFAULT);
        $today = $now->startOfDay();

        if ($key === 'custom') {
            $from = self::date($request->query('from'), $timezone);
            $to = self::date($request->query('to'), $timezone);
            if ($from && $to) {
                if ($to->lt($from)) {
                    [$from, $to] = [$to, $from];
                }
                $to = $to->addDay();
                if ($from->diffInDays($to) > self::MAX_DAYS) {
                    $from = $to->subDays(self::MAX_DAYS);
                }

                return new self('custom', $timezone, $from, $to, $now);
            }
            $key = self::DEFAULT;
        }

        [$start, $end] = match ($key) {
            'today' => [$today, $today->addDay()],
            'yesterday' => [$today->subDay(), $today],
            '7d' => [$today->subDays(6), $today->addDay()],
            '90d' => [$today->subDays(89), $today->addDay()],
            'month' => [$today->startOfMonth(), $today->addDay()],
            'lastmonth' => [$today->subMonthNoOverflow()->startOfMonth(), $today->startOfMonth()],
            '12m' => [$today->subMonthsNoOverflow(11)->startOfMonth(), $today->addDay()],
            default => [$today->subDays(29), $today->addDay()],
        };

        return new self(array_key_exists($key, self::PRESETS) ? $key : self::DEFAULT, $timezone, $start, $end, $now);
    }

    private static function date(mixed $value, string $timezone): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, $timezone);
        } catch (\Throwable) {
            return null;
        }

        return $date && $date->format('Y-m-d') === $value && $date->year >= 2000 ? $date : null;
    }

    /** Where the data stops: the end of the range, or now if that is sooner. */
    public function effectiveEnd(): CarbonImmutable
    {
        return $this->end->lt($this->now) ? $this->end : $this->now;
    }

    /** [start, end) in UTC, for queries. */
    public function utc(): array
    {
        return [$this->start->utc(), $this->effectiveEnd()->utc()];
    }

    /** The comparison period, [start, end) in UTC. */
    public function previousUtc(): array
    {
        $length = (int) $this->start->diffInSeconds($this->end, true);
        $elapsed = (int) $this->start->diffInSeconds($this->effectiveEnd(), true);
        $start = $this->start->subSeconds($length);

        return [$start->utc(), $start->addSeconds($elapsed)->utc()];
    }

    public function previousLabel(): string
    {
        [$start, $end] = $this->previousUtc();

        return self::range($start->setTimezone($this->timezone), $end->setTimezone($this->timezone)->subSecond());
    }

    public function label(): string
    {
        return self::range($this->start, $this->end->subSecond());
    }

    private static function range(CarbonImmutable $from, CarbonImmutable $to): string
    {
        if ($from->isSameDay($to)) {
            return $from->format('j M Y');
        }

        return $from->year === $to->year
            ? $from->format('j M').' – '.$to->format('j M Y')
            : $from->format('j M Y').' – '.$to->format('j M Y');
    }

    /** hour | day | month: how finely the trend chart is split. */
    public function unit(): string
    {
        $days = $this->start->diffInDays($this->end, true);

        return match (true) {
            $days <= 2 => 'hour',
            $days <= 92 => 'day',
            default => 'month',
        };
    }

    /**
     * Every point on the trend chart: key (as the SQL bucket gives it) => label.
     *
     * @return array<string, string>
     */
    public function buckets(): array
    {
        $unit = $this->unit();
        $format = ['hour' => 'Y-m-d H', 'day' => 'Y-m-d', 'month' => 'Y-m'][$unit];
        $label = ['hour' => $this->start->diffInDays($this->end, true) > 1 ? 'D ga' : 'ga', 'day' => 'j M', 'month' => 'M Y'][$unit];

        $out = [];
        for ($t = $this->start; $t->lt($this->end); $t = $t->add(1, $unit)) {
            $out[$t->format($format)] = $t->format($label);
        }

        return $out;
    }

    /** Minutes the website's clock is ahead of UTC at the start of the range. */
    public function offsetMinutes(): int
    {
        return intdiv($this->start->getOffset(), 60);
    }

    /** Query string values for links that keep this period. */
    public function query(): array
    {
        return $this->key === 'custom'
            ? ['period' => 'custom', 'from' => $this->start->format('Y-m-d'), 'to' => $this->end->subDay()->format('Y-m-d')]
            : ['period' => $this->key];
    }
}
