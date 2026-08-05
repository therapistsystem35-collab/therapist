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
}
