<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

final class ExerciseTargetMuscles extends ExerciseJsonCatalog
{
    protected static function dataPath(): string
    {
        return 'data/exercise-target-muscles.json';
    }

    protected static function catalogLabel(): string
    {
        return 'target muscles';
    }

    protected static function catalogItemLabel(): string
    {
        return 'target muscle';
    }
}
