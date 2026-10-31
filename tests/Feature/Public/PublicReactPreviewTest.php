<?php

declare(strict_types=1);

use App\Http\Controllers\PublicSite\PublicReactPreviewController;

it('serves the public React shadow host when preview is enabled', function (): void {
    config(['theralink.public_react_preview' => true]);

    $html = $this->get('/__react/en/about')
        ->assertOk()
        ->assertSee('id="public-react-root"', false)
        ->assertSee('window.__PUBLIC_REACT__', false)
        ->assertSee('noindex', false)
        ->getContent();

    expect($html)->toContain('css/filament/public/home.css');
    expect($html)->toContain('css/filament/public/about.css');
    expect($html)->not->toContain('react-theme');
});

it('defaults missing page segment to home and loads home freeze sheets', function (): void {
    config(['theralink.public_react_preview' => true]);

    $html = $this->get('/__react/ar')
        ->assertOk()
        ->assertSee('dir="rtl"', false)
        ->getContent();

    expect($html)->toContain('"page":"home"');
    expect($html)->toContain('css/public-home.css');
    expect($html)->toContain('css/filament/public/waiting-list.css');
});

it('returns 404 for unknown preview pages', function (): void {
    config(['theralink.public_react_preview' => true]);

    $this->get('/__react/en/blog')->assertNotFound();
});

it('hides preview routes when the preview flag is off (testing is not local)', function (): void {
    config(['theralink.public_react_preview' => false]);

    expect(app()->environment('local'))->toBeFalse();

    $this->get('/__react/en/contact')->assertNotFound();
});

it('maps each preview page to the same stylesheet set as Blade', function (): void {
    expect(PublicReactPreviewController::stylesheetsFor('home'))->toBe([
        'css/filament/public/home.css',
        'css/public-home.css',
        'css/filament/public/waiting-list.css',
    ]);
    expect(PublicReactPreviewController::stylesheetsFor('contact'))->toContain(
        'css/public/contact-phone-picker.css',
    );
});
