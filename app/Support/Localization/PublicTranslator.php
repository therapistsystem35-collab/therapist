<?php

declare(strict_types=1);

namespace App\Support\Localization;

final class PublicTranslator
{
    /**
     * @param  array<string, string|int|float>  $replace
     */
    public static function trans(string $key, array $replace = [], ?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        if ($locale === 'ar') {
            $replace = self::localizeNumericReplacements($replace);
        }

        return __($key, $replace, $locale);
    }

    /**
     * @param  array<string, string|int|float>  $replace
     * @return array<string, string|int|float>
     */
    private static function localizeNumericReplacements(array $replace): array
    {
        foreach ($replace as $placeholder => $value) {
            if (! is_numeric($value)) {
                continue;
            }

            $replace[$placeholder] = ArabicNumeralConverter::convert((string) $value);
        }

        return $replace;
    }
}
