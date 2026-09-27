<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

final class ExerciseDifficultyLevels extends ExerciseJsonCatalog
{
    protected static function dataPath(): string
    {
        return 'data/exercise-difficulty-levels.json';
    }

    protected static function catalogLabel(): string
    {
        return 'difficulty levels';
    }

    protected static function catalogItemLabel(): string
    {
        return 'difficulty level';
    }
}
