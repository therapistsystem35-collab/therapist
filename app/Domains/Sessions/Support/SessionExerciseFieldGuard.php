<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Support;

use App\Domains\Sessions\Exceptions\InvalidSessionExerciseException;

final class SessionExerciseFieldGuard
{
    private const SETS_MAX = 20;

    private const REPS_MAX = 500;

    private const DURATION_SECONDS_MAX = 86400;

    private const WEIGHT_MAX = 1000;

    public static function assertMetricsPresent(?int $sets, ?int $reps, ?int $durationSeconds): void
    {
        if ($sets === null && $reps === null && $durationSeconds === null) {
            throw new InvalidSessionExerciseException(
                'At least one of sets, reps, or duration is required.',
            );
        }
    }

    public static function assertBounds(
        ?int $sets,
        ?int $reps,
        ?float $weight,
        ?int $durationSeconds,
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
    }
}
