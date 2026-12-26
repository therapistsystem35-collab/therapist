<?php

declare(strict_types=1);

use App\Core\Render\Interface\IRenderer;

/*
| /{locale}/about is a React page (SitePage, Track B). This run uses FakeRenderer, so it checks
| what Laravel sends the renderer; the copy and markup are checked against real HTML in
| tests/Feature/Site/MarketingPagesRenderTest.php (renderer group).
*/

it('renders the About page with About as the current destination', function (): void {
    $this->get('/en/about')->assertOk()->assertSee('data-portal="site"', false);

    app(IRenderer::class)->assertRendered('marketing.about', fn (array $props): bool => $props['chrome']['current'] === 'about'
        && $props['chrome']['links']['about'] === url('/en/about')
        && $props['chrome']['links']['contact'] === url('/en/contact')
        && $props['chrome']['links']['home'] === url('/en/home'));
});

it('sends the About head facts for the requested locale', function (): void {
    $this->get('/ar/about')->assertOk()->assertSee('dir="rtl"', false);

    app(IRenderer::class)->assertRendered('marketing.about', fn (array $props): bool => $props['seo']['canonical'] === url('/ar/about')
        && $props['seo']['alternates'] === ['en' => url('/en/about'), 'ar' => url('/ar/about'), 'x-default' => url('/en/about')]
        && $props['seo']['image']['url'] === asset('Images/homepage.webp'));
});
