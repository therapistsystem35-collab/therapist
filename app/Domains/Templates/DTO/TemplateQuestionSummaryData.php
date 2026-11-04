<?php

declare(strict_types=1);

namespace App\Domains\Templates\DTO;

readonly class TemplateQuestionSummaryData
{
    /**
     * @param  list<array{label: string, count: int, percent: int}>  $buckets
     * @param  list<array{patient: string, value: string}>  $samples
     * @param  'none'|'doughnut'|'bar'|'line'  $chartType
     */
    public function __construct(
        public int $fieldId,
        public int $number,
        public string $label,
        public string $typeLabel,
        public int $responseCount,
        public bool $deactivated,
        public string $kind,
        public array $buckets,
        public ?string $average,
        public ?string $minimum,
        public ?string $maximum,
        public array $samples,
        public int $sampleTotal,
        public int $samplePage,
        public int $sampleLastPage,
        public string $chartType = 'none',
    ) {}
}
