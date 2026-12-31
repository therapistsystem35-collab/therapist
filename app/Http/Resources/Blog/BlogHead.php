<?php

declare(strict_types=1);

namespace App\Http\Resources\Blog;

use App\Http\Resources\Site\Marketing\MarketingSeo;

/**
 * The `head` props of a blog page: title, description, robots, canonical, hreflang, Open Graph,
 * Twitter, theme color, site verification, the favicon links, the RSS link and the font preloads.
 */
final class BlogHead
{
    /**
     * @param  ?string  $contentLocale  the article text's language when it differs from the page's (a fallback post)
     * @param  array<string, string>  $alternates
     * @param  array{url: string, width: int|null, height: int|null}|null  $image
     * @return array<string, mixed>
     */
    public static function make(
        string $locale,
        string $title,
        string $description,
        string $canonical,
        string $robots,
        array $alternates,
        string $type = 'website',
        ?array $image = null,
        ?string $contentLocale = null,
    ): array {
        $contentLocale ??= $locale;
        $fonts = [asset('fonts/manrope/manrope-latin-wght-normal.woff2')];
        if ($locale === 'ar' || $contentLocale === 'ar') {
            $fonts[] = asset('fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-wght-normal.woff2');
        }
        // The article body's Latin face (English and French text).
        if ($type === 'article' && $contentLocale !== 'ar') {
            $fonts[] = asset('fonts/literata/literata-latin-wght-normal.woff2');
        }

        return [
            'title' => $title,
            'description' => $description,
            'canonical' => $canonical,
            'robots' => $robots,
            'alternates' => $alternates,
            'type' => $type,
            'image' => $image,
            'themeColor' => '#FAFBFD',
            'verification' => [
                'google' => filled(config('services.google.site_verification')) ? (string) config('services.google.site_verification') : null,
                'bing' => filled(config('services.bing.site_verification')) ? (string) config('services.bing.site_verification') : null,
            ],
            'feed' => [
                'url' => route('blog.feed', ['locale' => $locale]),
                'title' => config('app.name', 'TheraLink').' Blog',
            ],
            'icons' => MarketingSeo::icons(),
            'fonts' => $fonts,
        ];
    }
}
