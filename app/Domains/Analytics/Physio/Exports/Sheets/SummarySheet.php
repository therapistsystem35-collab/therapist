<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Exports\Sheets;

use App\Domains\Analytics\Physio\Exports\Concerns\AbstractAnalyticsSheet;

final class SummarySheet extends AbstractAnalyticsSheet
{
    /**
     * @param  array<string, mixed>  $statCards
     */
    public function __construct(
        private readonly array $statCards,
    ) {}

    protected function sectionTitle(): string
    {
        return 'Summary';
    }

    public function title(): string
    {
        return 'Summary';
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
        return ['Label', 'Value'];
    }

    /**
     * @return list<list<mixed>>
     */
    public function array(): array
    {
        // Labels match the page's stat cards. "Sessions confirmed" counts
        // appointment records created in the period; "Appointments held" counts
        // completed appointments dated in the period.
        return [
            ['Sessions confirmed', $this->statCards['sessions_completed'] ?? 0],
            ['Active patients', $this->statCards['active_patients'] ?? 0],
            ['New patients', $this->statCards['new_patients'] ?? 0],
            ['Appointments held', $this->statCards['sessions_in_period'] ?? 0],
        ];
    }

    /**
     * @return list<string>
     */
    protected function numericColumns(): array
    {
        return ['B'];
    }
}
