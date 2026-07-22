<?php

declare(strict_types=1);

namespace App\Domains\Patients\Exports;

use App\Core\Export\SpreadsheetFormulaGuard;
use App\Domains\Patients\DTO\Patient\PendingFollowUpData;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class MonthlyNeglectedCasesExport implements FromCollection, ShouldAutoSize, WithHeadings, WithStyles
{
    /** @param Collection<int, PendingFollowUpData> $rows */
    public function __construct(
        private readonly Collection $rows,
    ) {}

    public function collection(): Collection
    {
        return $this->rows->map(static fn (PendingFollowUpData $row): array => [
            SpreadsheetFormulaGuard::sanitize($row->patientName),
            SpreadsheetFormulaGuard::sanitize($row->caseTitle),
            SpreadsheetFormulaGuard::sanitize(Str::headline($row->caseStatus)),
            $row->lastSessionDate?->toDateString() ?? 'Never',
            $row->daysSinceLastSession ?? 'Never',
        ]);
    }

    /** @return list<string> */
    public function headings(): array
    {
        return ['Patient Name', 'Case Title', 'Case Status', 'Last Session Date', 'Days Since Last Session'];
    }

    /** @return array<int, array<string, mixed>> */
    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'size' => 11],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'F3F4F6'],
                ],
            ],
        ];
    }
}
