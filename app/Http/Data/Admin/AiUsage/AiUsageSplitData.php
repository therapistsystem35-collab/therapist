<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\AiUsage;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Tokens (or requests when no tokens) per request label. */
#[MapName(SnakeCaseMapper::class)]
final class AiUsageSplitData extends Data
{
    /**
     * @param  list<AiUsageSliceData>  $donutData
     */
    public function __construct(
        public bool $hasData,
        #[DataCollectionOf(AiUsageSliceData::class)]
        public array $donutData,
    ) {}
}
