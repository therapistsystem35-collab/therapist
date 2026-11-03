<?php

declare(strict_types=1);

use App\Core\Render\Exceptions\RendererUnavailableException;
use App\Core\Render\Interface\IRenderer;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config([
        'renderer.fake' => false,
        'renderer.url' => 'http://renderer.test:3100',
        'renderer.token' => 'secret-token',
    ]);
    app()->forgetInstance(IRenderer::class);
    Exceptions::fake();
});

it('keeps /up at 200 and reports once when the renderer is unreachable', function (): void {
    Http::fake(['*' => Http::failedConnection('Connection refused')]);

    $this->get('/up')->assertOk();
    $this->get('/up')->assertOk();

    Exceptions::assertReportedCount(1);
    Exceptions::assertReported(fn (RendererUnavailableException $e): bool => str_contains($e->getMessage(), 'unreachable')
        && str_contains($e->getMessage(), 'Connection refused'));
});

it('reports a renderer whose PDF browser is down', function (): void {
    Http::fake(['*/health' => Http::response(['ok' => true, 'browser' => 'down', 'build' => 'abc'])]);

    $this->get('/up')->assertOk();

    Exceptions::assertReported(fn (RendererUnavailableException $e): bool => str_contains($e->getMessage(), 'PDF browser is down'));
});

it('reports nothing when the renderer is healthy', function (): void {
    Http::fake(['*/health' => Http::response(['ok' => true, 'browser' => 'up', 'build' => 'abc'])]);

    $this->get('/up')->assertOk();

    Exceptions::assertNothingReported();
});

it('skips the check where the renderer is not configured', function (): void {
    config(['renderer.token' => '']);
    Http::fake();

    $this->get('/up')->assertOk();

    Http::assertNothingSent();
    Exceptions::assertNothingReported();
});
