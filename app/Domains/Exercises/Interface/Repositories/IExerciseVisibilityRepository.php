<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Interface\Repositories;

use App\Domains\Exercises\Models\Exercise;
use Illuminate\Database\Eloquent\Builder;

/**
 * Per-therapist default-library mode and per-exercise visibility overrides.
 */
interface IExerciseVisibilityRepository
{
    /**
     * therapist_profiles.default_library_enabled; true when no profile row exists.
     */
    public function isDefaultLibraryEnabled(int $therapistUserId): bool;

    /**
     * @return bool Whether the stored value changed.
     */
    public function setDefaultLibraryEnabled(int $therapistUserId, bool $enabled): bool;

    public function findOverride(int $therapistUserId, int $exerciseId): ?bool;

    public function upsertOverride(int $therapistUserId, int $exerciseId, bool $isVisible): void;

    public function deleteOverride(int $therapistUserId, int $exerciseId): void;

    /**
     * Upserts is_visible for every default exercise in the scope.
     *
     * @param  Builder<Exercise>  $scope
     */
    public function upsertOverridesForDefaultsIn(Builder $scope, int $therapistUserId, bool $isVisible): int;

    /**
     * Deletes overrides of default exercises in the scope whose stored value
     * contradicts $isVisible. Overrides that already agree are left in place.
     *
     * @param  Builder<Exercise>  $scope
     */
    public function deleteContradictingOverridesIn(Builder $scope, int $therapistUserId, bool $isVisible): int;

    /**
     * Default exercises in the scope whose effective state differs from $isActive.
     *
     * @param  Builder<Exercise>  $scope
     */
    public function countDefaultsChangingIn(Builder $scope, int $therapistUserId, bool $isActive): int;

    /**
     * Own custom exercises in the scope whose is_active differs from $isActive.
     *
     * @param  Builder<Exercise>  $scope
     */
    public function countOwnCustomsChangingIn(Builder $scope, int $therapistUserId, bool $isActive): int;
}
