<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class ReportExport implements FromArray, ShouldAutoSize, WithEvents, WithTitle
{
    /**
     * @param  array<int, array<int, mixed>>  $rows
     */
    public function __construct(private array $rows, private string $title = 'Report') {}

    public function array(): array
    {
        return $this->rows;
    }

    public function title(): string
    {
        return $this->title;
    }

    /**
     * @return array<string, callable>
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $highestRow = $sheet->getHighestRow();

                $sheet->getStyle('A1')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '3F2E12']],
                ]);
                $sheet->getStyle('A2:A3')->applyFromArray([
                    'font' => ['color' => ['rgb' => '6B7280']],
                ]);

                foreach ($this->rows as $index => $row) {
                    $excelRow = $index + 1;

                    // Section headings are single-cell rows between blank rows.
                    $isSection = count($row) === 1 && is_string($row[0] ?? null) && $excelRow > 1;

                    if ($isSection) {
                        $sheet->getStyle("A{$excelRow}")->applyFromArray([
                            'font' => ['bold' => true, 'size' => 11, 'color' => ['rgb' => '3F2E12']],
                            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F3F0E8']],
                        ]);
                    }

                    $previous = $this->rows[$index - 1] ?? [];

                    if (($row[0] ?? null) === 'Grand total') {
                        $lastColumn = chr(64 + count($row));
                        $sheet->getStyle("A{$excelRow}:{$lastColumn}{$excelRow}")->applyFromArray([
                            'font' => ['bold' => true],
                            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F3F0E8']],
                        ]);
                    }

                    if ($excelRow > 1 && count($previous) === 1 && count($row) > 1) {
                        $lastColumn = chr(64 + count($row));
                        $sheet->getStyle("A{$excelRow}:{$lastColumn}{$excelRow}")->applyFromArray([
                            'font' => ['bold' => true],
                        ]);
                    }
                }

                $sheet->freezePane('A2');
                $sheet->getStyle("A1:A{$highestRow}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
            },
        ];
    }
}
