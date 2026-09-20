<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

final class ExerciseImportImagePath
{
    public const DEFAULT_IMAGES_DIR_RELATIVE = 'data/exercises/images_animated_webp';

    public static function forSourceId(int $sourceExerciseId, ?string $imagesDirAbsolute = null): string
    {
        $dir = $imagesDirAbsolute ?? public_path(self::DEFAULT_IMAGES_DIR_RELATIVE);

        return rtrim($dir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.sprintf('%04d.webp', $sourceExerciseId);
    }
}
