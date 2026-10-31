<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Support;

use Carbon\CarbonInterface;

/**
 * Arabic date and time for patient WhatsApp messages, Levantine style with Western digits:
 * "5 تشرين الثاني 2026" and "2:30 مساءً". Carbon's "ar" month names are the Egyptian and Gulf
 * forms (نوفمبر), which Lebanese patients do not use, so the months come from this map.
 */
final class LevantineArabicDate
{
    private const array MONTHS = [
        1 => 'كانون الثاني',
        2 => 'شباط',
        3 => 'آذار',
        4 => 'نيسان',
        5 => 'أيار',
        6 => 'حزيران',
        7 => 'تموز',
        8 => 'آب',
        9 => 'أيلول',
        10 => 'تشرين الأول',
        11 => 'تشرين الثاني',
        12 => 'كانون الأول',
    ];

    public const string AM = 'صباحاً';

    public const string PM = 'مساءً';

    public static function date(CarbonInterface $date): string
    {
        return self::dayMonth($date).' '.$date->format('Y');
    }

    /**
     * The day and month without the year, "5 تشرين الثاني", for a date the reader knows is close.
     */
    public static function dayMonth(CarbonInterface $date): string
    {
        return $date->format('j').' '.self::MONTHS[(int) $date->format('n')];
    }

    /**
     * The month and year, "تشرين الثاني 2026", for a calendar heading.
     */
    public static function monthYear(CarbonInterface $date): string
    {
        return self::MONTHS[(int) $date->format('n')].' '.$date->format('Y');
    }

    public static function time(CarbonInterface $time): string
    {
        return $time->format('g:i').' '.($time->format('A') === 'AM' ? self::AM : self::PM);
    }
}
