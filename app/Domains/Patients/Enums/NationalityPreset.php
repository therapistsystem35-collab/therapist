<?php

declare(strict_types=1);

namespace App\Domains\Patients\Enums;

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

    public static function isStoredPreset(?string $value): bool
    {
        $trimmed = trim((string) ($value ?? ''));

        if ($trimmed === '') {
            return false;
        }

        foreach (self::cases() as $preset) {
            if ($preset->value === $trimmed) {
                return true;
            }
        }

        return false;
    }

    public static function displayFor(?string $stored): ?string
    {
        $trimmed = trim((string) ($stored ?? ''));

        if ($trimmed === '') {
            return null;
        }

        foreach (self::cases() as $preset) {
            if ($preset->value === $trimmed) {
                return $preset->label();
            }
        }

        return $trimmed;
    }
}
