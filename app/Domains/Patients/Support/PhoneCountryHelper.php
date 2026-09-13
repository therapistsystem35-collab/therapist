<?php

declare(strict_types=1);

namespace App\Domains\Patients\Support;

use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Users\Support\PhoneNumberRules;

final class PhoneCountryHelper
{
    public const DEFAULT_ISO = 'LB';

    /**
     * @return list<array{iso: string, name: string, dial: string, label: string, example: string, flag: string}>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::countries() as $iso => $country) {
            $dial = (string) $country['dial'];
            $name = (string) $country['name'];

            $options[] = [
                'iso' => $iso,
                'name' => $name,
                'dial' => $dial,
                'label' => $name.' +'.$dial,
                'example' => '+'.$dial.' 12 345 678',
                'flag' => self::flagImageUrl($iso),
            ];
        }

        return $options;
    }

    /**
     * @return array{iso: string, dial: string, local: string, e164: string}
     */
    public static function split(?string $e164): array
    {
        $clean = preg_replace('/[^\d+]/', '', (string) ($e164 ?? '')) ?? '';

        if ($clean === '' || $clean === '+') {
            return self::defaultSplit();
        }

        if (! str_starts_with($clean, '+')) {
            return self::splitLocalLebanon($clean);
        }

        $digits = substr($clean, 1);

        if ($digits === '') {
            return self::defaultSplit();
        }

        $dialToIso = self::dialDefaults();
        $dials = array_map(static fn (mixed $dial): string => (string) $dial, array_keys($dialToIso));
        usort($dials, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        foreach ($dials as $dial) {
            if (! str_starts_with($digits, $dial)) {
                continue;
            }

            $iso = $dialToIso[$dial] ?? $dialToIso[(int) $dial] ?? null;

            if (! is_string($iso) || $iso === '') {
                continue;
            }

            $local = substr($digits, strlen($dial));

            if ($iso === self::DEFAULT_ISO) {
                $local = self::displayLocalForLebanon($local);
            }

            return [
                'iso' => $iso,
                'dial' => $dial,
                'local' => $local,
                'e164' => $clean,
            ];
        }

        return self::defaultSplit();
    }

    /**
     * Local-only stored values (no + prefix) — 7-digit NSN is padded via
     * {@see PhoneE164Normalizer}, same as save. Already-8-digit locals stay put.
     *
     * @return array{iso: string, dial: string, local: string, e164: string}
     */
    private static function splitLocalLebanon(string $raw): array
    {
        $normalized = app(PhoneE164Normalizer::class)->format($raw) ?? $raw;

        if (str_starts_with($normalized, '+')) {
            return self::split($normalized);
        }

        if (preg_match('/^\d{7,8}$/', $normalized) !== 1) {
            return self::defaultSplit();
        }

        $country = self::countries()[self::DEFAULT_ISO] ?? ['dial' => '961'];

        return [
            'iso' => self::DEFAULT_ISO,
            'dial' => (string) $country['dial'],
            'local' => $normalized,
            'e164' => $normalized,
        ];
    }

    /**
     * Local digits shown next to +961. 7-digit-not-3 goes through the shared
     * normalizer (1844622 → 01844622). 03 landlines keep a display trunk 0.
     */
    private static function displayLocalForLebanon(string $local): string
    {
        $normalized = app(PhoneE164Normalizer::class)->format('+'.PhoneNumberRules::LEBANON_DIAL.$local);

        if (is_string($normalized) && preg_match('/^\d{8}$/', $normalized) === 1) {
            return $normalized;
        }

        if (strlen($local) === 7 && ! str_starts_with($local, '0')) {
            return '0'.$local;
        }

        return $local;
    }

    /**
     * Deliberate exception to the self-hosted-assets convention: flag PNGs are
     * loaded from flagcdn.com (cosmetic only). Phone/nationality inputs stay
     * fully usable without them; the UI has a non-blocking img error fallback.
     * Do not "fix" this back to local vendoring without revisiting that decision.
     */
    public static function flagImageUrl(string $iso): string
    {
        return 'https://flagcdn.com/24x18/'.strtolower($iso).'.png';
    }

    /**
     * @return array<string, array{name: string, dial: string}>
     */
    public static function countries(): array
    {
        return (array) config('phone_countries', []);
    }

    /**
     * @return array{iso: string, dial: string, local: string, e164: string}
     */
    private static function defaultSplit(): array
    {
        $country = self::countries()[self::DEFAULT_ISO] ?? ['dial' => '961'];

        return [
            'iso' => self::DEFAULT_ISO,
            'dial' => (string) $country['dial'],
            'local' => '',
            'e164' => '',
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function dialDefaults(): array
    {
        $defaults = [];

        foreach (self::countries() as $iso => $country) {
            $dial = (string) $country['dial'];
            $defaults[$dial] ??= $iso;
        }

        // Shared country calling codes are approximated at country level here.
        // This intentionally does not attempt NANP/+1 or other area-code-level
        // disambiguation; the picker can correct the country after split().
        $defaults['1'] = 'US';
        $defaults['7'] = 'RU';
        $defaults['44'] = 'GB';

        return $defaults;
    }
}
