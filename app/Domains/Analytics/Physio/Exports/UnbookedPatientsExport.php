<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Exports;

use App\Core\Export\SpreadsheetFormulaGuard;
use App\Domains\Analytics\Physio\Repositories\AnalyticsRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Dedicated queued Excel export for the "mid-treatment, nothing booked" list
 * (the Analysis page shows a capped table; this is the unbounded set).
 */
final class UnbookedPatientsExport implements FromCollection, ShouldAutoSize, WithHeadings, WithStyles
{
    public function __construct(
        private readonly int $therapistId,
    ) {}

    public function collection(): Collection
    {
        $patients = app(AnalyticsRepository::class)->getUnbookedOpenCasePatientsForExport($this->therapistId);

        return collect($patients)->map(static function (array $patient): array {
            $hasSession = filled($patient['last_session_date'] ?? null);

            return [
                SpreadsheetFormulaGuard::sanitize(Str::title((string) ($patient['full_name'] ?? ''))),
                SpreadsheetFormulaGuard::sanitize(
                    filled($patient['file_no'] ?? null) ? (string) $patient['file_no'] : '—',
                ),
                SpreadsheetFormulaGuard::sanitize(
                    filled($patient['phone'] ?? null) ? (string) $patient['phone'] : '—',
                ),
                $hasSession ? (string) $patient['last_session_date'] : '—',
                $hasSession ? (int) ($patient['days_inactive'] ?? 0) : 'No session',
                (int) ($patient['open_cases_count'] ?? 0),
            ];
        });
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return ['Patient Name', 'File No', 'Phone', 'Last Activity', 'Days Since', 'Open Cases'];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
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
