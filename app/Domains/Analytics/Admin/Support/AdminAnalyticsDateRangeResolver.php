<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Support;

use App\Domains\Analytics\Admin\DTO\AdminAnalyticsFilterData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AdminAnalyticsDateRangeResolver
{
    public const string TIMEZONE = 'Asia/Beirut';

    /** @var list<string> */
    public const array PRESETS = ['7_days', '30_days', '90_days', '12_months', 'custom'];

    public function resolve(
        string $preset,
        string $dateFrom = '',
        string $dateTo = '',
        bool $compare = true,
        ?int $planId = null,
        ?int $therapistId = null,
    ): AdminAnalyticsFilterData {
        if (! in_array($preset, self::PRESETS, true)) {
            throw ValidationException::withMessages(['period' => 'Choose a valid date range.']);
        }

        $now = CarbonImmutable::now(self::TIMEZONE);

        if ($preset === 'custom') {
            if ($dateFrom === '' || $dateTo === '') {
                throw ValidationException::withMessages(['dateFrom' => 'Choose both custom dates.']);
            }

            try {
                $fromLocal = CarbonImmutable::createFromFormat('!Y-m-d', $dateFrom, self::TIMEZONE);
                $toLocal = CarbonImmutable::createFromFormat('!Y-m-d', $dateTo, self::TIMEZONE)->addDay()->startOfDay();
            } catch (\Throwable) {
                throw ValidationException::withMessages(['dateFrom' => 'Use valid calendar dates.']);
            }

            if ($toLocal->lte($fromLocal)) {
                throw ValidationException::withMessages(['dateTo' => 'The end date must be on or after the start date.']);
            }

            if ($fromLocal->lt($toLocal->subMonthsNoOverflow(24))) {
                throw ValidationException::withMessages(['dateTo' => 'Custom ranges cannot be longer than 24 months.']);
            }
        } else {
            $toLocal = $now->startOfDay()->addDay();
            $fromLocal = match ($preset) {
                '7_days' => $toLocal->subDays(7),
                '30_days' => $toLocal->subDays(30),
                '90_days' => $toLocal->subDays(90),
                '12_months' => $toLocal->subMonthsNoOverflow(12),
            };
        }

        $this->validateForeignFilters($planId, $therapistId);

        $seconds = $fromLocal->diffInSeconds($toLocal);
        $previousToLocal = $fromLocal;
        $previousFromLocal = $previousToLocal->subSeconds($seconds);

        return new AdminAnalyticsFilterData(
            preset: $preset,
            from: $fromLocal->utc(),
            to: $toLocal->utc(),
            previousFrom: $previousFromLocal->utc(),
            previousTo: $previousToLocal->utc(),
            compare: $compare,
            planId: $planId,
            therapistId: $therapistId,
            timezone: self::TIMEZONE,
        );
    }

    private function validateForeignFilters(?int $planId, ?int $therapistId): void
    {
        if ($planId !== null && ! DB::table('subscription_plans')->where('id', $planId)->exists()) {
            throw ValidationException::withMessages(['planId' => 'Choose a valid current plan.']);
        }

        if ($therapistId !== null && ! DB::table('users')
            ->where('id', $therapistId)
            ->where('role', 'therapist')
            ->whereNull('deleted_at')
            ->exists()) {
            throw ValidationException::withMessages(['therapistId' => 'Choose a valid therapist.']);
        }
    }
}
