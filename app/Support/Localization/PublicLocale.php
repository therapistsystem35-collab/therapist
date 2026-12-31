<?php

declare(strict_types=1);

namespace App\Support\Localization;

use Illuminate\Http\Request;

final class PublicLocale
{
    public const COOKIE_NAME = 'tl_locale';

    public const DEFAULT = 'en';

    /**
     * Every locale with a lang/ folder. Code that needs the locales a visitor may pick
     * reads supported(), which leaves out French while `locales.french_enabled` is off.
     *
     * @var list<string>
     */
    public const ALL = ['en', 'ar', 'fr'];

    /** @var list<string> */
    public const RTL = ['ar'];

    /**
     * The locales a visitor or physio may use now.
     *
     * @return list<string>
     */
    public static function supported(): array
    {
        return (bool) config('locales.french_enabled')
            ? self::ALL
            : array_values(array_diff(self::ALL, ['fr']));
    }

    /**
     * The route `where` pattern for the `{locale}` segment: every shipped locale ("en|ar|fr"). Routes are
     * registered (and cached) before config can change, so the French flag is checked per request by
     * SetPublicLocale, which answers 404 for a locale supported() leaves out.
     */
    public static function routePattern(): string
    {
        return implode('|', self::ALL);
    }

    public static function isSupported(string $locale): bool
    {
        return in_array($locale, self::supported(), true);
    }

    public static function isRtl(string $locale): bool
    {
        return in_array($locale, self::RTL, true);
    }

    /** `rtl` for Arabic, `ltr` for the rest. */
    public static function direction(string $locale): string
    {
        return self::isRtl($locale) ? 'rtl' : 'ltr';
    }

    /**
     * A supported locale, or the default. Accepts region tags ("ar_LB", "fr-FR") by their
     * first two letters.
     */
    public static function normalize(?string $locale): string
    {
        if ($locale === null) {
            return self::DEFAULT;
        }

        if (self::isSupported($locale)) {
            return $locale;
        }

        $language = strtolower(substr($locale, 0, 2));

        return strlen($locale) > 2 && preg_match('/^[a-z]{2}[-_]/i', $locale) === 1 && self::isSupported($language)
            ? $language
            : self::DEFAULT;
    }

    public static function fromCookie(?Request $request = null): string
    {
        $request ??= request();

        if ($request === null) {
            return self::DEFAULT;
        }

        $cookie = $request->cookie(self::COOKIE_NAME);

        return self::normalize(is_string($cookie) ? $cookie : null);
    }

    /** @return array<string, mixed> */
    public static function cookieAttributes(string $locale): array
    {
        return [
            'name' => self::COOKIE_NAME,
            'value' => self::normalize($locale),
            'minutes' => 525_600,
            'path' => '/',
            'domain' => null,
            'secure' => app()->isProduction(),
            'httpOnly' => false,
            'raw' => false,
            'sameSite' => 'Lax',
        ];
    }
}
