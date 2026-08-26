<?php

declare(strict_types=1);

namespace App\Domains\Users\Support;

final class NameCasing
{
    public static function format(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! preg_match('/[A-Za-z]/', $value)) {
            return $value;
        }

        return preg_replace_callback(
            "/(^|[\\s\\-'])([a-z])/",
            static fn (array $matches): string => $matches[1].strtoupper($matches[2]),
            $value,
        ) ?? $value;
    }
}
