<?php

declare(strict_types=1);

namespace App\Core\Analytics\Support;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Turns a preset (or custom dates) into an AnalyticsPeriod. No database access.
 *
 * Every boundary is derived from calendar dates and then pinned to local
 * midnight, so DST changes never shift a boundary or the previous period.
 */
final class AnalyticsPeriodResolver
{
    public const string PLATFORM_TIMEZONE = 'Asia/Beirut';

    /** @var list<string> */
    public const array TRAILING_PRESETS = ['7_days', '30_days', '90_days', '12_months'];

    /** @var list<string> */
    public const array CALENDAR_PRESETS = ['daily', 'weekly', 'monthly', 'yearly'];

    public const int MAX_CUSTOM_MONTHS = 24;

    /**
     * @param  list<string>  $allowedPresets  Presets to accept, besides `custom`.
     */
    public function resolve(
        string $preset,
        string $dateFrom = '',
        string $dateTo = '',
        array $allowedPresets = self::TRAILING_PRESETS,
        bool $compare = true,
        ?int $planId = null,
        ?int $therapistId = null,
        ?CarbonImmutable $now = null,
    ): AnalyticsPeriod {
        if ($preset !== 'custom' && ! in_array($preset, $allowedPresets, true)) {
            throw ValidationException::withMessages(['period' => 'Choose a valid date range.']);
        }

        $zone = self::PLATFORM_TIMEZONE;
        $now = ($now ?? CarbonImmutable::now())->setTimezone($zone);
        $today = CarbonImmutable::parse($now->toDateString(), 'UTC');

        [$fromDate, $toDate, $previousFromDate, $previousToDate] = $preset === 'custom'
            ? $this->custom($dateFrom, $dateTo)
            : $this->preset($preset, $today);

        return new AnalyticsPeriod(
            preset: $preset,
            from: $this->localMidnight($fromDate),
            to: $this->localMidnight($toDate),
            previousFrom: $this->localMidnight($previousFromDate),
            previousTo: $this->localMidnight($previousToDate),
            now: $now,
            compare: $compare,
            planId: $planId,
            therapistId: $therapistId,
            timezone: $zone,
            storageTimezone: (string) config('app.timezone', $zone),
        );
    }

    /** @return array{CarbonImmutable, CarbonImmutable, CarbonImmutable, CarbonImmutable} */
    private function custom(string $dateFrom, string $dateTo): array
    {
        if ($dateFrom === '' || $dateTo === '') {
            throw ValidationException::withMessages(['dateFrom' => 'Choose both custom dates.']);
        }

        try {
            $from = CarbonImmutable::createFromFormat('!Y-m-d', $dateFrom, 'UTC');
            $last = CarbonImmutable::createFromFormat('!Y-m-d', $dateTo, 'UTC');
        } catch (\Throwable) {
            throw ValidationException::withMessages(['dateFrom' => 'Use valid calendar dates.']);
        }

        if ($from === false || $last === false || $from->format('Y-m-d') !== $dateFrom || $last->format('Y-m-d') !== $dateTo) {
            throw ValidationException::withMessages(['dateFrom' => 'Use valid calendar dates.']);
        }

        $to = $last->addDay();

        if ($to->lessThanOrEqualTo($from)) {
            throw ValidationException::withMessages(['dateTo' => 'The end date must be on or after the start date.']);
        }

        if ($from->lessThan($to->subMonthsNoOverflow(self::MAX_CUSTOM_MONTHS))) {
            throw ValidationException::withMessages(['dateTo' => 'Custom ranges cannot be longer than 24 months.']);
        }

        $days = (int) $from->diffInDays($to, true);

        return [$from, $to, $from->subDays($days), $from];
    }

    /** @return array{CarbonImmutable, CarbonImmutable, CarbonImmutable, CarbonImmutable} */
    private function preset(string $preset, CarbonImmutable $today): array
    {
        $tomorrow = $today->addDay();

        return match ($preset) {
            '7_days' => $this->trailing($tomorrow, 7),
            '30_days' => $this->trailing($tomorrow, 30),
            '90_days' => $this->trailing($tomorrow, 90),
            '12_months' => [$tomorrow->subMonthsNoOverflow(12), $tomorrow, $tomorrow->subMonthsNoOverflow(24), $tomorrow->subMonthsNoOverflow(12)],
            'daily' => [$today, $tomorrow, $today->subDay(), $today],
            'weekly' => $this->calendarWeek($today),
            'monthly' => [
                $today->startOfMonth(),
                $today->startOfMonth()->addMonthNoOverflow(),
                $today->startOfMonth()->subMonthNoOverflow(),
                $today->startOfMonth(),
            ],
            'yearly' => [
                $today->startOfYear(),
                $today->startOfYear()->addYear(),
                $today->startOfYear()->subYear(),
                $today->startOfYear(),
            ],
        };
    }

    /** @return array{CarbonImmutable, CarbonImmutable, CarbonImmutable, CarbonImmutable} */
    private function trailing(CarbonImmutable $tomorrow, int $days): array
    {
        $from = $tomorrow->subDays($days);

        return [$from, $tomorrow, $from->subDays($days), $from];
    }

    /** @return array{CarbonImmutable, CarbonImmutable, CarbonImmutable, CarbonImmutable} */
    private function calendarWeek(CarbonImmutable $today): array
    {
        $monday = $today->startOfWeek(CarbonImmutable::MONDAY);

        return [$monday, $monday->addWeek(), $monday->subWeek(), $monday];
    }

    private function localMidnight(CarbonImmutable $utcDate): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $utcDate->toDateString(), self::PLATFORM_TIMEZONE);
    }
}
