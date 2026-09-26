<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\ExerciseLibraryQueryData;
use App\Domains\Exercises\DTO\ExerciseVisibilityChangeData;
use App\Domains\Exercises\DTO\SetExerciseVisibilityForFilterData;
use App\Domains\Exercises\Interface\Services\IExerciseVisibilityService;

final class SetExerciseVisibilityForFilterAction
{
    public function __construct(
        private readonly IExerciseVisibilityService $visibilityService,
    ) {}

    /**
     * Counts for the confirmation modal, computed from the same filtered query the write uses.
     */
    public function preview(int $therapistUserId, ExerciseLibraryQueryData $query, bool $isActive): ExerciseVisibilityChangeData
    {
        return $this->visibilityService->previewForFilter($therapistUserId, $query, $isActive);
    }

    public function execute(SetExerciseVisibilityForFilterData $data): ExerciseVisibilityChangeData
    {
        return $this->visibilityService->setVisibilityForFilter($data);
    }
}
