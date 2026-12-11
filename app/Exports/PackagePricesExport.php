<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

/** D7 export: one row per package price, amounts as numbers. */
class PackagePricesExport implements FromArray, WithHeadings, ShouldAutoSize
{
    public function __construct(private Collection $prices, private array $occupancy)
    {
    }

    public function headings(): array
    {
        return ['Market', 'Room type', 'Stay', 'Occupancy', 'Compulsory', 'Experience', 'Room',
            'Pre-tax rounded', 'SST', 'TTX', 'Final total', 'Manual override', 'Override reason', 'Payable'];
    }

    public function array(): array
    {
        return $this->prices->map(fn ($p) => [
            $p->market === 'LOCAL' ? 'Malaysian' : 'International',
            $p->roomType->name,
            $p->stayDuration->code,
            $this->occupancy[$p->occupancy] ?? $p->occupancy,
            (float) $p->compulsory_fee,
            (float) $p->experience_amount,
            (float) $p->room_amount,
            (float) $p->subtotal_rounded,
            (float) $p->sst_amount,
            (float) $p->ttx_amount,
            (float) $p->final_total,
            $p->manual_override_total === null ? null : (float) $p->manual_override_total,
            $p->override_reason,
            (float) $p->payable(),
        ])->all();
    }
}
