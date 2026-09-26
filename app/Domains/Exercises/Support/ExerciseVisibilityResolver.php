<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

use App\Domains\Exercises\Models\Exercise;
use Illuminate\Database\Eloquent\Builder;

/**
 * Per-therapist effective active state for exercise queries, in one SQL expression.
 *
 * Resolution order:
 *   1. Custom exercise: its own is_active.
 *   2. Default exercise with an override row: the override.
 *   3. Default exercise without an override: the therapist's default_library_enabled.
 *
 * The admin is_active flag on default rows stays an outer platform gate, so an
 * override can never resurrect an admin-deactivated default.
 *
 * Both lookups are subqueries (no JOIN): the override is a single-row probe on
 * the (therapist_user_id, exercise_id) unique index, and the library mode is an
 * uncorrelated subquery PostgreSQL evaluates once per statement.
 */
final class ExerciseVisibilityResolver
{
    public const string EFFECTIVE_ACTIVE_ALIAS = 'is_effectively_active';

    public static function effectiveActiveSql(): string
    {
        return '(CASE WHEN exercise.is_default = false THEN exercise.is_active'
            .' ELSE (exercise.is_active AND COALESCE('
            .'(SELECT tev.is_visible FROM therapist_exercise_visibility tev'
            .' WHERE tev.therapist_user_id = ? AND tev.exercise_id = exercise.id),'
            .' (SELECT tp.default_library_enabled FROM therapist_profiles tp WHERE tp.user_id = ?),'
            .' true)) END)';
    }

    /**
     * @return list<int>
     */
    public static function bindings(int $therapistUserId): array
    {
        return [$therapistUserId, $therapistUserId];
    }

    /**
     * @param  Builder<Exercise>  $builder
     * @return Builder<Exercise>
     */
    public static function selectEffectiveActive(Builder $builder, int $therapistUserId): Builder
    {
        return $builder->selectRaw(
            self::effectiveActiveSql().' AS '.self::EFFECTIVE_ACTIVE_ALIAS,
            self::bindings($therapistUserId),
        );
    }

    /**
     * @param  Builder<Exercise>  $builder
     * @return Builder<Exercise>
     */
    public static function whereEffectiveActive(Builder $builder, int $therapistUserId, bool $active = true): Builder
    {
        return $builder->whereRaw(
            self::effectiveActiveSql().' = '.($active ? 'true' : 'false'),
            self::bindings($therapistUserId),
        );
    }
}
