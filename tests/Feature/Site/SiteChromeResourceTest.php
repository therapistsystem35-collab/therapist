<?php

declare(strict_types=1);

use App\Http\Resources\Site\SiteChromeResource;

/*
| The shared site chrome props (Track C of 8-react-only-frontend-plan.md): the SiteLayout
| shape, the blog link switch for Arabic, and the Organization facts.
*/

beforeEach(function (): void {
    config([
        'app.url' => 'https://theralink.test',
        'app.name' => 'TheraLink',
        'contact.phone_e164' => '+96170123456',
        'contact.phone_display' => '+961 70 123 456',
        'contact.to_email' => 'info@theralink.cloud',
        'contact.instagram_url' => 'https://www.instagram.com/theralink.lb',
        'services.theralink.social_links' => ['https://www.instagram.com/theralink.lb'],
    ]);
});

it('builds the SiteLayout chrome for a page', function (): void {
    $chrome = SiteChromeResource::for('en', 'blog', ['en' => 'https://theralink.test/en/blog', 'ar' => 'https://theralink.test/ar/blog']);

    expect(array_keys($chrome))->toBe(['links', 'contact', 'current', 'assetVersion', 'siteName', 'organization'])
        ->and($chrome['links'])->toMatchArray([
            'home' => route('public.home', ['locale' => 'en']),
            'about' => route('about', ['locale' => 'en']),
            'blog' => route('blog.index', ['locale' => 'en']),
            'policies' => route('policies', ['locale' => 'en']),
            'contact' => route('contact.show', ['locale' => 'en']),
            'signIn' => url('/login'),
            'locales' => ['en' => 'https://theralink.test/en/blog', 'ar' => 'https://theralink.test/ar/blog'],
        ])
        ->and($chrome['contact'])->toBe([
            'phoneE164' => '+96170123456',
            'phoneDisplay' => '+961 70 123 456',
            'email' => 'info@theralink.cloud',
            'instagramUrl' => 'https://www.instagram.com/theralink.lb',
        ])
        ->and($chrome['current'])->toBe('blog')
        ->and($chrome['siteName'])->toBe('TheraLink')
        ->and($chrome['organization'])->toBe([
            'name' => __('site.seo.organization_name', [], 'en'),
            'url' => 'https://theralink.test',
            'logo' => asset('Images/Logo-dashboards.webp'),
            'sameAs' => ['https://www.instagram.com/theralink.lb'],
        ]);
});

it('hides the Arabic blog link while the Arabic blog is off', function (): void {
    $locales = ['en' => '/en/home', 'ar' => '/ar/home'];

    config(['blog.arabic_enabled' => false]);
    expect(SiteChromeResource::for('ar', null, $locales)['links']['blog'])->toBeNull()
        ->and(SiteChromeResource::for('en', null, $locales)['links']['blog'])->toBe(route('blog.index', ['locale' => 'en']));

    config(['blog.arabic_enabled' => true]);
    expect(SiteChromeResource::for('ar', null, $locales)['links']['blog'])->toBe(route('blog.index', ['locale' => 'ar']));
});
