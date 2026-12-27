<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\AiUsage;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** AI requests and tokens over the period, with the change against the period before. */
#[MapName(SnakeCaseMapper::class)]
final class AiUsageSummaryData extends Data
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
