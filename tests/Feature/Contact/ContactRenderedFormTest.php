<?php

declare(strict_types=1);

use App\Core\Render\Interface\IRenderer;
use App\Core\Render\Services\HttpRenderer;
use App\Domains\Patients\Support\PhoneCountryHelper;

/*
| The contact page through the real renderer: the HTML a no-JS visitor posts from. Run with
|   php artisan test --group=renderer
*/

beforeEach(function (): void {
    if ((string) config('renderer.token') === '') {
        $this->markTestSkipped('RENDERER_TOKEN is not set: no renderer to test against.');
    }

    config(['renderer.fake' => false]);
    app()->forgetInstance(IRenderer::class);
});

it('renders the form with the session CSRF token, the one-time token, the honeypot and every phone country', function (): void {
    expect(app(IRenderer::class))->toBeInstanceOf(HttpRenderer::class);

    $html = (string) $this->get(route('contact.show', ['locale' => 'en']))->assertOk()->getContent();
    $csrf = session()->token();

    expect($html)->toMatch('#<input[^>]*type="hidden"[^>]*name="_token"[^>]*value="'.preg_quote($csrf, '#').'"#')
        ->and($html)->toMatch('#<input[^>]*type="hidden"[^>]*name="_contact_token"[^>]*value="[^"]+"#')
        ->and($html)->toMatch('#<input[^>]*name="website"#')
        ->and($html)->toMatch('#<form[^>]*class="tl-contact-form"[^>]*method="post"#')
        ->and(preg_match_all('/data-static-flag-option(?!s)/', $html))->toBe(count(PhoneCountryHelper::options()))
        ->and($html)->not->toContain('placeholder="Your full name"');
})->group('renderer');
