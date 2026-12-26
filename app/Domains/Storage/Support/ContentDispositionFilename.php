<?php

declare(strict_types=1);

namespace App\Domains\Storage\Support;

final class ContentDispositionFilename
{
    public static function sanitize(string $filename): string
    {
        $withoutQuotesAndNewlines = str_replace(['"', "\r", "\n"], '', $filename);

        return preg_replace('/[\x00-\x1F\x7F]/', '', $withoutQuotesAndNewlines) ?? '';
    }

    public static function attachment(string $filename): string
    {
        return 'attachment; filename="'.self::sanitize($filename).'"';
    }

    /** Shown in the browser tab (PDF viewer, image) instead of saved; the name is kept for a later Save. */
    public static function inline(string $filename): string
    {
        return 'inline; filename="'.self::sanitize($filename).'"';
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
