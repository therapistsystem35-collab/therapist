<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Support;

use Carbon\CarbonImmutable;

final class AdminAnalyticsTime
{
    /** Parses a stored wall-clock timestamp (storage zone). */
    public static function parse(mixed $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        return CarbonImmutable::parse((string) $value, (string) config('app.timezone'));
    }
}
