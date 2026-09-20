<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

use Illuminate\Support\Str;

final class ExerciseBodyAreas extends ExerciseJsonCatalog
{
    protected static function dataPath(): string
    {
        return 'data/exercise-body-areas.json';
    }

    protected static function catalogLabel(): string
    {
        return 'body areas';
    }

    protected static function catalogItemLabel(): string
    {
        return 'body area';
    }

    public static function label(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return '';
        }

        return match ($trimmed) {
            'jaw_tmj' => 'Jaw / TMJ',
            default => Str::of($trimmed)->replace('_', ' ')->title()->toString(),
        };
    }
}
