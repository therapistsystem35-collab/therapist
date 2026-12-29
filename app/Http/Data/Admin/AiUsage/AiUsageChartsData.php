<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\AiUsage;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The two charts of the AI usage page. */
#[MapOutputName(SnakeCaseMapper::class)]
final class AiUsageChartsData extends Data
{
    public function __construct(
        public AiUsageDailyData $dailyTokens,
        public AiUsageSplitData $labelSplit,
    ) {}
}
