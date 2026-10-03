<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Support;

/**
 * Single source of truth for clinic-card headings and forbidden Say cards.
 */
final class ClinicCardSchema
{
    public const EN = [
        'Do now',
        'Picture',
        'Plan',
        'Gaps',
        'Call',
    ];

    public const AR = [
        'افعل الآن',
        'الصورة',
        'الخطة',
        'النواقص',
        'القرار',
    ];

    public const FORBIDDEN = [
        'Say',
        'قل للمريض',
    ];

    /**
     * Slot key → display heading (recovery / assembly order).
     *
     * @return array<string, string>
     */
    public static function slotHeadings(): array
    {
        return [
            'en_do_now' => self::EN[0],
            'en_picture' => self::EN[1],
            'en_plan' => self::EN[2],
            'en_gaps' => self::EN[3],
            'en_call' => self::EN[4],
            'ar_do_now' => self::AR[0],
            'ar_picture' => self::AR[1],
            'ar_plan' => self::AR[2],
            'ar_gaps' => self::AR[3],
            'ar_call' => self::AR[4],
        ];
    }

    /**
     * First-line prefixes (longest first within a locale) → slot.
     *
     * @return array<string, string>
     */
    public static function recoveryPrefixes(): array
    {
        return [
            'do now' => 'en_do_now',
            'picture' => 'en_picture',
            'plan' => 'en_plan',
            'gaps' => 'en_gaps',
            'call' => 'en_call',
            'افعل الآن' => 'ar_do_now',
            'الصورة' => 'ar_picture',
            'الخطة' => 'ar_plan',
            'النواقص' => 'ar_gaps',
            'القرار' => 'ar_call',
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function recoveryKeywords(): array
    {
        return [
            'en_do_now' => ['safety', 'today', 'do now', 'red-flag', 'red flag'],
            'en_picture' => ['picture', 'working idea', 'overload', 'hypothesis'],
            'en_plan' => ['plan', 'keep:', 'hep', 'exercise'],
            'en_gaps' => ['gaps', 'missing', 'not recorded', 'unknown'],
            'en_call' => ['call', 'decision', 'confidence', 'proposal'],
            'ar_do_now' => ['افعل الآن', 'الأمان', 'اليوم'],
            'ar_picture' => ['الصورة', 'فرضية'],
            'ar_plan' => ['الخطة', 'أبق'],
            'ar_gaps' => ['النواقص', 'غير مسج'],
            'ar_call' => ['القرار', 'الثقة', 'اقتراح'],
        ];
    }

    public static function isForbiddenHeading(string $heading): bool
    {
        $normalized = mb_strtolower(trim($heading));

        foreach (self::FORBIDDEN as $forbidden) {
            if ($normalized === mb_strtolower($forbidden)) {
                return true;
            }
        }

        return false;
    }

    public static function isNoiseHeading(string $line): bool
    {
        $normalized = mb_strtolower(trim($line));

        if (self::isForbiddenHeading($normalized)) {
            return true;
        }

        if (in_array($normalized, ['en', 'ar', 'english', 'arabic', 'العربية', 'case brief', 'brief'], true)) {
            return true;
        }

        return str_starts_with($normalized, 'say ')
            || str_starts_with(trim($line), 'قل للمريض');
    }
}
