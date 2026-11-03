<?php

declare(strict_types=1);

namespace App\Http\Resources\Blog;

/**
 * The `head` props of a blog page: what layouts/blog and components/blog-seo-head printed
 * (title, description, robots, canonical, hreflang, Open Graph, Twitter, theme color, site
 * verification, the RSS link and the font preloads).
 */
final class BlogHead
{
    /**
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
    ): array {
        $fonts = [asset('fonts/manrope/manrope-latin-wght-normal.woff2')];
        if ($locale === 'ar') {
            $fonts[] = asset('fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-wght-normal.woff2');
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
            'fonts' => $fonts,
        ];
    }
}
