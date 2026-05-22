<?php

declare(strict_types=1);

namespace App\Core\Support;

final class ByteFormatter
{
    public static function format(int $bytes): string
    {
        if ($bytes < 0) {
            $bytes = 0;
        }

        if ($bytes < 1024) {
            return $bytes.' B';
        }

        $units = ['KB', 'MB', 'GB', 'TB'];
        $value = (float) $bytes;
        $unitIndex = -1;

        do {
            $value /= 1024;
            $unitIndex++;
        } while ($value >= 1024 && $unitIndex < count($units) - 1);

        return number_format($value, 2, '.', '').' '.$units[$unitIndex];
    }
}
