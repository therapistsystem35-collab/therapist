<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Exports\Sheets;

use App\Domains\Analytics\Physio\Exports\Concerns\AbstractAnalyticsSheet;

final class AppointmentsSheet extends AbstractAnalyticsSheet
{
    private const array STATUS_KEYS = ['completed', 'missed', 'cancelled'];

    /**
     * Appointments dated in the period per bucket, split by status
     * (see AnalyticsService::getAppointmentsByStatus()).
     *
     * @param  array<string, mixed>  $appointmentsByStatus
     */
    public function __construct(
        private readonly array $appointmentsByStatus,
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
        return 4;
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return ['Period', 'Completed', 'Missed', 'Cancelled'];
    }

    /**
     * @return list<list<mixed>>
     */
    public function array(): array
    {
        $rows = [];

        foreach ($this->appointmentsByStatus['labels'] ?? [] as $i => $label) {
            $row = [$label];

            foreach (self::STATUS_KEYS as $key) {
                $row[] = $this->appointmentsByStatus[$key][$i] ?? 0;
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    protected function numericColumns(): array
    {
        return ['B', 'C', 'D'];
    }
}
