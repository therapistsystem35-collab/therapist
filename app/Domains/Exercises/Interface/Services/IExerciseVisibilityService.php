<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Interface\Services;

use App\Domains\Exercises\DTO\ExerciseLibraryQueryData;
use App\Domains\Exercises\DTO\ExerciseVisibilityChangeData;
use App\Domains\Exercises\DTO\SetDefaultLibraryModeData;
use App\Domains\Exercises\DTO\SetExerciseVisibilityData;
use App\Domains\Exercises\DTO\SetExerciseVisibilityForFilterData;
use App\Domains\Exercises\DTO\SetExerciseVisibilityForManyData;

/**
 * Per-therapist exercise visibility. Physios never write is_active on default
 * exercises; defaults are hidden or shown per therapist through the library
 * mode and exception-only overrides.
 */
interface IExerciseVisibilityService
{
    /**
     * Whether the therapist may newly assign this exercise to a session.
     */
    public function isAssignable(int $therapistUserId, int $exerciseId): bool;

    public function isDefaultLibraryEnabled(int $therapistUserId): bool;

    public function setVisibility(SetExerciseVisibilityData $data): ExerciseVisibilityChangeData;

    public function setVisibilityForMany(SetExerciseVisibilityForManyData $data): ExerciseVisibilityChangeData;

    /**
     * Counts what setVisibilityForFilter() would change, without writing.
     */
    public function previewForFilter(int $therapistUserId, ExerciseLibraryQueryData $query, bool $isActive): ExerciseVisibilityChangeData;

    public function setVisibilityForFilter(SetExerciseVisibilityForFilterData $data): ExerciseVisibilityChangeData;

    public function setDefaultLibraryMode(SetDefaultLibraryModeData $data): bool;
}
