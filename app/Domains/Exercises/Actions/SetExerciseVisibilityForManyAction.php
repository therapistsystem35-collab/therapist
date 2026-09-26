<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\ExerciseVisibilityChangeData;
use App\Domains\Exercises\DTO\SetExerciseVisibilityForManyData;
use App\Domains\Exercises\Interface\Services\IExerciseVisibilityService;

final class SetExerciseVisibilityForManyAction
{
    public function __construct(
        private readonly IExerciseVisibilityService $visibilityService,
    ) {}

    public function execute(SetExerciseVisibilityForManyData $data): ExerciseVisibilityChangeData
    {
        return $this->visibilityService->setVisibilityForMany($data);
    }
}
