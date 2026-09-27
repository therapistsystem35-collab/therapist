<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Exports\Sheets;

use App\Domains\Analytics\Physio\Exports\Concerns\AbstractAnalyticsSheet;

/**
 * The Case completion rate card, as the page shows it: rate, closed of
 * caseload, the period range and the previous-period delta. Deliberately no
 * "currently active" figure — that line was cut from the card because it
 * answers a different question and is not scoped to the period.
 */
final class CaseCompletionSheet extends AbstractAnalyticsSheet
{
    /**
     * @param  array<string, mixed>  $caseCompletionRate
     */
    public function __construct(
        private readonly array $caseCompletionRate,
    ) {}

    protected function sectionTitle(): string
    {
        return 'Case Completion Rate';
    }

    public function title(): string
    {
        return 'Case Completion';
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
        $rate = (float) ($this->caseCompletionRate['rate'] ?? 0);

        return $this->sanitizeExportRows([
            ['Completion rate', number_format($rate, 1).'%'],
            ['Cases closed in period', (int) ($this->caseCompletionRate['closed_this_period'] ?? 0)],
            ['Caseload in period', (int) ($this->caseCompletionRate['caseload_in_period'] ?? 0)],
            ['Period', (string) ($this->caseCompletionRate['period_range'] ?? '')],
            ['Change', (string) ($this->caseCompletionRate['trend_display'] ?? '')],
        ], [1]);
    }
}
