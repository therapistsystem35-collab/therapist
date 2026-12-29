<?php

declare(strict_types=1);
use Dom\HTMLDocument;

/*
|--------------------------------------------------------------------------
| Prerendered error pages (R8, Track D)
|--------------------------------------------------------------------------
|
| After `npm run build`, public/build/errors/{404,500,502,503}.html exist, carry
| their CSS inline, and show their message with no script: nginx serves them
| when PHP or the renderer is down.
|
| registry/errors.ts registers them with static: true (Track D).
|
*/

dataset('prerendered error pages', ['404', '500', '502', '503']);

test('the error page is prerendered at build and readable without javascript', function (string $code): void {
    $path = public_path("build/errors/{$code}.html");

    expect(is_file($path))->toBeTrue("public/build/errors/{$code}.html is missing. Run npm run build.");

    $html = (string) file_get_contents($path);
    $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);

    foreach ($document->querySelectorAll('script') as $script) {
        $script->remove();
    }

    expect($html)->toContain('<style')
        ->and($document->querySelector('link[rel="stylesheet"]'))->toBeNull()
        ->and(trim((string) $document->querySelector('h1')?->textContent))->not->toBe('')
        ->and($document->body?->textContent ?? '')->toContain($code);
})->with('prerendered error pages');

test('the prerendered 404 is the guest spine puzzle page in English, with no dir', function (): void {
    $path = public_path('build/errors/404.html');

    expect(is_file($path))->toBeTrue('public/build/errors/404.html is missing. Run npm run build.');

    $html = (string) file_get_contents($path);

    expect($html)->toContain('<html lang="en" data-portal="site">')
        ->toContain('<body class="nf-body">')
        ->toContain('<title>404 - Page Not Found | TheraLink</title>')
        ->toContain('This page pulled a muscle.')
        ->toContain('href="/" data-nf-home="">Back to home</a>')
        ->toContain('data-nf-vertebra=""')
        ->not->toContain(' dir=')
        ->not->toContain('Go back')
        ->not->toContain('<script src');
});
