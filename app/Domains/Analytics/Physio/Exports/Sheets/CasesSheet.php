<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Exports\Sheets;

use App\Domains\Analytics\Physio\Exports\Concerns\AbstractAnalyticsSheet;

final class CasesSheet extends AbstractAnalyticsSheet
{
    /**
     * @param  array<string, mixed>  $casesOpenedVsClosed
     */
    public function __construct(
        private readonly array $casesOpenedVsClosed,
    ) {}

    protected function sectionTitle(): string
    {
        return 'Cases';
    }

    public function title(): string
    {
        return 'Cases';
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
        return ['Period', 'Opened', 'Closed'];
    }

    /**
     * @return list<list<mixed>>
     */
    public function array(): array
    {
        $rows = [];

        foreach ($this->casesOpenedVsClosed['labels'] ?? [] as $i => $label) {
            $rows[] = [
                $label,
                $this->casesOpenedVsClosed['opened'][$i] ?? 0,
                $this->casesOpenedVsClosed['closed'][$i] ?? 0,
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
