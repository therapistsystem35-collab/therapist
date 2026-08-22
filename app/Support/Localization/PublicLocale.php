<?php

declare(strict_types=1);

namespace App\Support\Localization;

use Illuminate\Http\Request;

final class PublicLocale
{
    public const COOKIE_NAME = 'tl_locale';

    public const DEFAULT = 'en';

    /** @var list<string> */
    public const SUPPORTED = ['en', 'ar'];

    public static function isSupported(string $locale): bool
    {
        return in_array($locale, self::SUPPORTED, true);
    }

    public static function normalize(?string $locale): string
    {
        if ($locale !== null && self::isSupported($locale)) {
            return $locale;
        }

        return self::DEFAULT;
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
