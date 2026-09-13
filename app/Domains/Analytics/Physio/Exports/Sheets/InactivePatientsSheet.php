<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Exports\Sheets;

use App\Domains\Analytics\Physio\Exports\Concerns\AbstractAnalyticsSheet;

final class InactivePatientsSheet extends AbstractAnalyticsSheet
{
    /**
     * @param  array<string, mixed>  $inactivePatients
     */
    public function __construct(
        private readonly array $inactivePatients,
    ) {}

    protected function sectionTitle(): string
    {
        return 'Inactive Patients';
    }

    public function title(): string
    {
        return 'Inactive Patients';
    }

    protected function columnCount(): int
    {
        return 5;
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return ['Patient', 'File No', 'Last Session', 'Days Inactive', 'Open Cases'];
    }

    /**
     * @return list<list<mixed>>
     */
    public function array(): array
    {
        $rows = [];

        foreach ($this->inactivePatients['patients'] ?? [] as $patient) {
            $rows[] = [
                $patient['full_name'] ?? '',
                $patient['file_no'] ?? '',
                $patient['last_session_date'] ?? '',
                $patient['days_inactive'] ?? 0,
                $patient['open_cases_count'] ?? 0,
            ];
        }

        return $this->sanitizeExportRows($rows, [0, 1]);
    }

    /**
     * @return list<string>
     */
    protected function numericColumns(): array
    {
        return ['D', 'E'];
    }
}
