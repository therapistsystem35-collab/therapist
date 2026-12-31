<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use App\Domains\Appointments\Support\LevantineArabicDate;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * A day and a time as the patient reads them on a booking page, in the page language. Arabic follows
 * the WhatsApp messages (LevantineArabicDate): Levantine month names, صباحاً or مساءً, Western digits,
 * so "الخميس 5 تشرين الثاني" and "2:30 مساءً". English reads "Thursday 5 November" and "2:30 PM";
 * French "jeudi 5 novembre" and "14:30".
 */
final class BookingPatientDate
{
    public static function day(CarbonInterface $date, ?string $locale = null): string
    {
        return match (self::language($locale)) {
            'ar' => CarbonImmutable::instance($date)->locale('ar')->translatedFormat('l').' '.LevantineArabicDate::dayMonth($date),
            'fr' => CarbonImmutable::instance($date)->locale('fr')->translatedFormat('l j F'),
            default => CarbonImmutable::instance($date)->locale('en')->translatedFormat('l j F'),
        };
    }

    /**
     * The day with its year, for the summary card: "Thursday 5 November 2026", "الخميس 5 تشرين الثاني 2026".
     */
    public static function dayWithYear(CarbonInterface $date, ?string $locale = null): string
    {
        return self::day($date, $locale).' '.$date->format('Y');
    }

    /**
     * The calendar heading: "November 2026", "تشرين الثاني 2026", "novembre 2026".
     */
    public static function monthYear(CarbonInterface $date, ?string $locale = null): string
    {
        return match ($language = self::language($locale)) {
            'ar' => LevantineArabicDate::monthYear($date),
            default => CarbonImmutable::instance($date)->locale($language)->translatedFormat('F Y'),
        };
    }

    /**
     * The short form for a line that also says the time: "Wed 4 Nov" in English, "mer. 4 nov." in French.
     * Levantine month names have no short form, so Arabic reads the same as day().
     */
    public static function shortDay(CarbonInterface $date, ?string $locale = null): string
    {
        return match ($language = self::language($locale)) {
            'ar' => self::day($date, 'ar'),
            default => CarbonImmutable::instance($date)->locale($language)->translatedFormat('D j M'),
        };
    }

    /**
     * A day on the therapist's request sheet and lists, in the panel language: "Wed, Nov 4",
     * "mer. 4 nov.", or the Arabic day().
     */
    public static function sheetDay(CarbonInterface $date, ?string $locale = null): string
    {
        return match ($language = self::language($locale)) {
            'en' => $date->format('D, M j'),
            default => self::shortDay($date, $language),
        };
    }

    /**
     * A day inside a WhatsApp or notification line: "Wed, Nov 4", "mer. 4 nov.", or the Levantine date.
     */
    public static function messageDay(CarbonInterface $date, ?string $locale = null): string
    {
        return match ($language = self::language($locale)) {
            'ar' => LevantineArabicDate::date($date),
            'fr' => self::shortDay($date, 'fr'),
            default => $date->format('D, M j'),
        };
    }

    /**
     * @param  string  $time  H:i, practice local
     */
    public static function time(string $time, ?string $locale = null): string
    {
        return self::clock(CarbonImmutable::createFromFormat('H:i', substr($time, 0, 5)), $locale);
    }

    /** A wall-clock time: "2:30 PM", "2:30 مساءً", "14:30". */
    public static function clock(CarbonInterface $at, ?string $locale = null): string
    {
        return match (self::language($locale)) {
            'ar' => LevantineArabicDate::time($at),
            'fr' => $at->format('H:i'),
            default => $at->format('g:i A'),
        };
    }

    private static function language(?string $locale): string
    {
        return BookingMessageText::normalizeLocale($locale ?? app()->getLocale());
    }
}
