<?php

declare(strict_types=1);

namespace App\Http\Resources\Site\Marketing;

/**
 * The `seo` props of a marketing page: the URLs and config values of the head the Blade pages
 * printed (canonical, hreflang, Open Graph image, Organization JSON-LD, site verification,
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
                'en' => url("/en/{$page}"),
                'ar' => url("/ar/{$page}"),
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
            'fonts' => [
                asset('fonts/manrope/manrope-latin-wght-normal.woff2'),
                asset('fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-arabic-400-normal.woff2'),
            ],
        ];
    }
}
