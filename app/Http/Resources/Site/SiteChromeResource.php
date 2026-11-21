<?php

declare(strict_types=1);

namespace App\Http\Resources\Site;

use App\Support\Localization\PublicLocale;
use Illuminate\Http\Request;

/**
 * The `chrome` props every site page passes to SiteLayout (resources/js/site/components/types.ts
 * SiteChrome): nav and footer links, the current page in each locale, the footer contact facts and
 * the favicon version, plus the site name and the Organization facts the head needs.
 *
 * Every site page uses it: the blog and error pages pass their locale URLs, the marketing pages
 * take them from the request (forRequest).
 */
final class SiteChromeResource
{
    /** Named marketing routes whose URL keeps its parameters and query when the locale switches. */
    private const array LOCALIZED_ROUTES = ['public.home', 'about', 'policies', 'contact.show'];

    /**
     * Production parity, on purpose and removable by emptying this map: production builds these two switch URLs from
     * the route's Route::view defaults, so its links read /ar/about?view=public.about&status=200. Crawlers read those
     * links and the canonical tag covers the duplicate URLs, so the branch copies them.
     */
    private const array ROUTE_VIEW_DEFAULTS = [
        'about' => '?view=public.about&status=200',
        'policies' => '?view=public.policies&status=200',
    ];

    /**
     * The chrome of the page the request is on: its locale URLs keep the route parameters and the
     * query string; any other route switches to the home page.
     *
     * @param  'home'|'about'|'blog'|'policies'|'contact'|null  $current
     * @return array<string, mixed>
     */
    public static function forRequest(Request $request, string $locale, ?string $current): array
    {
        $route = $request->route();
        $name = $route?->getName();
        $query = $request->getQueryString();
        $urls = [];

        foreach (PublicLocale::SUPPORTED as $code) {
            $url = $name !== null && in_array($name, self::LOCALIZED_ROUTES, true)
                ? route($name, [...$route->parameters(), 'locale' => $code])
                : route('public.home', ['locale' => $code]);

            // Production appends the incoming query with a second '?' when the view defaults are already there.
            $url .= self::ROUTE_VIEW_DEFAULTS[$name] ?? '';
            $urls[$code] = $query ? $url.'?'.$query : $url;
        }

        return self::for($locale, $current, ['en' => $urls['en'], 'ar' => $urls['ar']]);
    }

    /**
     * @param  'home'|'about'|'blog'|'policies'|'contact'|null  $current
     * @param  array{en: string, ar: string}  $locales  The current page's URL in each locale
     * @return array{
     *     links: array{home: string, about: string, blog: string|null, policies: string, contact: string, signIn: string, locales: array{en: string, ar: string}},
     *     contact: array{phoneE164: string, phoneDisplay: string, email: string, instagramUrl: string},
     *     current: string|null,
     *     assetVersion: string,
     *     siteName: string,
     *     organization: array{name: string, url: string, logo: string, sameAs: list<string>}
     * }
     */
    public static function for(string $locale, ?string $current, array $locales): array
    {
        $favicon = public_path('favicon.ico');
        $socialLinks = config('services.theralink.social_links', []);

        return [
            'links' => [
                'home' => route('public.home', ['locale' => $locale]),
                'about' => route('about', ['locale' => $locale]),
                'blog' => self::blogVisible($locale) ? route('blog.index', ['locale' => $locale]) : null,
                'policies' => route('policies', ['locale' => $locale]),
                'contact' => route('contact.show', ['locale' => $locale]),
                'signIn' => url('/login'),
                'locales' => ['en' => $locales['en'], 'ar' => $locales['ar']],
            ],
            'contact' => [
                'phoneE164' => (string) config('contact.phone_e164'),
                'phoneDisplay' => (string) config('contact.phone_display'),
                'email' => (string) config('contact.to_email'),
                'instagramUrl' => (string) config('contact.instagram_url'),
            ],
            'current' => $current,
            'assetVersion' => is_file($favicon) ? (string) filemtime($favicon) : '',
            'siteName' => (string) config('app.name', 'TheraLink'),
            'organization' => [
                'name' => (string) __('site.seo.organization_name', [], $locale),
                'url' => rtrim((string) config('app.url'), '/'),
                'logo' => asset('Images/Logo-dashboards.webp'),
                'sameAs' => is_array($socialLinks) ? array_values(array_map('strval', $socialLinks)) : [],
            ],
        ];
    }

    /** The blog link is hidden in Arabic while the Arabic blog is off (blog.arabic_enabled). */
    public static function blogVisible(string $locale): bool
    {
        return $locale !== 'ar' || (bool) config('blog.arabic_enabled');
    }
}
