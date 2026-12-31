<?php

declare(strict_types=1);

namespace App\Domains\Storage\Support;

use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

final class ContentDispositionFilename
{
    public static function sanitize(string $filename): string
    {
        $withoutQuotesAndNewlines = str_replace(['"', "\r", "\n"], '', $filename);

        return preg_replace('/[\x00-\x1F\x7F]/', '', $withoutQuotesAndNewlines) ?? '';
    }

    public static function attachment(string $filename): string
    {
        return self::make('attachment', $filename);
    }

    /** Shown in the browser tab (PDF viewer, image) instead of saved; the name is kept for a later Save. */
    public static function inline(string $filename): string
    {
        return self::make('inline', $filename);
    }

    /**
     * The Content-Disposition value (`attachment` or `inline`) for a stored file's original name. A plain ASCII name
     * stays the simple `filename="…"`; any other name (Arabic, or with %, / or \) follows RFC 6266: the UTF-8 name
     * plus an ASCII fallback for old clients, "document" with the file's extension when nothing readable is left.
     * `$path` (the storage key) gives that extension, and names an empty file name "document.<ext>".
     */
    public static function make(string $type, string $filename, string $path = ''): string
    {
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION) ?: pathinfo($path, PATHINFO_EXTENSION));
        $default = 'document'.($extension !== '' ? '.'.$extension : '');

        $name = trim(self::sanitize($filename));
        if ($name === '' && $path !== '') {
            $name = $default;
        }

        if (preg_match('/^[\x20-\x7E]*$/', $name) === 1 && strpbrk($name, '%/\\') === false) {
            return $type.'; filename="'.$name.'"';
        }

        $fallback = trim(self::sanitize(str_replace(['%', '/', '\\'], '-', Str::ascii($name))));
        if ($fallback === '' || trim(pathinfo($fallback, PATHINFO_FILENAME), ' -_.') === '') {
            $fallback = $default;
        }

        return HeaderUtils::makeDisposition($type, str_replace(['/', '\\'], '-', $name), $fallback);
    }

    /**
     * The content type a stored file opens inline with, from its name (else its storage path). Only the upload
     * types (DocumentUploadRules::MIMES) open inline; anything else returns null and stays a download.
     */
    public static function inlineContentType(string $filename, string $path = ''): ?string
    {
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION) ?: pathinfo($path, PATHINFO_EXTENSION));

        return match ($extension) {
            'pdf' => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => null,
        };
    }

    /**
     * Response overrides for a temporary storage link: an inline view (with a content type so the PDF viewer or
     * image opens) when asked and the type allows it, otherwise the usual attachment download.
     *
     * @return array<string, string>
     */
    public static function responseOverrides(string $filename, string $path, bool $inline): array
    {
        $contentType = $inline ? self::inlineContentType($filename, $path) : null;

        return $contentType === null
            ? ['ResponseContentDisposition' => self::attachment($filename)]
            : [
                'ResponseContentDisposition' => self::inline($filename),
                'ResponseContentType' => $contentType,
            ];
    }
}
