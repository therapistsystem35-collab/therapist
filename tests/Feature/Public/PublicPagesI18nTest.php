<?php

declare(strict_types=1);

use App\Core\Render\Interface\IRenderer;
use App\Support\Localization\PublicLocale;
use App\Support\Localization\PublicTranslator;

it('serves localized public pages with correct text direction', function (string $path, string $direction): void {
    $this->get($path)
        ->assertOk()
        ->assertSee('dir="'.$direction.'"', false);
})->with([
    ['/en/home', 'ltr'],
    ['/ar/home', 'rtl'],
    ['/en/about', 'ltr'],
    ['/ar/about', 'rtl'],
    ['/en/contact', 'ltr'],
    ['/ar/contact', 'rtl'],
    ['/en/policies', 'ltr'],
    ['/ar/policies', 'rtl'],
]);

it('redirects locale-less public paths to english by default with a temporary redirect', function (string $uri, string $target): void {
    $this->get($uri)
        ->assertRedirect($target)
        ->assertStatus(302)
        ->assertHeader('Vary', 'Cookie');
})->with([
    ['/', '/en/home'],
    ['/home', '/en/home'],
    ['/about', '/en/about'],
    ['/contact', '/en/contact'],
    ['/policies', '/en/policies'],
]);

it('sets the locale cookie when visiting an explicit localized public page', function (): void {
    $this->get('/ar/about')
        ->assertOk()
        ->assertCookie(PublicLocale::COOKIE_NAME, 'ar');
});

it('redirects locale-less paths using the locale cookie', function (): void {
    $this->withCookie(PublicLocale::COOKIE_NAME, 'ar')
        ->get('/contact')
        ->assertRedirect('/ar/contact')
        ->assertStatus(302)
        ->assertHeader('Vary', 'Cookie');
});

it('localizes numeric contact validation placeholders for arabic locale', function (): void {
    $message = PublicTranslator::trans('marketing.contact.validation_name_max', ['max' => 120], 'ar');

    expect($message)->toContain('١٢٠')
        ->and($message)->not->toContain('120');
});

it('keeps english and arabic public translation keys in parity for all public sections', function (): void {
    $sections = ['nav', 'seo', 'hero', 'features', 'waitlist', 'footer', 'about', 'contact', 'policies'];

    foreach ($sections as $section) {
        $file = in_array($section, ['nav', 'seo', 'footer'], true) ? 'site' : 'marketing';
        $englishKeys = array_keys((require lang_path("en/{$file}.php"))[$section]);
        $arabicKeys = array_keys((require lang_path("ar/{$file}.php"))[$section]);

        sort($englishKeys);
        sort($arabicKeys);

        expect($arabicKeys)->toBe($englishKeys);
    }
});

it('preserves the current page when building the nav locale toggle url', function (): void {
    $this->get('/en/about?ref=nav')->assertOk();

    app(IRenderer::class)->assertRendered('marketing.about', fn (array $props): bool => $props['chrome']['links']['locales'] === [
        'en' => url('/en/about').'?ref=nav',
        'ar' => url('/ar/about').'?ref=nav',
    ]);
});

it('keeps the locale toggle grouped away from the logo in nav markup', function (): void {
    $html = $this->get('/ar/home')->assertOk()->getContent();

    $actionsStart = strpos($html, '<div class="tl-nav__actions">');
    $mobileMenuStart = strpos($html, 'tl-nav__mobile-menu');

    expect($actionsStart)->not->toBeFalse()
        ->and($mobileMenuStart)->not->toBeFalse()
        ->and($mobileMenuStart)->toBeGreaterThan($actionsStart);

    $actionsChunk = substr($html, (int) $actionsStart, (int) $mobileMenuStart - (int) $actionsStart);

    expect($actionsChunk)->toContain('tl-nav__locale')
        ->and($actionsChunk)->toContain('tl-nav__signin');
});

it('isolates phone dial codes for rtl rendering on the contact page', function (): void {
    $this->get('/ar/contact')
        ->assertOk()
        ->assertSee('data-static-dial dir="ltr"', false)
        ->assertSee('+961', false);
});

it('renders verified arabic copy on localized contact and policies pages', function (): void {
    $this->get('/ar/contact')
        ->assertOk()
        ->assertSee('كيف يمكننا المساعدة؟', false);

    $this->get('/ar/policies')
        ->assertOk()
        ->assertSee('الالتزامات الأكثر أهمية.', false);
});
