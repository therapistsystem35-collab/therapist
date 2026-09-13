<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Exports\Sheets;

use App\Domains\Analytics\Physio\Exports\Concerns\AbstractAnalyticsSheet;

final class AppointmentsSheet extends AbstractAnalyticsSheet
{
    /**
     * @param  array<string, mixed>  $bookedVsCompleted
     */
    public function __construct(
        private readonly array $bookedVsCompleted,
    ) {}

    protected function sectionTitle(): string
    {
        return 'Appointments';
    }

    public function title(): string
    {
        return 'Appointments';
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
        return ['Period', 'Booked', 'Completed'];
    }

    /**
     * @return list<list<mixed>>
     */
    public function array(): array
    {
        $rows = [];

        foreach ($this->bookedVsCompleted['labels'] ?? [] as $i => $label) {
            $rows[] = [
                $label,
                $this->bookedVsCompleted['booked'][$i] ?? 0,
                $this->bookedVsCompleted['completed'][$i] ?? 0,
            ];
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    protected function numericColumns(): array
    {
        return ['B', 'C'];
    }
}
