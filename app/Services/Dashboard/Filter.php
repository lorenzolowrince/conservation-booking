<?php

namespace App\Services\Dashboard;

use Illuminate\Support\Carbon;

/**
 * The slice of data a dashboard or report shows. areaIds null = every area
 * (Super Admin); financeAreaIds are the areas where money may be shown.
 */
final class Filter
{
    public function __construct(
        public readonly ?array $areaIds,
        public readonly ?array $financeAreaIds,
        public readonly ?Carbon $from = null,
        public readonly ?Carbon $to = null,
        public readonly ?string $status = null,
        public readonly ?int $packageId = null,
        public readonly ?int $accommodationTypeId = null,
        public readonly string $period = 'all',
    ) {}

    public function single(): ?int
    {
        return $this->areaIds !== null && count($this->areaIds) === 1 ? $this->areaIds[0] : null;
    }

    public function periodLabel(): string
    {
        if (! $this->from && ! $this->to) {
            return 'All dates';
        }

        return ($this->from?->format('d M Y') ?? 'Start') . ' – ' . ($this->to?->format('d M Y') ?? 'now');
    }
}
