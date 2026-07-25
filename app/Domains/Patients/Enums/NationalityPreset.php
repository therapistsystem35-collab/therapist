<?php

declare(strict_types=1);

namespace App\Domains\Patients\Enums;

use App\Domains\Patients\Support\NationalityHelper;

enum NationalityPreset: string
{
    case Lebanese = 'L';
    case Syrian = 'Syr';
    case Palestinian = 'Pal';

    public function label(): string
    {
        return match ($this) {
            self::Lebanese => 'Lebanese',
            self::Syrian => 'Syrian',
            self::Palestinian => 'Palestinian',
        };
    }

    /**
     * Stored preset codes (excludes the form-only "Other" option).
     *
     * @return list<string>
     */
    public static function storedValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Values accepted by nationality select fields (presets + "Other").
     *
     * @return list<string>
     */
    public static function formSelectValues(): array
    {
        return [...self::storedValues(), 'Other'];
    }

    public static function displayFor(?string $stored): ?string
    {
        return NationalityHelper::displayFor($stored);
    }
}
