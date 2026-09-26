<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Exports\Sheets;

use App\Domains\Analytics\Physio\Exports\Concerns\AbstractAnalyticsSheet;

final class SchedulingSheet extends AbstractAnalyticsSheet
{
    /**
     * Either half may be null when the plan does not grant it; that half is
     * left out instead of exported as zeros.
     *
     * @param  array<string, mixed>|null  $busiestDays
     * @param  array<string, mixed>|null  $peakHours
     */
    public function __construct(
        private readonly ?array $busiestDays,
        private readonly ?array $peakHours,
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
        return $this->busiestDays !== null ? ['Day', 'Sessions'] : ['Hour', 'Appointments'];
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

        if ($this->peakHours === null) {
            return $rows;
        }

        if ($this->busiestDays !== null) {
            $rows[] = ['', ''];
            $rows[] = ['Hour', 'Appointments'];
        }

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
        if ($this->busiestDays === null || $this->peakHours === null) {
            return [];
        }

        $busiestCount = count($this->busiestDays['labels'] ?? []);

        return [2 + $busiestCount + 2];
    }
}
