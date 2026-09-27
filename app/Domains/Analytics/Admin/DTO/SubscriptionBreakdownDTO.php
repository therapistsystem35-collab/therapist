<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\DTO;

final readonly class SubscriptionBreakdownDTO
{
    /**
     * @param  list<array{label: string, count: int, color: string}>  $statusSegments
     * @param  list<array{label: string, count: int}>  $planSegments
     */
    public function __construct(
        public bool $hasData,
        public array $statusSegments,
        public array $planSegments,
    ) {}

    /**
     * @return array{
     *     has_data: bool,
     *     status: array{donut_data: list<array{label: string, value: int, color: string}>, legend: list<array{label: string, value: int}>},
     *     plans: array{labels: list<string>, counts: list<int>}
     * }
     */
    public function toChartArray(): array
    {
        if (! $this->hasData) {
            return [
                'has_data' => false,
                'status' => ['donut_data' => [], 'legend' => []],
                'plans' => ['labels' => [], 'counts' => []],
            ];
        }

        return [
            'has_data' => true,
            'status' => [
                'donut_data' => array_map(
                    static fn (array $segment): array => [
                        'label' => $segment['label'],
                        'value' => $segment['count'],
                        'color' => $segment['color'],
                    ],
                    $this->statusSegments,
                ),
                'legend' => array_map(
                    static fn (array $segment): array => [
                        'label' => $segment['label'],
                        'value' => $segment['count'],
                    ],
                    $this->statusSegments,
                ),
            ],
            'plans' => [
                'labels' => array_map(
                    static fn (array $segment): string => $segment['label'],
                    $this->planSegments,
                ),
                'counts' => array_map(
                    static fn (array $segment): int => $segment['count'],
                    $this->planSegments,
                ),
            ],
        ];
    }
}
