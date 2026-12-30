<?php

declare(strict_types=1);

namespace App\Domains\AssessmentDictionary\Support;

use Illuminate\Http\UploadedFile;

/**
 * The document types the dictionary accepts: PDF, Word, Excel, PowerPoint and images, up to 20 MB (the PHP upload
 * limit in docker/php/uploads.ini, the same as the other document uploads).
 *
 * A file passes when its extension is listed and the type detected from its bytes is one that extension can have
 * (older Office files read as a generic OLE container, newer ones sometimes as a zip). The stored type is the
 * extension's canonical one, so a download always carries the right Content-Type.
 */
final class AssessmentFileType
{
    public const int MAX_KILOBYTES = 20_480;

    private const array OLE = ['application/CDFV2', 'application/x-ole-storage', 'application/vnd.ms-office'];

    /**
     * extension => [canonical type, detected types it accepts]
     *
     * @var array<string, array{0: string, 1: list<string>}>
     */
    private const array TYPES = [
        'pdf' => ['application/pdf', ['application/pdf']],
        'doc' => ['application/msword', ['application/msword', ...self::OLE]],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip']],
        'xls' => ['application/vnd.ms-excel', ['application/vnd.ms-excel', ...self::OLE]],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip']],
        'ppt' => ['application/vnd.ms-powerpoint', ['application/vnd.ms-powerpoint', ...self::OLE]],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip']],
        'jpg' => ['image/jpeg', ['image/jpeg']],
        'jpeg' => ['image/jpeg', ['image/jpeg']],
        'png' => ['image/png', ['image/png']],
        'webp' => ['image/webp', ['image/webp']],
    ];

    /** @return list<string> */
    public static function extensions(): array
    {
        return array_keys(self::TYPES);
    }

    public static function extensionOf(UploadedFile $file): string
    {
        return strtolower((string) $file->getClientOriginalExtension());
    }

    public static function accepts(UploadedFile $file): bool
    {
        $type = self::TYPES[self::extensionOf($file)] ?? null;

        return $type !== null && in_array((string) $file->getMimeType(), $type[1], true);
    }

    /** The canonical Content-Type of an accepted file. */
    public static function canonicalMime(UploadedFile $file): string
    {
        return self::TYPES[self::extensionOf($file)][0] ?? 'application/octet-stream';
    }

    /** Whether a browser can show the file in a tab (PDF viewer or image) instead of saving it. */
    public static function previewable(string $mimeType): bool
    {
        return $mimeType === 'application/pdf' || str_starts_with($mimeType, 'image/');
    }
}
