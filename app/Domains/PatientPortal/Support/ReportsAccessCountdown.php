<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Support;

use App\Domains\PatientPortal\Jobs\AutoDeclineStalePendingReportsAccessJob;
use Carbon\CarbonInterface;

/**
 * Time left to approve a pending reports access request before it is auto-declined. `Expired` once it ran out.
 */
final class ReportsAccessCountdown
{
    public const string EXPIRED = 'Expired';

    public static function label(CarbonInterface $pendingSince): string
    {
        $expiresAt = $pendingSince->copy()->addDays(AutoDeclineStalePendingReportsAccessJob::STALE_AFTER_DAYS);

        if (now()->greaterThanOrEqualTo($expiresAt)) {
            return self::EXPIRED;
        }

        $diffSeconds = (int) now()->diffInSeconds($expiresAt);
        $diffMinutes = (int) ceil($diffSeconds / 60);

        if ($diffMinutes < 60) {
            return $diffMinutes.' minute'.($diffMinutes === 1 ? '' : 's').' remaining to approve';
        }

        $diffHours = (int) ceil($diffSeconds / 3600);

        if ($diffHours < 48) {
            return $diffHours.' hour'.($diffHours === 1 ? '' : 's').' remaining to approve';
        }

        $diffDays = (int) ceil($diffSeconds / 86400);

        return $diffDays.' day'.($diffDays === 1 ? '' : 's').' remaining to approve';
    }
}
