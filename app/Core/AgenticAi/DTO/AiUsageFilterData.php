<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\DTO;

use App\Core\Analytics\DTO\AnalyticsPeriod;

final readonly class AiUsageFilterData
{
    public function __construct(
        public AnalyticsPeriod $period,
        public string $label,
        public string $status,
    ) {}
}
