<?php

declare(strict_types=1);

namespace App\Http\Resources\Site\Marketing;

use App\Support\Localization\PublicLocale;

/**
 * The `seo` props of a marketing page: the URLs and config values the page head
 * needs (canonical, hreflang, Open Graph image, Organization JSON-LD, site verification,
 * font preloads). The copy (titles, descriptions, FAQ) is read with t() on the React side.
 */
final class MarketingSeo
{
    /**
     * @param  'home'|'about'|'policies'|'contact'  $page
     * @return array<string, mixed>
     */
    public static function for(string $locale, string $page): array
    {
        $socialLinks = config('services.theralink.social_links', []);

        return [
            'themeColor' => $page === 'home' ? '#FAFBFD' : '#0A1F2E',
            'canonical' => url("/{$locale}/{$page}"),
            'alternates' => [
                ...array_combine(PublicLocale::supported(), array_map(static fn (string $code): string => url("/{$code}/{$page}"), PublicLocale::supported())),
                'x-default' => url("/en/{$page}"),
            ],
            'image' => ['url' => asset('Images/homepage.webp'), 'width' => 1672, 'height' => 941],
            'siteName' => (string) config('app.name', 'TheraLink'),
            'siteUrl' => rtrim((string) config('app.url'), '/'),
            'logoUrl' => asset('Images/Logo-dashboards.webp'),
            'sameAs' => is_array($socialLinks) ? array_values(array_map('strval', $socialLinks)) : [],
            'verification' => [
                'google' => filled(config('services.google.site_verification')) ? (string) config('services.google.site_verification') : null,
                'bing' => filled(config('services.bing.site_verification')) ? (string) config('services.bing.site_verification') : null,
            ],
            'icons' => self::icons(),
            'preloadImages' => $page === 'home'
                ? [
                    ['href' => asset('Images/home-clinic.webp'), 'type' => 'image/webp'],
                    ['href' => asset('Images/spin-images/patient records.webp'), 'type' => 'image/webp'],
                ]
                : [],
            'fonts' => [
                asset('fonts/manrope/manrope-latin-wght-normal.woff2'),
                asset('fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-wght-normal.woff2'),
            ],
        ];
    }

    /**
     * The favicon links, absolute like production's partials/favicon.blade.php; `?v=` is the favicon's mtime.
     *
     * @return list<array{rel: string, href: string, type?: string, sizes?: string}>
     */
    public static function icons(): array
    {
        $file = public_path('favicon.ico');
        $version = is_file($file) ? '?v='.filemtime($file) : '';

        return [
            ['rel' => 'icon', 'type' => 'image/x-icon', 'href' => asset('favicon.ico').$version, 'sizes' => 'any'],
            ['rel' => 'icon', 'type' => 'image/png', 'href' => asset('favicon-32x32.png').$version, 'sizes' => '32x32'],
            ['rel' => 'icon', 'type' => 'image/png', 'href' => asset('favicon-192x192.png').$version, 'sizes' => '192x192'],
            ['rel' => 'apple-touch-icon', 'href' => asset('apple-touch-icon.png').$version],
        ];
    }
}
