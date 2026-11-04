<?php

declare(strict_types=1);

namespace App\Domains\Templates\DTO;

readonly class TemplateResponseOverviewData
{
    /**
     * @param  list<TemplateQuestionSummaryData>  $questions
     */
    public function __construct(
        public int $total,
        public int $filled,
        public array $questions,
    ) {}
}
