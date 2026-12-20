<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\ExerciseVisibilityChangeData;
use App\Domains\Exercises\DTO\SetExerciseVisibilityData;
use App\Domains\Exercises\Services\ExerciseVisibilityService;

final class SetExerciseVisibilityAction
{
    public function __construct(
        private readonly ExerciseVisibilityService $visibilityService,
    ) {}

    public function execute(SetExerciseVisibilityData $data): ExerciseVisibilityChangeData
    {
        return $this->visibilityService->setVisibility($data);
    }
}
