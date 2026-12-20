<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Enums;

/** Severity of a case and of a pain map point. */
enum CaseSeverity: string
{
    case Mild = 'mild';
    case Moderate = 'moderate';
    case Severe = 'severe';

    /** Older rows may differ in case or carry spaces ("Severe", " mild "). */
    public static function tryFromLoose(?string $value): ?self
    {
        return self::tryFrom(strtolower(trim((string) $value)));
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $severity): string => $severity->value, self::cases());
    }

    public function label(): string
    {
        return match ($this) {
            self::Mild => 'Mild',
            self::Moderate => 'Moderate',
            self::Severe => 'Severe',
        };
    }
}
