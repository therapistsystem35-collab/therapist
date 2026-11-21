<?php

declare(strict_types=1);

use App\Core\Render\Interface\IRenderer;
use Illuminate\Support\Facades\Cache;

beforeEach(function (): void {
    Cache::flush();
    config(['app.url' => 'https://theralink.test']);
});

/*
| The home page's structured data and FAQ are checked against real HTML in
| tests/Feature/Site/MarketingPagesRenderTest.php; here, the facts Laravel sends for them.
*/
it('sends the organization profiles and site url for the home structured data', function (): void {
    $this->get('/en/home')->assertOk();

    app(IRenderer::class)->assertRendered('marketing.home', fn (array $props): bool => $props['seo']['siteUrl'] === 'https://theralink.test'
        && in_array('https://www.instagram.com/theralink.lb', $props['seo']['sameAs'], true)
        && in_array('https://www.facebook.com/theralink.lb', $props['seo']['sameAs'], true));
});

it('keeps llms.txt on the production text', function (): void {
    $llms = $this->get('/llms.txt')->assertOk()->getContent();
    expect($llms)
        ->toContain('TheraLink is a physiotherapy practice management platform built in Lebanon.')
        ->not->toContain('## Entity facts')
        ->toContain('/en/home')
        ->toContain('/en/blog');
});

it('includes the blog index in the sitemap for english', function (): void {
    $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
    expect($sitemap)->toContain('https://theralink.test/en/blog');
});
