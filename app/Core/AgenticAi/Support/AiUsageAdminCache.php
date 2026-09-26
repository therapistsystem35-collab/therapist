<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Support;

final class AiUsageAdminCache
{
    public const string PREFIX = 'admin:ai-usage:v2';

    public const string VERSION_KEY = 'admin:ai-usage:version';

    public static function bump(): void
    {
        $current = (int) cache()->get(self::VERSION_KEY, 1);
        cache()->forever(self::VERSION_KEY, $current + 1);
    }

    public static function version(): int
    {
        return (int) cache()->get(self::VERSION_KEY, 1);
    }
}
