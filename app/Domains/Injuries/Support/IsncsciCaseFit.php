<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Support;

use App\Domains\Injuries\Models\Injury;

/**
 * Whether a case reads as a spinal cord injury, the only condition the ISNCSCI exam is for. The case form's title
 * ("Spinal Cord Injury Rehabilitation") and cause ("Spinal cord injury") choices match, as does free text in the
 * type, diagnosis and referral diagnosis that names the injury or its paralysis (English or Arabic). Anything else
 * (stroke, Parkinson's, MS, a sprain…) does not: the tab then warns before it is used, and never blocks it.
 */
final class IsncsciCaseFit
{
    private const PATTERN = '/spinal[\s-]*cord|\bSCI\b|\bASIA\b|tetrapleg|quadripleg|parapleg|tetrapar|parapar|الحبل الشوكي|النخاع الشوكي|شلل رباعي|شلل نصفي سفلي|شلل سفلي/iu';

    public static function fits(Injury $case): bool
    {
        foreach (self::texts($case) as $text) {
            if (self::matches($text)) {
                return true;
            }
        }

        return false;
    }

    public static function matches(?string $text): bool
    {
        return $text !== null && $text !== '' && preg_match(self::PATTERN, $text) === 1;
    }

    /** @return list<string|null> */
    private static function texts(Injury $case): array
    {
        return [
            self::string($case->getAttribute('title')),
            self::string($case->getAttribute('cause')),
            self::string($case->getAttribute('injury_type')),
            self::string($case->getAttribute('diagnose')),
            self::string($case->getAttribute('referral_diagnosis')),
        ];
    }

    private static function string(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
