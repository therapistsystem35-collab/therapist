<?php

declare(strict_types=1);

namespace App\Http\Resources\Site;

/**
 * The `chrome` props every site page passes to SiteLayout (resources/js/site/components/types.ts
 * SiteChrome): nav and footer links, the current page in each locale, the footer contact facts and
 * the favicon version, plus the site name and the Organization facts the head needs.
 *
 * Shared by the site tracks of 8-react-only-frontend-plan.md (created in Track C): a track reuses it
 * and never edits it; a change is a request for phase Z.
 */
final class SiteChromeResource
{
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
