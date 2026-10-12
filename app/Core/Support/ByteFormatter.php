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

    /**
     * Adaptive one-decimal size for storage usage displays (B, KB, MB, GB, TB),
     * so small usage never rounds to "0.0 MB".
     */
    public static function compact(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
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

        return number_format($value, 1, '.', '').' '.$units[$unitIndex];
    }
}
