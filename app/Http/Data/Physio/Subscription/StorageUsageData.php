<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Subscription;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Storage used against the plan's limit. */
#[MapName(SnakeCaseMapper::class)]
final class StorageUsageData extends Data
{
    public function __construct(
        public int $usedBytes,
        public ?int $maxMb,
        public bool $isUnlimited,
        public string $usedLabel,
        public string $maxLabel,
        public string $summaryLabel,
        public int|float|null $percent,
    ) {}
}
