<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Therapists;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The therapist's storage use (StorageService::getStats). */
#[MapName(SnakeCaseMapper::class)]
final class TherapistStorageData extends Data
{
    public function __construct(
        public int $usedBytes,
        public int $quotaMb,
        public int $quotaBytes,
        public int $fileCount,
        public int|float $usedPercent,
        public string $usageLabel,
        public string $quotaLabel,
        public string $usedLabel,
        /** normal, warning or full */
        public string $status,
        public string $remainingLabel,
    ) {}
}
