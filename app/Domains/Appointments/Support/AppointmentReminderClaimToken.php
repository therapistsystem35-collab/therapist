<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Support;

use Illuminate\Support\Str;

/**
 * `reminder_job_id` holds either a job id (plain UUID) or, while send() owns
 * the row, a claim token. The prefix tells them apart, so re-arm paths can
 * skip an in-flight send instead of clearing its claim mid-delivery.
 */
final class AppointmentReminderClaimToken
{
    public const string PREFIX = 'claim:';

    public static function mint(): string
    {
        return self::PREFIX.Str::uuid();
    }

    public static function isClaim(?string $token): bool
    {
        return $token !== null && str_starts_with($token, self::PREFIX);
    }
}
