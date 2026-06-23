<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

use Illuminate\Support\Carbon;

final class SubscriptionDurationCalculator
{
    public const DAYS_PER_MONTH = 30;

    public static function daysFromMonths(int $months): int
    {
        return $months * self::DAYS_PER_MONTH;
    }

    public static function extendFromCurrent(?Carbon $currentEndsAt, int $daysToAdd): Carbon
    {
        $base = $currentEndsAt ?? now();

        if ($base->isPast()) {
            $base = now();
        }

        return $base->copy()->addDays($daysToAdd);
    }
}
