<?php

declare(strict_types=1);

namespace App\Domains\Settings\Support;

/**
 * Whitelist of upload extensions offered as toggle choices on the admin settings UI.
 *
 * @phpstan-type ExtensionList list<string>
 */
final class UploadAllowedExtensions
{
    /**
     * @return ExtensionList
     */
    public static function extensions(): array
    {
        return [
            'pdf',
            'jpg',
            'jpeg',
            'png',
            'gif',
            'webp',
            'doc',
            'docx',
            'xls',
            'xlsx',
            'txt',
            'csv',
            'mp4',
            'mov',
        ];
    }

    /**
     * Human-readable labels keyed by extension (lowercase).
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'pdf' => 'PDF',
            'jpg' => 'JPG',
            'jpeg' => 'JPEG',
            'png' => 'PNG',
            'gif' => 'GIF',
            'webp' => 'WebP',
            'doc' => 'DOC',
            'docx' => 'DOCX',
            'xls' => 'XLS',
            'xlsx' => 'XLSX',
            'txt' => 'TXT',
            'csv' => 'CSV',
            'mp4' => 'MP4',
            'mov' => 'MOV',
        ];
    }
}
