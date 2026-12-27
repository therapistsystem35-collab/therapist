<?php

declare(strict_types=1);

namespace App\Http\Data\Shared\Exercises;

use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
use App\Domains\Exercises\Support\ExerciseTargetMuscles;

/** The display labels of an exercise row's catalog values (null when the value is blank). */
final class ExerciseLabels
{
    /** @param  array<string, mixed>  $row */
    public static function bodyArea(array $row): ?string
    {
        return self::label($row['body_area'] ?? null, ExerciseBodyAreas::label(...));
    }

    /** @param  array<string, mixed>  $row */
    public static function difficulty(array $row): ?string
    {
        return self::label($row['difficulety_klevel'] ?? null, ExerciseDifficultyLevels::label(...));
    }

    /** @param  array<string, mixed>  $row */
    public static function targetMuscle(array $row): ?string
    {
        return self::label($row['target_munscle'] ?? null, ExerciseTargetMuscles::label(...));
    }

    private static function label(mixed $value, callable $labelOf): ?string
    {
        return is_string($value) && trim($value) !== '' ? $labelOf($value) : null;
    }

    /**
     * The admin library's filter options with labels next to the catalog values (any other option kept as is).
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public static function labelledFilterOptions(array $options): array
    {
        $pairs = static fn (array $values, callable $labelOf): array => array_map(
            static fn (string $value): array => ['value' => $value, 'label' => $labelOf($value)],
            array_values($values),
        );

        return [
            ...$options,
            'body_areas' => $pairs($options['body_areas'] ?? [], ExerciseBodyAreas::label(...)),
            'difficulties' => $pairs($options['difficulties'] ?? [], ExerciseDifficultyLevels::label(...)),
            'target_muscles' => $pairs($options['target_muscles'] ?? [], ExerciseTargetMuscles::label(...)),
        ];
    }
}
