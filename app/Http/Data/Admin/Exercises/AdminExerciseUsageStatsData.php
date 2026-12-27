<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Exercises;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** How much the exercise is used (AdminExerciseSessionUsageStatsPresenter). */
#[MapName(SnakeCaseMapper::class)]
final class AdminExerciseUsageStatsData extends Data
{
    public function __construct(
        public int $total,
        public int $uniquePatients,
        public int $uniqueSessions,
        public ?string $earliestDate,
        public ?string $latestDate,
        public ?string $earliestDateLabel,
        public ?string $latestDateLabel,
    ) {}
}
