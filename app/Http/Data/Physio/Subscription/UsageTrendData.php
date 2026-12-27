<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Subscription;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One usage chart: a value per day. */
#[MapName(SnakeCaseMapper::class)]
final class UsageTrendData extends Data
{
    /**
     * @param  list<string>  $labels
     * @param  list<int|float>  $values
     */
    public function __construct(
        public array $labels,
        public array $values,
        public bool $hasData,
    ) {}
}
