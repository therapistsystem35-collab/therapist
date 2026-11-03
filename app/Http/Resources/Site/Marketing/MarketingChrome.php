<?php

declare(strict_types=1);

namespace App\Http\Resources\Site\Marketing;

use App\Support\Localization\PublicLocale;
use Illuminate\Http\Request;

/**
 * The `chrome` props of a marketing page: every URL the S3 SiteLayout (nav, footer, locale menu)
 * links to, the footer contact facts, and the favicon version. Same links as the Blade
 * partials/public-nav and partials/public-footer built.
 */
final class MarketingChrome
{
    /** Named marketing routes whose URL keeps its parameters when the locale switches. */
    private const array LOCALIZED_ROUTES = ['public.home', 'about', 'policies', 'contact.show'];

    /**
     * @param  'home'|'about'|'policies'|'contact'  $current
     * @return array{links: array<string, mixed>, contact: array<string, string>, current: string, assetVersion: string}
     */
    public static function for(Request $request, string $locale, string $current): array
    {
        $favicon = public_path('favicon.ico');

        return [
            'links' => [
                'home' => route('public.home', ['locale' => $locale]),
                'about' => route('about', ['locale' => $locale]),
                'blog' => config('blog.arabic_enabled') || $locale !== 'ar' ? route('blog.index', ['locale' => $locale]) : null,
                'policies' => route('policies', ['locale' => $locale]),
                'contact' => route('contact.show', ['locale' => $locale]),
                'signIn' => url('/login'),
                'locales' => self::localeUrls($request),
            ],
            'contact' => [
                'phoneE164' => (string) config('contact.phone_e164'),
                'phoneDisplay' => (string) config('contact.phone_display'),
                'email' => (string) config('contact.to_email'),
                'instagramUrl' => (string) config('contact.instagram_url'),
            ],
            'current' => $current,
            'assetVersion' => is_file($favicon) ? (string) filemtime($favicon) : '',
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function localeUrls(Request $request): array
    {
        $route = $request->route();
        $name = $route?->getName();
        $query = $request->getQueryString();
        $urls = [];

        foreach (PublicLocale::SUPPORTED as $locale) {
            $url = $name !== null && in_array($name, self::LOCALIZED_ROUTES, true)
                ? route($name, [...$route->parameters(), 'locale' => $locale])
                : route('public.home', ['locale' => $locale]);

            $urls[$locale] = $query ? $url.'?'.$query : $url;
        }

        return $urls;
    }
}
