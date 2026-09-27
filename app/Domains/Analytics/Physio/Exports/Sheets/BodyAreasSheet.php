<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Exports\Sheets;

use App\Domains\Analytics\Physio\Exports\Concerns\AbstractAnalyticsSheet;

final class BodyAreasSheet extends AbstractAnalyticsSheet
{
    /**
     * Cases opened in the period by body area, already normalised and
     * title-cased (see AnalyticsService::getBodyAreas()).
     *
     * @param  array<string, mixed>  $bodyAreas
     */
    public function __construct(
        private readonly array $bodyAreas,
    ) {}

    protected function sectionTitle(): string
    {
        return 'Body Areas of New Cases';
    }

    public function title(): string
    {
        return 'Body Areas';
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
        return ['Body Area', 'Cases'];
    }

    /**
     * @return list<list<mixed>>
     */
    public function array(): array
    {
        $rows = [];

        foreach ($this->bodyAreas['rows'] ?? [] as $row) {
            $rows[] = [
                $row['body_area'] ?? '',
                $row['count'] ?? 0,
            ];
        }

        return $this->sanitizeExportRows($rows, [0]);
    }

    /**
     * @return list<string>
     */
    protected function numericColumns(): array
    {
        return ['B'];
    }
}
