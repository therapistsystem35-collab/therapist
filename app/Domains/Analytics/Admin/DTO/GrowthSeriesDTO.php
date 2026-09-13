<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\DTO;

final readonly class GrowthSeriesDTO
{
    /**
     * @param  list<GrowthPointDTO>  $points
     */
    public function __construct(
        public bool $hasData,
        public array $points,
    ) {}

    /**
     * @return array{has_data: bool, labels: list<string>, counts: list<int>}
     */
    public function toChartArray(): array
    {
        if (! $this->hasData) {
            return [
                'has_data' => false,
                'labels' => [],
                'counts' => [],
            ];
        }

        return [
            'has_data' => true,
            'labels' => array_map(
                static fn (GrowthPointDTO $point): string => $point->label,
                $this->points,
            ),
            'counts' => array_map(
                static fn (GrowthPointDTO $point): int => $point->count,
                $this->points,
            ),
        ];
    }
}
