<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Exports\Sheets;

use App\Domains\Analytics\Physio\Exports\Concerns\AbstractAnalyticsSheet;

/**
 * WhatsApp reminders sent: the headline count and its previous-period delta,
 * then the per-bucket volume series the page charts. Counted on the
 * appointment date, not the day the reminder went out
 * (see AnalyticsService::getRemindersSentSeries()).
 *
 * Sending is all that is tracked — delivery to the patient's handset is not,
 * so nothing here may be read as a delivery figure.
 */
final class RemindersSentSheet extends AbstractAnalyticsSheet
{
    /**
     * @param  array{count: int, trend: string, trend_up: bool}  $stat
     * @param  array<string, mixed>  $series
     */
    public function __construct(
        private readonly array $stat,
        private readonly array $series,
    ) {}

    protected function sectionTitle(): string
    {
        return 'WhatsApp Reminders Sent';
    }

    public function title(): string
    {
        return 'Reminders';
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
        $rows = [
            ['Reminders sent in period', (int) ($this->stat['count'] ?? 0)],
            ['Change vs previous period', (string) ($this->stat['trend'] ?? '0')],
            ['Delivery to the patient', 'Not tracked'],
            ['', ''],
            ['Period', 'Reminders sent'],
        ];

        foreach ($this->series['labels'] ?? [] as $i => $label) {
            $rows[] = [
                $label,
                $this->series['sent'][$i] ?? 0,
            ];
        }

        return $this->sanitizeExportRows($rows, [0, 1]);
    }

    /**
     * @return list<int>
     */
    protected function secondaryHeaderRows(): array
    {
        // Heading row 2, then four label rows, a spacer, and the series header.
        return [7];
    }
}
