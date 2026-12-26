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

    public static function extensionBase(?Carbon $currentEndsAt): Carbon
    {
        $base = $currentEndsAt ?? now();

        if ($base->isPast()) {
            $base = now();
        }

        return $base->copy();
    }

    public static function extendFromCurrent(?Carbon $currentEndsAt, int $daysToAdd): Carbon
    {
        return self::extensionBase($currentEndsAt)->addDays($daysToAdd);
    }

    /**
     * New end date when a therapist renews the same plan: added to the old end date before it and
     * during the post-expiry grace; from now once the account is read only, so unpaid days are free.
     */
    public static function renewal(?Carbon $currentEndsAt, int $daysToAdd): Carbon
    {
        $stillCovered = $currentEndsAt !== null
            && now()->lte($currentEndsAt->copy()->addDays(TherapistSubscriptionGuard::POST_EXPIRY_GRACE_DAYS));

        return ($stillCovered ? $currentEndsAt->copy() : now()->copy())->addDays($daysToAdd);
    }

    /**
     * Reset the subscription window: the new end date is always measured from
     * "now" regardless of any remaining time on the current subscription.
     */
    public static function fromNow(int $daysToAdd): Carbon
    {
        return now()->copy()->addDays($daysToAdd);
    }
}
