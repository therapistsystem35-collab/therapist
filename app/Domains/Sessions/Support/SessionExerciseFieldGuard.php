<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Support;

use App\Domains\Sessions\Enums\ExerciseSide;
use App\Domains\Sessions\Exceptions\InvalidSessionExerciseException;

final class SessionExerciseFieldGuard
{
    private const SETS_MAX = 20;

    private const REPS_MAX = 500;

    private const DURATION_SECONDS_MAX = 86400;

    private const WEIGHT_MAX = 1000;

    private const TIMES_PER_DAY_MAX = 10;

    private const DAYS_PER_WEEK_MAX = 7;

    public static function assertBounds(
        ?int $sets,
        ?int $reps,
        ?float $weight,
        ?int $durationSeconds,
        ?int $timesPerDay = null,
        ?int $daysPerWeek = null,
        ?string $side = null,
    ): void {
        if ($sets !== null && ($sets < 1 || $sets > self::SETS_MAX)) {
            throw new InvalidSessionExerciseException(
                sprintf('Sets must be between 1 and %d.', self::SETS_MAX),
            );
        }

        if ($reps !== null && ($reps < 1 || $reps > self::REPS_MAX)) {
            throw new InvalidSessionExerciseException(
                sprintf('Reps must be between 1 and %d.', self::REPS_MAX),
            );
        }

        if ($weight !== null && ($weight < 0 || $weight > self::WEIGHT_MAX)) {
            throw new InvalidSessionExerciseException(
                sprintf('Weight must be between 0 and %s.', (string) self::WEIGHT_MAX),
            );
        }

        if ($durationSeconds !== null && ($durationSeconds < 1 || $durationSeconds > self::DURATION_SECONDS_MAX)) {
            throw new InvalidSessionExerciseException(
                sprintf('Duration must be between 1 and %d seconds.', self::DURATION_SECONDS_MAX),
            );
        }

        if ($timesPerDay !== null && ($timesPerDay < 1 || $timesPerDay > self::TIMES_PER_DAY_MAX)) {
            throw new InvalidSessionExerciseException(
                sprintf('Times per day must be between 1 and %d.', self::TIMES_PER_DAY_MAX),
            );
        }

        if ($daysPerWeek !== null && ($daysPerWeek < 1 || $daysPerWeek > self::DAYS_PER_WEEK_MAX)) {
            throw new InvalidSessionExerciseException(
                sprintf('Days per week must be between 1 and %d.', self::DAYS_PER_WEEK_MAX),
            );
        }

        if ($side !== null && ExerciseSide::tryFrom($side) === null) {
            throw new InvalidSessionExerciseException('Side must be left, right, both or each side.');
        }
    }
}
