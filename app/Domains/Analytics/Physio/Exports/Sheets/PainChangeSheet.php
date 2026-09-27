<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Exports\Sheets;

use App\Domains\Analytics\Physio\Exports\Concerns\AbstractAnalyticsSheet;

/**
 * Clinical insights: pain relief within a session vs change across a case
 * (see AnalyticsService::getClinicalPainChange()). Below a figure's minimum
 * sample the sheet exports the count and states that no figure is published,
 * as the page does.
 */
final class PainChangeSheet extends AbstractAnalyticsSheet
{
    /**
     * @param  array<string, mixed>  $pain
     */
    public function __construct(
        private readonly array $pain,
    ) {}

    protected function sectionTitle(): string
    {
        return 'Pain Relief vs Lasting Change';
    }

    public function title(): string
    {
        return 'Pain Change';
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
        $relief = $this->pain['relief'] ?? null;
        $lasting = $this->pain['lasting'] ?? null;

        return $this->sanitizeExportRows([
            [
                'Relief within a session (mean points, 0–10 scale)',
                $relief !== null
                    ? number_format((float) $relief, 1)
                    : 'Not enough sessions (a figure needs '.(int) ($this->pain['min_sessions'] ?? 0).')',
            ],
            ['Scored sessions in period', (int) ($this->pain['relief_sessions'] ?? 0)],
            [
                'Change across a case (median points, first to latest session)',
                $lasting !== null
                    ? number_format((float) $lasting, 1)
                    : 'Not enough cases (a figure needs '.(int) ($this->pain['min_cases'] ?? 0).')',
            ],
            ['Cases with 2+ scored sessions in period', (int) ($this->pain['lasting_cases'] ?? 0)],
            ['Reading', (string) ($this->pain['reading'] ?? '—')],
            ['Note', 'Self-reported pain. It shows how patients felt, not function or what caused a change.'],
        ], [0, 1]);
    }
}
