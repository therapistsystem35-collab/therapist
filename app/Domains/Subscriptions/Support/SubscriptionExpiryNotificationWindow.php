<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

use Illuminate\Support\Carbon;

final class SubscriptionExpiryNotificationWindow
{
    public const TYPE_EXPIRY_7D = 'subscription_expiry_7d';

    public const TYPE_EXPIRY_1D = 'subscription_expiry_1d';

    public const TYPE_EXPIRED = 'subscription_expired';

    public static function resolveNotificationType(Carbon $endsAt): ?string
    {
        if ($endsAt->isToday() || $endsAt->isPast()) {
            return self::TYPE_EXPIRED;
        }

        $daysUntilExpiry = self::daysUntilExpiry($endsAt);

        if ($daysUntilExpiry <= 1) {
            return self::TYPE_EXPIRY_1D;
        }

        if ($daysUntilExpiry <= 7) {
            return self::TYPE_EXPIRY_7D;
        }

        return null;
    }

    public static function isSevenDayWindow(Carbon $endsAt): bool
    {
        return self::resolveNotificationType($endsAt) === self::TYPE_EXPIRY_7D;
    }

    public static function daysUntilExpiry(Carbon $endsAt): int
    {
        return (int) now()->startOfDay()->diffInDays($endsAt->copy()->startOfDay());
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function sevenDayWindowBounds(?Carbon $reference = null): array
    {
        $today = ($reference ?? now())->copy()->startOfDay();

        return [
            $today->copy()->addDays(2),
            $today->copy()->addDays(7)->endOfDay(),
        ];
    }
}
