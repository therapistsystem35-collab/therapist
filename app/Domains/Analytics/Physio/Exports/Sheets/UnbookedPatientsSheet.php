<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Exports\Sheets;

use App\Domains\Analytics\Physio\Exports\Concerns\AbstractAnalyticsSheet;

final class UnbookedPatientsSheet extends AbstractAnalyticsSheet
{
    /**
     * @param  array<string, mixed>  $unbookedPatients
     */
    public function __construct(
        private readonly array $unbookedPatients,
    ) {}

    protected function sectionTitle(): string
    {
        return 'Mid-treatment, Nothing Booked';
    }

    public function title(): string
    {
        return 'Nothing Booked';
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
        return ['Patient', 'File No', 'Last Activity', 'Days Since', 'Open Cases'];
    }

    /**
     * @return list<list<mixed>>
     */
    public function array(): array
    {
        $rows = [];

        foreach ($this->unbookedPatients['patients'] ?? [] as $patient) {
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
