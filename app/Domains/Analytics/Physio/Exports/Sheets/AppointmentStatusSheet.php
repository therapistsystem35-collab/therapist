<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Exports\Sheets;

use App\Domains\Analytics\Physio\Exports\Concerns\AbstractAnalyticsSheet;

final class AppointmentStatusSheet extends AbstractAnalyticsSheet
{
    /**
     * @param  array<string, mixed>  $appointmentStatus
     */
    public function __construct(
        private readonly array $appointmentStatus,
    ) {}

    protected function sectionTitle(): string
    {
        return 'Appointment Status';
    }

    public function title(): string
    {
        return 'Appointment Status';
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
        return ['Status', 'Count', 'Percentage'];
    }

    /**
     * @return list<list<mixed>>
     */
    public function array(): array
    {
        $rows = [];

        foreach ($this->appointmentStatus['legend'] ?? [] as $item) {
            $label = (string) ($item['label'] ?? '');
            $displayLabel = $label === 'No-show' ? 'Missed' : $label;

            $rows[] = [
                $displayLabel,
                $this->appointmentStatus['counts'][$this->countKey($label)] ?? 0,
                ($item['pct'] ?? 0).'%',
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

    private function countKey(string $label): string
    {
        return match ($label) {
            'Completed' => 'completed',
            'Missed', 'No-show' => 'noshow',
            'Cancelled' => 'cancelled',
            'Scheduled' => 'scheduled',
            default => strtolower($label),
        };
    }
}
