<?php

declare(strict_types=1);

use App\Core\Render\Interface\IRenderer;

/*
| /{locale}/policies is a React page (SitePage, Track B). This run uses FakeRenderer, so it checks
| what Laravel sends the renderer; the copy and markup are checked against real HTML in
| tests/Feature/Site/MarketingPagesRenderTest.php (renderer group).
*/

it('renders the Policies page with the contact facts it links to', function (): void {
    $this->get('/en/policies')->assertOk()->assertSee('data-portal="site"', false);

    app(IRenderer::class)->assertRendered('marketing.policies', fn (array $props): bool => $props['chrome']['current'] === 'policies'
        && $props['chrome']['contact']['email'] === config('contact.to_email')
        && $props['chrome']['links']['contact'] === url('/en/contact')
        && $props['seo']['canonical'] === url('/en/policies'));
});
