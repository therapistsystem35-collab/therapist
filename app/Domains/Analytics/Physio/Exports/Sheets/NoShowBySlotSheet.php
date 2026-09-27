<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Exports\Sheets;

use App\Domains\Analytics\Physio\Exports\Concerns\AbstractAnalyticsSheet;

/**
 * No-show rate by weekday and start hour, as the page's heatmap shows it
 * (see AnalyticsService::getNoShowBySlot()).
 *
 * The min-sample rule travels with the numbers: a cell, a day or the period
 * below the threshold exports its raw counts as "missed/rated" rather than a
 * percentage, so nobody reads "1 of 1 missed" out of a spreadsheet as a 100%
 * no-show rate.
 */
final class NoShowBySlotSheet extends AbstractAnalyticsSheet
{
    /**
     * @param  array<string, mixed>  $noShowBySlot
     */
    public function __construct(
        private readonly array $noShowBySlot,
    ) {}

    protected function sectionTitle(): string
    {
        return 'No-Show Rate by Weekday and Hour';
    }

    public function title(): string
    {
        return 'No-Show Rate';
    }

    protected function columnCount(): int
    {
        // Day label + one column per hour + the day total.
        return 2 + count($this->hours());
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
        $minSample = (int) ($this->noShowBySlot['min_sample'] ?? 0);
        $rated = (int) ($this->noShowBySlot['rated'] ?? 0);
        $overall = $this->noShowBySlot['overall_rate'] ?? null;

        $rows = [
            [
                'Overall no-show rate',
                $overall !== null
                    ? $overall.'%'
                    : 'Not enough appointments (a rate needs '.$minSample.')',
            ],
            ['Missed', (int) ($this->noShowBySlot['missed'] ?? 0)],
            ['Attended', (int) ($this->noShowBySlot['attended'] ?? 0)],
            ['Rated appointments (missed + attended)', $rated],
            ['Minimum sample for a published rate', $minSample],
        ];

        if (($this->noShowBySlot['has_data'] ?? false) !== true) {
            return $this->sanitizeExportRows($rows, [0, 1]);
        }

        $rows[] = ['', ''];
        $rows[] = $this->gridHeader();

        foreach ($this->noShowBySlot['rows'] ?? [] as $row) {
            $cells = [(string) ($row['day'] ?? '')];

            foreach ($row['cells'] ?? [] as $cell) {
                $cells[] = $this->cellValue(
                    $cell['rate'] ?? null,
                    (int) ($cell['missed'] ?? 0),
                    (int) ($cell['rated'] ?? 0),
                );
            }

            $cells[] = $this->dayTotalValue(
                $row['rate'] ?? null,
                (int) ($row['rated'] ?? 0),
            );

            $rows[] = $cells;
        }

        return $this->sanitizeExportRows($rows, range(0, $this->columnCount() - 1));
    }

    /**
     * @return list<int>
     */
    protected function secondaryHeaderRows(): array
    {
        // Six summary rows from row 3, then a spacer, then the grid header.
        return ($this->noShowBySlot['has_data'] ?? false) === true ? [10] : [];
    }

    /**
     * @return list<array{hour: int, label: string}>
     */
    private function hours(): array
    {
        $hours = $this->noShowBySlot['hours'] ?? [];

        return is_array($hours) ? array_values($hours) : [];
    }

    /**
     * @return list<string>
     */
    private function gridHeader(): array
    {
        $header = ['Day'];

        foreach ($this->hours() as $hour) {
            $header[] = (string) ($hour['label'] ?? '');
        }

        $header[] = 'Day total';

        return $header;
    }

    /**
     * A percentage once the sample earns one, the raw counts when it does not,
     * and an empty cell when nothing was scheduled in that slot at all.
     */
    private function cellValue(?int $rate, int $missed, int $rated): string
    {
        if ($rate !== null) {
            return $rate.'%';
        }

        if ($rated === 0) {
            return '';
        }

        return $missed.'/'.$rated;
    }

    /**
     * The day column carries no per-day missed count, so below the threshold
     * it reports the denominator alone rather than a misleading ratio.
     */
    private function dayTotalValue(?int $rate, int $rated): string
    {
        if ($rate !== null) {
            return $rate.'%';
        }

        return $rated === 0 ? '' : $rated.' rated';
    }
}
