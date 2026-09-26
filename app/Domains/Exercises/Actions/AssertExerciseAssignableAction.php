<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\Exceptions\ExerciseNotAssignableException;
use App\Domains\Exercises\Interface\Services\IExerciseVisibilityService;

final class AssertExerciseAssignableAction
{
    public function __construct(
        private readonly IExerciseVisibilityService $visibilityService,
    ) {}

    /**
     * @throws ExerciseNotAssignableException
     */
    public function execute(int $therapistUserId, int $exerciseId): void
    {
        if (! $this->visibilityService->isAssignable($therapistUserId, $exerciseId)) {
            throw ExerciseNotAssignableException::forExercise($exerciseId);
        }
    }
}
