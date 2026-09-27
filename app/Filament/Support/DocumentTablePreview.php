<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Illuminate\Support\Str;

/**
 * Shared table-preview formatting for patient- and case-document lists.
 *
 * Panel Concerns keep authorize / upload / delete / refresh; this only owns
 * display truncation so both surfaces do not duplicate Str::limit rules.
 */
final class DocumentTablePreview
{
    public const FILE_NAME_PREVIEW_LENGTH = 16;

    public const CATEGORY_PREVIEW_LENGTH = 16;

    public static function fileName(?string $fileName): string
    {
        if (! filled($fileName)) {
            return 'Unknown';
        }

        return Str::limit((string) $fileName, self::FILE_NAME_PREVIEW_LENGTH);
    }

    public static function category(?string $category): string
    {
        if (! filled($category)) {
            return '';
        }

        return Str::limit((string) $category, self::CATEGORY_PREVIEW_LENGTH);
    }

    public static function isFileNameTruncated(?string $fileName): bool
    {
        if (! filled($fileName)) {
            return false;
        }

        return mb_strlen((string) $fileName) > self::FILE_NAME_PREVIEW_LENGTH;
    }

    public static function isCategoryTruncated(?string $category): bool
    {
        if (! filled($category)) {
            return false;
        }

        return mb_strlen((string) $category) > self::CATEGORY_PREVIEW_LENGTH;
    }
}
