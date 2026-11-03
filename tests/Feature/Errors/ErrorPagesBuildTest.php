<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Prerendered error pages (R8, Track D)
|--------------------------------------------------------------------------
|
| Source: docs/[09] Sweid/react-conversion/8-react-only-frontend-plan.md (S0.2, D.3, D.6).
|
| After `npm run build`, public/build/errors/{500,502,503}.html exist, carry
| their CSS inline, and show their message with no script: nginx serves them
| when PHP or the renderer is down.
|
| Skipped until Track D registers the error pages with static: true.
|
*/

dataset('prerendered error pages', ['500', '502', '503']);

test('the error page is prerendered at build and readable without javascript', function (string $code): void {
    $path = public_path("build/errors/{$code}.html");

    expect(is_file($path))->toBeTrue("public/build/errors/{$code}.html is missing. Run npm run build.");

    $html = (string) file_get_contents($path);
    $document = Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);

    foreach ($document->querySelectorAll('script') as $script) {
        $script->remove();
    }

    expect($html)->toContain('<style')
        ->and($document->querySelector('link[rel="stylesheet"]'))->toBeNull()
        ->and(trim((string) $document->querySelector('h1')?->textContent))->not->toBe('')
        ->and($document->body?->textContent ?? '')->toContain($code);
})->with('prerendered error pages')->skip('Track D of 8-react-only-frontend-plan.md');
