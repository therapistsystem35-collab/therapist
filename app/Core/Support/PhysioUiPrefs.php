<?php

declare(strict_types=1);

namespace App\Core\Support;

use Illuminate\Support\Facades\Cookie;

/**
 * Therapist panel UI preferences backed by cookies (readable on the server per request).
 */
final class PhysioUiPrefs
{
    public const string COOKIE_CALENDAR_VIEW = 'physio_calendar_view';

    public const string COOKIE_DEFAULT_PERIOD = 'physio_default_period';

    /** @var list<string> */
    public const array CALENDAR_VIEWS = ['day', 'week', 'month'];

    /** @var list<string> */
    public const array PERIODS = ['weekly', 'monthly', 'yearly'];

    private const int COOKIE_MINUTES = 60 * 24 * 365;

    public static function calendarView(string $default = 'week'): string
    {
        $value = (string) request()->cookie(self::COOKIE_CALENDAR_VIEW, '');

        return in_array($value, self::CALENDAR_VIEWS, true) ? $value : $default;
    }

    public static function rememberCalendarView(string $view): void
    {
        if (! in_array($view, self::CALENDAR_VIEWS, true)) {
            return;
        }

        Cookie::queue(self::COOKIE_CALENDAR_VIEW, $view, self::COOKIE_MINUTES);
    }

    public static function defaultPeriod(string $default = 'monthly'): string
    {
        $value = (string) request()->cookie(self::COOKIE_DEFAULT_PERIOD, '');

        return in_array($value, self::PERIODS, true) ? $value : $default;
    }

    public static function rememberDefaultPeriod(string $period): void
    {
        if (! in_array($period, self::PERIODS, true)) {
            return;
        }

        Cookie::queue(self::COOKIE_DEFAULT_PERIOD, $period, self::COOKIE_MINUTES);
    }
}
