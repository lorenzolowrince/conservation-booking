<?php

namespace App\Exports;

use App\Models\ChangelogEntry;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** The System Changelog list as a worksheet: bold frozen header, wrapped text. */
class ChangelogExport implements FromArray, WithStyles, WithColumnWidths, WithTitle
{
    /** @param Collection<int, ChangelogEntry> $entries */
    public function __construct(private Collection $entries) {}

    public function array(): array
    {
        // Text that starts like a formula is stored as text.
        $safe = fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v;
        $rows = [['Date', 'Time', 'Category', 'Title', 'Description', 'Files', 'Lines added', 'Lines removed', 'Deployed', 'Reference']];
        foreach ($this->entries as $e) {
            $at = $e->local_committed_at;
            $rows[] = array_map($safe, [
                $at->format('Y-m-d'), $at->format('H:i'), $e->category_label, $e->display_title,
                (string) $e->description, $e->files_changed, $e->insertions, $e->deletions,
                $e->local_deployed_at?->format('Y-m-d H:i') ?? 'Not yet',
                $e->commit_hash ?? 'Manual',
            ]);
        }

        return $rows;
    }

    public function title(): string
    {
        return 'System Changelog';
    }

    public function columnWidths(): array
    {
        return ['A' => 12, 'B' => 7, 'C' => 18, 'D' => 50, 'E' => 70, 'F' => 7, 'G' => 11, 'H' => 13, 'I' => 17, 'J' => 42];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->freezePane('A2');
        $last = $sheet->getHighestRow();
        $sheet->getStyle("A1:J{$last}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);

        return [1 => ['font' => ['bold' => true]]];
    }
}
