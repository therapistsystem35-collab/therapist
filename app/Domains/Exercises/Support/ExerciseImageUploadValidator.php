<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

use App\Domains\Storage\Support\DocumentUploadValidator;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;

final class ExerciseImageUploadValidator
{
    /** @var list<string> */
    private const array ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    public static function validate(UploadedFile $file): void
    {
        $size = (int) $file->getSize();
        $max = DocumentUploadValidator::maxFileSize();

        if ($size <= 0 || $size > $max) {
            throw new InvalidArgumentException(
                'Image exceeds the maximum allowed size of 25 MB.',
            );
        }

        $mime = (string) ($file->getMimeType() ?: $file->getClientMimeType());

        if (! in_array($mime, self::ALLOWED_MIMES, true)) {
            throw new InvalidArgumentException(
                'File type not allowed. Accepted types: JPEG, PNG, WebP.',
            );
        }
    }
}
