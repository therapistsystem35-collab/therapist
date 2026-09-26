<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Exports\Concerns;

use App\Core\Export\SpreadsheetFormulaGuard;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

abstract class AbstractAnalyticsSheet implements FromArray, ShouldAutoSize, WithCustomStartCell, WithEvents, WithHeadings, WithStyles, WithTitle
{
    abstract protected function sectionTitle(): string;

    /**
     * @return list<string>
     */
    abstract public function headings(): array;

    /**
     * @return list<list<mixed>>
     */
    abstract public function array(): array;

    abstract public function title(): string;

    abstract protected function columnCount(): int;

    /**
     * @return list<string>
     */
    protected function numericColumns(): array
    {
        return [];
    }

    /**
     * @return list<int>
     */
    protected function secondaryHeaderRows(): array
    {
        return [];
    }

    public function startCell(): string
    {
        return 'A2';
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $lastColumn = $this->columnLetter($this->columnCount());

                $sheet->setCellValue('A1', $this->sectionTitle());
                $sheet->mergeCells("A1:{$lastColumn}1");

                $highestRow = (int) $sheet->getHighestRow();

                foreach ($this->numericColumns() as $column) {
                    $sheet->getStyle("{$column}3:{$column}{$highestRow}")
                        ->getAlignment()
                        ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                }
            },
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function styles(Worksheet $sheet): array
    {
        $highestRow = (int) $sheet->getHighestRow();

        $titleStyle = [
            'font' => ['bold' => true, 'size' => 13],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'DBEAFE'],
            ],
        ];

        $headerStyle = [
            'font' => ['bold' => true, 'size' => 11],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'F3F4F6'],
            ],
        ];

        $styles = [
            1 => $titleStyle,
            2 => $headerStyle,
        ];

        foreach ($this->secondaryHeaderRows() as $row) {
            $styles[$row] = $headerStyle;
        }

        $secondary = $this->secondaryHeaderRows();

        for ($row = 3; $row <= $highestRow; $row++) {
            if (in_array($row, $secondary, true)) {
                continue;
            }

            if (($row - 3) % 2 === 1) {
                $styles[$row] = [
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'F9FAFB'],
                    ],
                    'font' => ['size' => 11],
                ];
            } else {
                $styles[$row] = ['font' => ['size' => 11]];
            }
        }

        return $styles;
    }

    protected function columnLetter(int $columnIndex): string
    {
        $letter = '';

        while ($columnIndex > 0) {
            $columnIndex--;
            $letter = chr(65 + ($columnIndex % 26)).$letter;
            $columnIndex = intdiv($columnIndex, 26);
        }

        return $letter !== '' ? $letter : 'A';
    }

    /**
     * @param  list<list<mixed>>  $rows
     * @param  list<int>  $textColumnIndexes  zero-based indexes of free-text columns
     * @return list<list<mixed>>
     */
    protected function sanitizeExportRows(array $rows, array $textColumnIndexes): array
    {
        return SpreadsheetFormulaGuard::sanitizeRows($rows, $textColumnIndexes);
    }
}
