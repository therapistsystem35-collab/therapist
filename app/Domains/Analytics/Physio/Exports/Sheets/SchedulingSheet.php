<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Exports\Sheets;

use App\Domains\Analytics\Physio\Exports\Concerns\AbstractAnalyticsSheet;

final class SchedulingSheet extends AbstractAnalyticsSheet
{
    /**
     * @param  array<string, mixed>  $busiestDays
     * @param  array<string, mixed>  $peakHours
     */
    public function __construct(
        private readonly array $busiestDays,
        private readonly array $peakHours,
    ) {}

    protected function sectionTitle(): string
    {
        return 'Scheduling';
    }

    public function title(): string
    {
        return 'Scheduling';
    }

    protected function columnCount(): int
    {
        return 2;
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return ['Day', 'Sessions'];
    }

    /**
     * @return list<list<mixed>>
     */
    public function array(): array
    {
        $rows = [];

        foreach ($this->busiestDays['labels'] ?? [] as $i => $label) {
            $rows[] = [
                $label,
                $this->busiestDays['counts'][$i] ?? 0,
            ];
        }

        $rows[] = ['', ''];
        $rows[] = ['Hour', 'Appointments'];

        foreach ($this->peakHours['labels'] ?? [] as $i => $label) {
            $rows[] = [
                $label,
                $this->peakHours['counts'][$i] ?? 0,
            ];
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    protected function numericColumns(): array
    {
        return ['B'];
    }

    /**
     * @return list<int>
     */
    protected function secondaryHeaderRows(): array
    {
        $busiestCount = count($this->busiestDays['labels'] ?? []);

        return [2 + $busiestCount + 2];
    }
}
