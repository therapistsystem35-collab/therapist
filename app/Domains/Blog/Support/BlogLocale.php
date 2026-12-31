<?php

declare(strict_types=1);

namespace App\Domains\Blog\Support;

use App\Support\Localization\PublicLocale;

/**
 * The languages of the blog.
 *
 * - Written in: every post may carry English, Arabic and French text (CONTENT); the admin edits all three.
 * - Published in: English always, Arabic while `blog.arabic_enabled` is on, French while French is a supported
 *   public locale (`locales.french_enabled`). A blog URL in a locale without a blog redirects to English
 *   (RedirectArabicBlog) and the nav hides its blog link.
 * - Read in: a post shows the reader's language when it has that text, else the first language it has in
 *   fallbackOrder() (English, then Arabic, then French).
 */
final class BlogLocale
{
    /** @var list<string> */
    public const array CONTENT = ['en', 'ar', 'fr'];

    public static function isEnabled(string $locale): bool
    {
        return match ($locale) {
            'en' => true,
            'ar' => (bool) config('blog.arabic_enabled'),
            'fr' => PublicLocale::isSupported('fr'),
            default => false,
        };
    }

    /** @return list<string> */
    public static function enabled(): array
    {
        return array_values(array_filter(PublicLocale::supported(), self::isEnabled(...)));
    }

    public static function isContent(string $locale): bool
    {
        return in_array($locale, self::CONTENT, true);
    }

    /**
     * The languages to read a post in, best first: the wanted one, then English, Arabic and French.
     *
     * @return list<string>
     */
    public static function fallbackOrder(string $locale): array
    {
        return array_values(array_unique([$locale, ...self::CONTENT]));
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
