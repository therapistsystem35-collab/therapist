<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Support;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Support\CaseMutationGuard;
use App\Domains\Sessions\Exceptions\InvalidSessionStateException;
use Carbon\Carbon;

final class SessionFieldGuard
{
    private const DURATION_MIN = 1;

    private const DURATION_MAX = 480;

    private const PAIN_MIN = 0;

    private const PAIN_MAX = 10;

    public static function assertCaseAllowsNewSession(Injury $case): void
    {
        try {
            CaseMutationGuard::assertOpen($case, 'Cannot add sessions to a closed case.');
        } catch (\App\Domains\Injuries\Exceptions\InvalidCaseStateException $exception) {
            throw new InvalidSessionStateException($exception->getMessage(), 0, $exception);
        }
    }

    public static function assertCaseAllowsMutation(Injury $case, string $message): void
    {
        try {
            CaseMutationGuard::assertOpen($case, $message);
        } catch (\App\Domains\Injuries\Exceptions\InvalidCaseStateException $exception) {
            throw new InvalidSessionStateException($exception->getMessage(), 0, $exception);
        }
    }

    public static function assertDateWithinCase(string $sessionDate, Injury $case): void
    {
        $date = Carbon::parse($sessionDate)->startOfDay();

        if ($case->injury_date !== null) {
            $start = Carbon::parse($case->injury_date)->startOfDay();
            if ($date->lt($start)) {
                throw new InvalidSessionStateException(
                    'Session date cannot be before the case start date.',
                );
            }
        }

        $end = $case->end_date !== null
            ? Carbon::parse($case->end_date)->startOfDay()
            : Carbon::today()->startOfDay();

        if ($date->gt($end)) {
            throw new InvalidSessionStateException(
                'Session date cannot be after the case end date.',
            );
        }
    }

    public static function assertDuration(?int $durationMinutes): void
    {
        if ($durationMinutes === null) {
            return;
        }

        if ($durationMinutes < self::DURATION_MIN || $durationMinutes > self::DURATION_MAX) {
            throw new InvalidSessionStateException(
                sprintf('Duration must be between %d and %d minutes.', self::DURATION_MIN, self::DURATION_MAX),
            );
        }
    }

    public static function assertPainLevel(?int $painLevel, string $fieldLabel = 'Pain level'): void
    {
        if ($painLevel === null) {
            return;
        }

        if ($painLevel < self::PAIN_MIN || $painLevel > self::PAIN_MAX) {
            throw new InvalidSessionStateException(
                sprintf('%s must be between %d and %d.', $fieldLabel, self::PAIN_MIN, self::PAIN_MAX),
            );
        }
    }
}
