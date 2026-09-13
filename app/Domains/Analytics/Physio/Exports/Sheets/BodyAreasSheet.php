<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Exports\Sheets;

use App\Domains\Analytics\Physio\Exports\Concerns\AbstractAnalyticsSheet;

final class BodyAreasSheet extends AbstractAnalyticsSheet
{
    /**
     * @param  array<string, mixed>  $bodyAreas
     */
    public function __construct(
        private readonly array $bodyAreas,
    ) {}

    protected function sectionTitle(): string
    {
        return 'Body Areas';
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

        foreach ($this->bodyAreas['labels'] ?? [] as $i => $label) {
            $rows[] = [
                $label,
                $this->bodyAreas['counts'][$i] ?? 0,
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
