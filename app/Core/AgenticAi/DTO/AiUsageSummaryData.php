<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\DTO;

final readonly class AiUsageSummaryData
{
    public function __construct(
        public int $requestCount,
        public int $successCount,
        public int $failedCount,
        public int $promptTokens,
        public int $completionTokens,
        public int $totalTokens,
        public int $therapistCount,
        public string $requestTrend,
        public bool $requestTrendUp,
        public string $tokenTrend,
        public bool $tokenTrendUp,
    ) {}
}
