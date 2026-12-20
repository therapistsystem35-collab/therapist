<?php

declare(strict_types=1);

namespace App\Domains\Patients\Support;

use App\Domains\Patients\Enums\NationalityPreset;
use Closure;

final class NationalityHelper
{
    public const DEFAULT_ISO = 'LB';

    public const DEFAULT_NATIONALITY = 'Lebanese';

    /**
     * @return list<array{iso: string, name: string, label: string, flag: string, pinned: bool}>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::countries() as $iso => $country) {
            $name = (string) $country['nationality'];

            $options[] = [
                'iso' => $iso,
                'name' => $name,
                'label' => $name,
                'flag' => PhoneCountryHelper::flagImageUrl($iso),
                'pinned' => $iso === self::DEFAULT_ISO,
            ];
        }

        usort($options, static function (array $a, array $b): int {
            if ($a['pinned'] !== $b['pinned']) {
                return $a['pinned'] ? -1 : 1;
            }

            return strcasecmp($a['name'], $b['name']);
        });

        return $options;
    }

    public static function default(): string
    {
        return self::DEFAULT_NATIONALITY;
    }

    /**
     * Resolve ISO2 for a stored nationality label (first match wins when shared).
     */
    public static function isoFor(?string $value): string
    {
        $normalized = self::normalizeForStorage($value);

        if ($normalized === null) {
            return '';
        }

        foreach (self::countries() as $iso => $country) {
            if ((string) $country['nationality'] === $normalized) {
                return $iso;
            }
        }

        return '';
    }

    public static function normalizeForStorage(?string $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        if ($trimmed === '') {
            return null;
        }

        foreach (NationalityPreset::cases() as $preset) {
            if ($preset->value === $trimmed || strcasecmp($preset->label(), $trimmed) === 0) {
                return $preset->label();
            }
        }

        foreach (self::countries() as $country) {
            $nationality = (string) $country['nationality'];

            if (strcasecmp($nationality, $trimmed) === 0) {
                return $nationality;
            }
        }

        return $trimmed;
    }

    public static function displayFor(?string $value): ?string
    {
        return self::normalizeForStorage($value);
    }

    public static function isValid(?string $value): bool
    {
        $normalized = self::normalizeForStorage($value);

        if ($normalized === null) {
            return true;
        }

        foreach (self::countries() as $country) {
            if ((string) $country['nationality'] === $normalized) {
                return true;
            }
        }

        return false;
    }

    public static function validationRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (! self::isValid(is_string($value) ? $value : null)) {
                $fail(__('account.validation.nationality_invalid'));
            }
        };
    }

    /**
     * @return array<string, array{nationality: string}>
     */
    public static function countries(): array
    {
        return (array) config('nationalities', []);
    }
}
