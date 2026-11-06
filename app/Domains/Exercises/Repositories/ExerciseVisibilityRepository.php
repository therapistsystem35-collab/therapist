<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Repositories;

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\TherapistExerciseVisibility;
use App\Domains\Exercises\Support\ExerciseVisibilityResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Per-therapist default-library mode and per-exercise visibility overrides.
 */
final class ExerciseVisibilityRepository
{
    private const string TABLE = 'therapist_exercise_visibility';

    /**
     * therapist_profiles.default_library_enabled; true when no profile row exists.
     */
    public function isDefaultLibraryEnabled(int $therapistUserId): bool
    {
        $value = DB::table('therapist_profiles')
            ->where('user_id', $therapistUserId)
            ->value('default_library_enabled');

        return $value === null ? true : (bool) $value;
    }

    /**
     * @return bool Whether the stored value changed.
     */
    public function setDefaultLibraryEnabled(int $therapistUserId, bool $enabled): bool
    {
        return DB::table('therapist_profiles')
            ->where('user_id', $therapistUserId)
            ->where('default_library_enabled', '<>', $enabled)
            ->update(['default_library_enabled' => $enabled, 'updated_at' => now()]) > 0;
    }

    public function findOverride(int $therapistUserId, int $exerciseId): ?bool
    {
        $value = TherapistExerciseVisibility::query()
            ->where('therapist_user_id', $therapistUserId)
            ->where('exercise_id', $exerciseId)
            ->value('is_visible');

        return $value === null ? null : (bool) $value;
    }

    public function upsertOverride(int $therapistUserId, int $exerciseId, bool $isVisible): void
    {
        $now = now();

        TherapistExerciseVisibility::query()->upsert(
            [[
                'therapist_user_id' => $therapistUserId,
                'exercise_id' => $exerciseId,
                'is_visible' => $isVisible,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['therapist_user_id', 'exercise_id'],
            ['is_visible', 'updated_at'],
        );
    }

    public function deleteOverride(int $therapistUserId, int $exerciseId): void
    {
        TherapistExerciseVisibility::query()
            ->where('therapist_user_id', $therapistUserId)
            ->where('exercise_id', $exerciseId)
            ->delete();
    }

    /**
     * Upserts is_visible for every default exercise in the scope.
     *
     * @param  Builder<Exercise>  $scope
     */
    public function upsertOverridesForDefaultsIn(Builder $scope, int $therapistUserId, bool $isVisible): int
    {
        $select = $this->defaultIdsIn($scope)
            ->selectRaw('CAST(? AS bigint), exercise.id, CAST(? AS boolean), NOW(), NOW()', [$therapistUserId, $isVisible]);

        return DB::affectingStatement(
            'INSERT INTO '.self::TABLE.' (therapist_user_id, exercise_id, is_visible, created_at, updated_at) '
            .$select->toSql()
            .' ON CONFLICT (therapist_user_id, exercise_id)'
            .' DO UPDATE SET is_visible = EXCLUDED.is_visible, updated_at = EXCLUDED.updated_at'
            .' WHERE '.self::TABLE.'.is_visible IS DISTINCT FROM EXCLUDED.is_visible',
            $select->getBindings(),
        );
    }

    /**
     * Deletes overrides of default exercises in the scope whose stored value
     * contradicts $isVisible. Overrides that already agree are left in place.
     *
     * @param  Builder<Exercise>  $scope
     */
    public function deleteContradictingOverridesIn(Builder $scope, int $therapistUserId, bool $isVisible): int
    {
        return TherapistExerciseVisibility::query()
            ->where('therapist_user_id', $therapistUserId)
            ->where('is_visible', '<>', $isVisible)
            ->whereIn('exercise_id', $this->defaultIdsIn($scope)->select('exercise.id'))
            ->delete();
    }

    /**
     * Default exercises in the scope whose effective state differs from $isActive.
     *
     * @param  Builder<Exercise>  $scope
     */
    public function countDefaultsChangingIn(Builder $scope, int $therapistUserId, bool $isActive): int
    {
        $builder = (clone $scope)->where('exercise.is_default', true);

        return ExerciseVisibilityResolver::whereEffectiveActive($builder, $therapistUserId, ! $isActive)->count();
    }

    /**
     * Own custom exercises in the scope whose is_active differs from $isActive.
     *
     * @param  Builder<Exercise>  $scope
     */
    public function countOwnCustomsChangingIn(Builder $scope, int $therapistUserId, bool $isActive): int
    {
        return (clone $scope)
            ->where('exercise.is_default', false)
            ->where('exercise.user_id', $therapistUserId)
            ->where('exercise.is_active', '<>', $isActive)
            ->count();
    }

    /**
     * @param  Builder<Exercise>  $scope
     */
    private function defaultIdsIn(Builder $scope): QueryBuilder
    {
        return (clone $scope)
            ->toBase()
            ->where('exercise.is_default', true)
            ->select([]);
    }
}
