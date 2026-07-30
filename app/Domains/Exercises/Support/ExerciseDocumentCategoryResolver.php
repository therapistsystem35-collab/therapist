<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

final class ExerciseDocumentCategoryResolver
{
    public static function resolve(string $mime, string $extension): string
    {
        $extension = strtolower(ltrim($extension, '.'));

        if ($mime === 'application/pdf' || $extension === 'pdf') {
            return 'pdf';
        }

        if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)
            || in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return 'image';
        }

        return 'document';
    }
}
