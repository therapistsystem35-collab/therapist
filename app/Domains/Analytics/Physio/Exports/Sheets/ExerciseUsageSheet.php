<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Exports\Sheets;

use App\Domains\Analytics\Physio\Exports\Concerns\AbstractAnalyticsSheet;

final class ExerciseUsageSheet extends AbstractAnalyticsSheet
{
    /**
     * Top exercises by prescriptions in the period
     * (see AnalyticsService::getExerciseUsage()).
     *
     * @param  array<string, mixed>  $exerciseUsage
     */
    public function __construct(
        private readonly array $exerciseUsage,
    ) {}

    protected function sectionTitle(): string
    {
        return 'Exercise Library Usage';
    }

    public function title(): string
    {
        return 'Exercise Usage';
    }

    protected function columnCount(): int
    {
        return 3;
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return ['Exercise', 'Times Prescribed', 'Patients'];
    }

    /**
     * @return list<list<mixed>>
     */
    public function array(): array
    {
        $rows = [];

        foreach ($this->exerciseUsage['rows'] ?? [] as $row) {
            $rows[] = [
                $row['name'] ?? '',
                $row['times_prescribed'] ?? 0,
                $row['patients'] ?? 0,
            ];
        }

        return $this->sanitizeExportRows($rows, [0]);
    }

    /**
     * @return list<string>
     */
    protected function numericColumns(): array
    {
        return ['B', 'C'];
    }
}
