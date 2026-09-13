<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Exports\Sheets;

use App\Domains\Analytics\Physio\Exports\Concerns\AbstractAnalyticsSheet;

final class CaseSeveritySheet extends AbstractAnalyticsSheet
{
    /**
     * @param  array<string, mixed>  $caseSeverity
     */
    public function __construct(
        private readonly array $caseSeverity,
    ) {}

    protected function sectionTitle(): string
    {
        return 'Case Severity';
    }

    public function title(): string
    {
        return 'Case Severity';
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
        return ['Severity', 'Count', 'Percentage'];
    }

    /**
     * @return list<list<mixed>>
     */
    public function array(): array
    {
        $rows = [];

        foreach ($this->caseSeverity['legend'] ?? [] as $i => $item) {
            $rows[] = [
                $item['label'] ?? '',
                $this->caseSeverity['counts'][$i] ?? 0,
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
}
