<?php

declare(strict_types=1);

namespace App\Core\Analytics\Support;

/** Heat colour step of a chart cell: 0 for empty, otherwise 1..5 on a linear scale of the busiest cell. */
final class HeatLevel
{
    public const int STEPS = 5;

    public static function of(int $value, int $max): int
    {
        if ($value <= 0 || $max <= 0) {
            return 0;
        }

        return max(1, (int) ceil($value / $max * self::STEPS));
    }
}
