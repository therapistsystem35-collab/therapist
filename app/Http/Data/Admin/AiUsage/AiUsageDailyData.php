<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\AiUsage;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Tokens and requests per day, for the line chart. */
#[MapName(SnakeCaseMapper::class)]
final class AiUsageDailyData extends Data
{
    /**
     * @param  list<string>  $labels
     * @param  list<int>  $prompt
     * @param  list<int>  $completion
     * @param  list<int>  $total
     * @param  list<int>  $requests
     */
    public function __construct(
        public bool $hasData,
        public array $labels,
        public array $prompt,
        public array $completion,
        public array $total,
        public array $requests,
    ) {}
}
