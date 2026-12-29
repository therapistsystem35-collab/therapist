<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Exercises;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** How much this therapist used the exercise. */
#[MapName(SnakeCaseMapper::class)]
final class PhysioExerciseUsageStatsData extends Data
{
    public function __construct(
        public int $total,
        public int $uniquePatients,
        public int $uniqueSessions,
        public ?string $dateFrom,
        public ?string $dateTo,
    ) {}
}
