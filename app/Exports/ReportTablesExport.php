<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** One worksheet per report table, with the report's period and areas on top. */
class ReportTablesExport implements Export, WithMultipleSheets
{
    public function __construct(private array $tables, private array $meta) {}

    public function sheets(): array
    {
        $sheets = [];
        foreach ($this->tables as $title => [$head, $rows]) {
            $sheets[] = new class($title, $head, $rows, $this->meta) implements FromArray, WithTitle, ShouldAutoSize, WithStyles {
                public function __construct(private string $title, private array $head, private array $rows, private array $meta) {}

                public function array(): array
                {
                    // Text that starts like a formula is stored as text.
                    $safe = fn ($row) => array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, $row);

                    return array_merge([
                        [$this->meta['title'] . ': ' . $this->title],
                        ['Period: ' . $this->meta['period'] . ' · Areas: ' . $this->meta['areas'] . ' · Generated ' . $this->meta['generated']],
                        [],
                        $this->head,
                    ], array_map($safe, $this->rows));
                }

                public function title(): string
                {
                    return mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', '', $this->title), 0, 31);
                }

                public function styles(Worksheet $sheet): array
                {
                    return [1 => ['font' => ['bold' => true, 'size' => 13]], 4 => ['font' => ['bold' => true]]];
                }
            };
        }

        return $sheets;
    }
}
