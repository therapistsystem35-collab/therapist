<?php

declare(strict_types=1);

use App\Core\Render\Exceptions\RendererException;
use App\Core\Render\Exceptions\RendererValidationException;
use App\Core\Render\Interface\IRenderer;
use App\Core\Render\Services\HttpRenderer;

/*
|--------------------------------------------------------------------------
| Renderer contract (real container)
|--------------------------------------------------------------------------
|
| Excluded from the default run (phpunit.xml). Run against a live renderer:
|   RENDERER_URL=http://renderer:3100 RENDERER_TOKEN=… php artisan test --group=renderer
| CI starts the renderer image as a service for the `renderer-contract` job.
|
*/

beforeEach(function (): void {
    if ((string) config('renderer.token') === '') {
        $this->markTestSkipped('RENDERER_TOKEN is not set: no renderer to test against.');
    }

    config(['renderer.fake' => false]);
    app()->forgetInstance(IRenderer::class);
});

it('reaches the real renderer with its browser up', function (): void {
    expect(app(IRenderer::class))->toBeInstanceOf(HttpRenderer::class);

    $health = app(IRenderer::class)->health();

    expect($health->reachable)->toBeTrue()
        ->and($health->browser)->toBe('up');
})->group('renderer');

it('renders the _health page, mail and pdf', function (string $locale, string $dir): void {
    $renderer = app(IRenderer::class);

    $page = $renderer->page('_health', ['message' => 'renderer contract'], $locale);
    $mail = $renderer->mail('_health', ['message' => 'renderer contract'], $locale);
    $pdf = $renderer->pdf('_health', ['message' => 'renderer contract'], $locale);

    expect($page->html)->toBe('<main data-template="_health"><p>renderer contract</p></main>')
        ->and($page->head)->toBe('')
        ->and($page->body)->toBe($page->html)
        ->and($mail->subject)->toBe('renderer contract')
        ->and($mail->text)->toBe('renderer contract')
        ->and($mail->html)->toContain("dir=\"{$dir}\"")
        ->and($pdf)->toStartWith('%PDF-');
})->with([
    'en' => ['en', 'ltr'],
    'ar' => ['ar', 'rtl'],
])->group('renderer');

it('serves template fixtures outside production for the /_dev previews', function (): void {
    expect(app(IRenderer::class)->fixture('mail', '_health'))->toBe(['message' => 'renderer ok'])
        ->and(fn () => app(IRenderer::class)->fixture('mail', 'no-such-template'))->toThrow(RendererException::class);
})->group('renderer');

it('maps a schema failure to a validation exception', function (): void {
    expect(fn () => app(IRenderer::class)->page('_health', [], 'en'))
        ->toThrow(fn (RendererValidationException $e) => expect($e->issues[0]['path'] ?? null)->toBe('message'));
})->group('renderer');
