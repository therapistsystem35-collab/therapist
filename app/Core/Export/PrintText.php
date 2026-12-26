<?php

declare(strict_types=1);

namespace App\Core\Export;

use Carbon\Carbon;

/**
 * Values for print template props (resources/js/print): text trimmed to null when empty, dates as
 * the reports have always shown them ("Jul 20, 2026"). The template prints a dash for null.
 */
final class PrintText
{
    public static function text(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : $text;
    }

    public static function date(mixed $value, string $format = 'M d, Y'): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Carbon::parse($value)->format($format);
    }
}
