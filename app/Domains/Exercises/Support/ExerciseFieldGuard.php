<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

use App\Domains\Exercises\Exceptions\InvalidExerciseDataException;
use App\Domains\Exercises\Requests\ExerciseFormRules;

/**
 * Domain-level check of an exercise write, so the Actions stay safe when called without the
 * form rules. It enforces the same limits as {@see ExerciseFormRules}. A null argument means
 * "not being written" and is skipped.
 */
final class ExerciseFieldGuard
{
    public static function assertValid(
        string $name,
        ?string $targetMuscle,
        ?string $difficultyLevel,
        ?string $videoUrl = null,
        ?string $desc = null,
        ?string $instructions = null,
        ?string $bodyArea = null,
        ?string $equipmentNeeded = null,
    ): void {
        $trimmedName = trim($name);

        if ($trimmedName === '') {
            throw new InvalidExerciseDataException('Exercise name is required.');
        }

        self::assertMaxLength($trimmedName, ExerciseFormRules::NAME_MAX, 'Exercise name');
        self::assertMaxLength($desc, ExerciseFormRules::DESC_MAX, 'Description');
        self::assertMaxLength($instructions, ExerciseFormRules::INSTRUCTIONS_MAX, 'Instructions');
        self::assertMaxLength($bodyArea, ExerciseFormRules::BODY_AREA_MAX, 'Body area');
        self::assertMaxLength($equipmentNeeded, ExerciseFormRules::EQUIPMENT_MAX, 'Equipment');

        if ($targetMuscle !== null && ! in_array($targetMuscle, ExerciseTargetMuscles::values(), true)) {
            throw new InvalidExerciseDataException('Target muscle is not a valid preset value.');
        }

        if ($difficultyLevel !== null && ! in_array($difficultyLevel, ExerciseDifficultyLevels::values(), true)) {
            throw new InvalidExerciseDataException('Difficulty level is not a valid preset value.');
        }

        if (trim((string) $videoUrl) !== '' && ! ExerciseVideoUrl::isValid((string) $videoUrl)) {
            throw new InvalidExerciseDataException('Video URL must be a valid URL with at most '.ExerciseVideoUrl::MAX_LENGTH.' characters.');
        }
    }

    private static function assertMaxLength(?string $value, int $max, string $label): void
    {
        if ($value !== null && mb_strlen($value) > $max) {
            throw new InvalidExerciseDataException("{$label} must be at most {$max} characters.");
        }
    }
}
