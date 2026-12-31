<?php

declare(strict_types=1);

namespace App\Domains\Blog\Support;

use App\Support\Localization\PublicLocale;

/**
 * The locales the public blog is published in. English always; Arabic while `blog.arabic_enabled`
 * is on; French never yet, as posts are written in English and Arabic only. A blog URL in a locale
 * without a blog redirects to English (RedirectArabicBlog) and the nav hides its blog link.
 */
final class BlogLocale
{
    public static function isEnabled(string $locale): bool
    {
        return match ($locale) {
            'en' => true,
            'ar' => (bool) config('blog.arabic_enabled'),
            default => false,
        };
    }

    /** @return list<string> */
    public static function enabled(): array
    {
        return array_values(array_filter(PublicLocale::supported(), self::isEnabled(...)));
    }

    /**
     * The page in every supported locale, for the language switcher: the current locale's own URL, a
     * blog locale's URL from $blogUrl, and the home page of a locale without a blog.
     *
     * @param  callable(string): string  $blogUrl
     * @return array<string, string>
     */
    public static function switchUrls(string $current, string $currentUrl, callable $blogUrl): array
    {
        $urls = [];
        foreach (PublicLocale::supported() as $locale) {
            $urls[$locale] = match (true) {
                $locale === $current => $currentUrl,
                self::isEnabled($locale) => $blogUrl($locale),
                default => route('public.home', ['locale' => $locale]),
            };
        }

        return $urls;
    }
}
