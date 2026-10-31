<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use App\Domains\Appointments\Support\LevantineArabicDate;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * A day and a time as the patient reads them on a booking page, in the page language. Arabic follows
 * the WhatsApp messages (LevantineArabicDate): Levantine month names, صباحاً or مساءً, Western digits,
 * so "الخميس 5 تشرين الثاني" and "2:30 مساءً". English reads "Thursday 5 November" and "2:30 PM".
 */
final class BookingPatientDate
{
    public static function day(CarbonInterface $date, ?string $locale = null): string
    {
        if (self::arabic($locale)) {
            return CarbonImmutable::instance($date)->locale('ar')->translatedFormat('l').' '.LevantineArabicDate::dayMonth($date);
        }

        return CarbonImmutable::instance($date)->locale('en')->translatedFormat('l j F');
    }

    /**
     * The day with its year, for the summary card: "Thursday 5 November 2026", "الخميس 5 تشرين الثاني 2026".
     */
    public static function dayWithYear(CarbonInterface $date, ?string $locale = null): string
    {
        return self::day($date, $locale).' '.$date->format('Y');
    }

    /**
     * The calendar heading: "November 2026", "تشرين الثاني 2026".
     */
    public static function monthYear(CarbonInterface $date, ?string $locale = null): string
    {
        return self::arabic($locale)
            ? LevantineArabicDate::monthYear($date)
            : CarbonImmutable::instance($date)->locale('en')->translatedFormat('F Y');
    }

    /**
     * The short form for a line that also says the time: "Wed 4 Nov" in English. Levantine month names
     * have no short form, so Arabic reads the same as day().
     */
    public static function shortDay(CarbonInterface $date, ?string $locale = null): string
    {
        return self::arabic($locale)
            ? self::day($date, 'ar')
            : CarbonImmutable::instance($date)->locale('en')->translatedFormat('D j M');
    }

    /**
     * @param  string  $time  H:i, practice local
     */
    public static function time(string $time, ?string $locale = null): string
    {
        $clock = CarbonImmutable::createFromFormat('H:i', substr($time, 0, 5));

        return self::arabic($locale) ? LevantineArabicDate::time($clock) : $clock->format('g:i A');
    }

    private static function arabic(?string $locale): bool
    {
        return BookingMessageText::normalizeLocale($locale ?? app()->getLocale()) === 'ar';
    }
}
