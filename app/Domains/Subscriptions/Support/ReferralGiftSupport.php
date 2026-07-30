<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

final class ReferralGiftSupport
{
    public const NOTES_PREFIX = 'Referral gift: ';

    public const GIFT_MONTHS = 1;

    public static function giftDays(): int
    {
        return SubscriptionDurationCalculator::daysFromMonths(self::GIFT_MONTHS);
    }

    public static function buildNotes(?string $adminNote): string
    {
        $trimmed = $adminNote !== null ? trim($adminNote) : '';

        if ($trimmed === '') {
            return self::NOTES_PREFIX;
        }

        return self::NOTES_PREFIX.$trimmed;
    }
}
