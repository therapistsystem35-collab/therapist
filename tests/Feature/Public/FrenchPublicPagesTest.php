<?php

declare(strict_types=1);

use App\Core\Render\Interface\IRenderer;
use App\Domains\Booking\Enums\BookingScreen;
use App\Domains\Booking\Presentation\BookingScreenData;
use App\Support\Localization\PublicLocale;
use Illuminate\Support\Facades\Cache;

/*
| French on the public pages (docs/[3] features/french-locale-plan.md, phase 4). French is behind
| locales.french_enabled: off, /fr URLs 404 and nothing links to them; on, the marketing pages,
| switchers, hreflang, sitemap and llms.txt carry it. The French blog lists every post, in French when it
| is written in French and in its own language otherwise (tests/Feature/Public/BlogFrenchTest.php).
*/

beforeEach(function (): void {
    Cache::flush();
});

describe('while French is off', function (): void {
    beforeEach(function (): void {
        config(['locales.french_enabled' => false]);
    });

    it('answers 404 on French pages', function (string $path): void {
        $this->get($path)->assertNotFound();
    })->with(['/fr/home', '/fr/about', '/fr/contact', '/fr/policies', '/fr/blog']);

    it('reads a French cookie as English', function (): void {
        $this->withCookie(PublicLocale::COOKIE_NAME, 'fr')->get('/about')->assertRedirect('/en/about');
    });

    it('keeps French out of the switcher, hreflang, sitemap and llms.txt', function (): void {
        $this->get('/en/about')->assertOk();

        app(IRenderer::class)->assertRendered('marketing.about', fn (array $props): bool => array_keys($props['chrome']['links']['locales']) === ['en', 'ar']
            && $props['seo']['alternates'] === ['en' => url('/en/about'), 'ar' => url('/ar/about'), 'x-default' => url('/en/about')]);

        expect($this->get('/sitemap.xml')->assertOk()->getContent())->not->toContain('/fr/')
            ->and($this->get('/llms.txt')->assertOk()->getContent())->not->toContain('/fr/');
    });
});

describe('while French is on', function (): void {
    beforeEach(function (): void {
        config(['locales.french_enabled' => true]);
    });

    it('serves the marketing pages in French, left to right, and remembers the choice', function (string $path): void {
        $this->get($path)
            ->assertOk()
            ->assertSee('lang="fr"', false)
            ->assertSee('dir="ltr"', false)
            ->assertCookie(PublicLocale::COOKIE_NAME, 'fr');
    })->with(['/fr/home', '/fr/about', '/fr/contact', '/fr/policies']);

    it('redirects a locale-less path to French for a French cookie', function (): void {
        $this->withCookie(PublicLocale::COOKIE_NAME, 'fr')->get('/contact')->assertRedirect('/fr/contact');
    });

    it('offers French in the switcher and hreflang of every marketing page', function (): void {
        $this->get('/ar/about')->assertOk();

        app(IRenderer::class)->assertRendered('marketing.about', fn (array $props): bool => $props['chrome']['links']['locales'] === [
            'en' => url('/en/about').'?view=public.about&status=200',
            'ar' => url('/ar/about').'?view=public.about&status=200',
            'fr' => url('/fr/about').'?view=public.about&status=200',
        ] && $props['seo']['alternates'] === [
            'en' => url('/en/about'),
            'ar' => url('/ar/about'),
            'fr' => url('/fr/about'),
            'x-default' => url('/en/about'),
        ]);
    });

    it('links the French blog from the French nav and serves it in French', function (): void {
        $this->get('/fr/home')->assertOk();
        app(IRenderer::class)->assertRendered('marketing.home', fn (array $props): bool => $props['chrome']['links']['blog'] === route('blog.index', ['locale' => 'fr']));

        $this->get('/fr/blog')->assertOk()->assertSee('lang="fr"', false);
        $this->get('/fr/blog/some-article')->assertNotFound();
    });

    it('sends the blog switcher to the French blog, with hreflang', function (): void {
        config(['blog.arabic_enabled' => false]);
        $this->get('/en/blog')->assertOk();

        app(IRenderer::class)->assertRendered('blog.index', fn (array $props): bool => $props['chrome']['links']['locales']['fr'] === route('blog.index', ['locale' => 'fr'])
            && $props['head']['alternates'] === ['en' => route('blog.index', ['locale' => 'en']), 'fr' => route('blog.index', ['locale' => 'fr']), 'x-default' => route('blog.index', ['locale' => 'en'])]);
    });

    it('lists the French marketing pages and the French blog in the sitemap with hreflang', function (): void {
        $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();

        expect($sitemap)->toContain('<loc>'.url('/fr/home').'</loc>')
            ->and($sitemap)->toContain('hreflang="fr" href="'.url('/fr/about').'"')
            ->and($sitemap)->toContain('<loc>'.url('/fr/blog').'</loc>');

        $llms = $this->get('/llms.txt')->assertOk()->getContent();
        expect($llms)->toContain(url('/fr/home'))->and($llms)->toContain(url('/fr/blog'));
    });

    it('offers French on the booking pages', function (): void {
        app()->setLocale('fr');

        $payload = BookingScreenData::payload(BookingScreen::Landing, []);

        expect($payload['locales'])->toBe(['en', 'ar', 'fr'])
            ->and($payload['locale'])->toBe('fr')
            ->and($payload['dir'])->toBe('ltr')
            ->and($payload['nav']['locale_fr'])->toBe('Français');
    });
});
