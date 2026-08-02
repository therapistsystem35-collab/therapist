<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

final class ClampToolLimit
{
    public static function clamp(mixed $limit, int $default = 10, int $min = 1, int $max = 20): int
    {
        if ($limit === null || $limit === '') {
            return $default;
        }

        return max($min, min($max, (int) $limit));
    }
}
