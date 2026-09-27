<?php

declare(strict_types=1);

namespace App\Domains\Exercises\DTO;

use App\Domains\Exercises\Enums\ExerciseApiPanel;
use App\Domains\Sessions\DTO\ListExerciseSessionUsageData;

/**
 * Panel-scoped session-usage list for an exercise.
 */
final readonly class ListExerciseSessionUsagePayloadData
{
    public function __construct(
        public ExerciseApiPanel $panel,
        public ListExerciseSessionUsageData $query,
    ) {}
}
