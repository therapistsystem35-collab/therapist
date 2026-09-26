<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

final class ExerciseImportDifficultyResolver
{
    /**
     * Heuristic difficulty from exercise name and equipment.
     */
    public static function resolve(string $name, ?string $equipment = null): string
    {
        $haystack = strtolower(trim($name.' '.($equipment ?? '')));

        if (self::containsAny($haystack, [
            'muscle up',
            'muscle-up',
            'planche',
            'pistol',
            'one arm',
            'one-arm',
            'single arm',
            'handstand push',
            'dragon flag',
        ])) {
            return 'expert';
        }

        if (self::containsAny($haystack, [
            'advanced',
            'explosive',
            'plyometric',
            'deficit',
            'weighted',
            'olympic',
            'snatch',
            'clean and jerk',
        ])) {
            return 'advanced';
        }

        if (self::containsAny($haystack, [
            'assisted',
            'beginner',
            'knee',
            'wall',
            'seated',
            'isometric',
            'stretch',
            'mobility',
        ])) {
            return 'beginner';
        }

        if (self::containsAny($haystack, [
            'easy',
        ])) {
            return 'easy';
        }

        return 'intermediate';
    }

    /**
     * @param  list<string>  $needles
     */
    private static function containsAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }
}
