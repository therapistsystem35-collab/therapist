<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

use App\Domains\Exercises\Exceptions\InvalidExerciseDataException;

final class ExerciseFieldGuard
{
    public static function assertValid(
        string $name,
        ?string $targetMuscle,
        ?string $difficultyLevel,
        ?string $videoUrl = null,
    ): void {
        $trimmedName = trim($name);

        if ($trimmedName === '') {
            throw new InvalidExerciseDataException('Exercise name is required.');
        }

        if ($targetMuscle !== null && ! in_array($targetMuscle, ExerciseTargetMuscles::values(), true)) {
            throw new InvalidExerciseDataException('Target muscle is not a valid preset value.');
        }

        if ($difficultyLevel !== null && ! in_array($difficultyLevel, ExerciseDifficultyLevels::values(), true)) {
            throw new InvalidExerciseDataException('Difficulty level is not a valid preset value.');
        }

        $trimmedVideoUrl = trim((string) $videoUrl);
        if ($trimmedVideoUrl !== '' && (strlen($trimmedVideoUrl) > 2048 || filter_var($trimmedVideoUrl, FILTER_VALIDATE_URL) === false)) {
            throw new InvalidExerciseDataException('Video URL must be a valid URL with at most 2048 characters.');
        }
    }
}
