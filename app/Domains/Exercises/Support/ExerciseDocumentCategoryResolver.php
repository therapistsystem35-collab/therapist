<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

final class ExerciseDocumentCategoryResolver
{
    /** @var list<string> */
    public const array IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    public static function resolve(string $mime, string $extension): string
    {
        $extension = strtolower(ltrim($extension, '.'));
        $mime = strtolower(trim($mime));

        if ($mime === 'application/pdf' || $extension === 'pdf') {
            return 'pdf';
        }

        if (str_starts_with($mime, 'image/')
            || in_array($extension, self::IMAGE_EXTENSIONS, true)) {
            return 'image';
        }

        return 'document';
    }

    /**
     * Prefer real file extension over a possibly wrong stored category
     * (e.g. PDF uploaded while the form still said "Image").
     */
    public static function resolveFromStored(string $fileType, string $fileName, ?string $storedCategory = null): string
    {
        $extension = strtolower(ltrim($fileType, '.'));
        if ($extension === '') {
            $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        }

        if ($extension === 'pdf' || in_array($extension, self::IMAGE_EXTENSIONS, true)) {
            return self::resolve('', $extension);
        }

        $stored = strtolower(trim((string) $storedCategory));
        if (in_array($stored, ['image', 'pdf', 'document'], true)) {
            return $stored;
        }

        return 'document';
    }
}
