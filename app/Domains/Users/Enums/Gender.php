<?php

declare(strict_types=1);

namespace App\Domains\Users\Enums;

enum Gender: string
{
    case Male = 'male';
    case Female = 'female';

    /** Stored values may differ in case or carry spaces ("Male ", "FEMALE"). */
    public static function tryFromLoose(?string $value): ?self
    {
        return self::tryFrom(strtolower(trim((string) $value)));
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $gender): string => $gender->value, self::cases());
    }

    public function label(): string
    {
        return match ($this) {
            self::Male => 'Male',
            self::Female => 'Female',
        };
    }
}
