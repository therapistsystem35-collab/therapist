<?php

declare(strict_types=1);

namespace App\Domains\Storage\Support;

use Illuminate\Http\UploadedFile;
use InvalidArgumentException;

final class DocumentUploadValidator
{
    private const int MAX_FILE_SIZE = 26214400;

    /** @var list<string> */
    private const array ALLOWED_MIMES = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    public static function validate(UploadedFile $file): void
    {
        $size = (int) $file->getSize();

        if ($size <= 0 || $size > self::MAX_FILE_SIZE) {
            throw new InvalidArgumentException(
                'File exceeds the maximum allowed size of 25 MB.',
            );
        }

        $mime = (string) ($file->getMimeType() ?: $file->getClientMimeType());

        if (! in_array($mime, self::ALLOWED_MIMES, true)) {
            throw new InvalidArgumentException(
                'File type not allowed. Accepted types: PDF, JPEG, PNG, WebP.',
            );
        }
    }

    public static function maxFileSize(): int
    {
        return self::MAX_FILE_SIZE;
    }
}
