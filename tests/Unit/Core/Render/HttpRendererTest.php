<?php

declare(strict_types=1);

use App\Core\Render\Exceptions\RendererException;
use App\Core\Render\Exceptions\RendererUnavailableException;
use App\Core\Render\Exceptions\RendererValidationException;
use App\Core\Render\Services\HttpRenderer;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config([
        'renderer.url' => 'http://renderer.test:3100',
        'renderer.token' => 'secret-token',
        'renderer.retries.sleep_ms' => 0,
    ]);
});

function httpRenderer(): HttpRenderer
{
    return app(HttpRenderer::class);
}

it('posts the envelope with the token and returns the page', function (): void {
    Http::fake(['renderer.test:3100/page' => Http::response(['html' => '<main>hi</main>'])]);

    $page = httpRenderer()->page('_health', ['message' => 'hi'], 'ar');

    expect($page->html)->toBe('<main>hi</main>')
        ->and($page->locale)->toBe('ar')
        ->and($page->dir)->toBe('rtl');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'http://renderer.test:3100/page'
        && $request->method() === 'POST'
        && $request->header('X-Renderer-Token') === ['secret-token']
        && $request->data() === ['template' => '_health', 'props' => ['message' => 'hi'], 'locale' => 'ar', 'dir' => 'rtl']);
});

it('reads the head, assets and document facts of a page', function (): void {
    Http::fake(['*' => Http::response([
        'html' => '<main>hi</main>',
        'head' => '<title>x</title>'."\n".'<!--site-assets-->',
        'body' => '<main>hi</main>',
        'assets' => ['resources/js/spa/styles/site/home.css', 'resources/js/site/enhance/nav.ts'],
        'document' => ['htmlDir' => false, 'bodyClass' => 'nf'],
    ])]);

    $page = httpRenderer()->page('marketing.home', ['a' => 1], 'en');

    expect($page->head)->toBe('<title>x</title>'."\n".'<!--site-assets-->')
        ->and($page->body)->toBe('<main>hi</main>')
        ->and($page->assets)->toBe(['resources/js/spa/styles/site/home.css', 'resources/js/site/enhance/nav.ts'])
        ->and($page->htmlDir)->toBeFalse()
        ->and($page->bodyClass)->toBe('nf');
});

it('defaults a page with no document facts to a dir on html and no body class', function (): void {
    Http::fake(['*' => Http::response(['html' => '<main>hi</main>'])]);

    $page = httpRenderer()->page('_health', ['message' => 'hi'], 'en');

    expect($page->assets)->toBe([])
        ->and($page->htmlDir)->toBeTrue()
        ->and($page->bodyClass)->toBeNull();
});

it('sends empty props as a JSON object', function (): void {
    Http::fake(['*' => Http::response(['html' => ''])]);

    httpRenderer()->page('errors.404', [], 'en');

    Http::assertSent(fn (Request $request): bool => str_contains($request->body(), '"props":{}'));
});

it('uses the timeout of each kind', function (): void {
    $timeouts = [];
    Http::fake(function (Request $request, array $options) use (&$timeouts) {
        $timeouts[parse_url($request->url(), PHP_URL_PATH)] = [$options['timeout'], $options['connect_timeout']];

        return str_ends_with($request->url(), '/pdf')
            ? Http::response('%PDF-1.4', 200, ['Content-Type' => 'application/pdf'])
            : Http::response(['html' => '', 'text' => '', 'subject' => '']);
    });

    httpRenderer()->page('_health', ['message' => 'x'], 'en');
    httpRenderer()->mail('_health', ['message' => 'x'], 'en');
    httpRenderer()->pdf('_health', ['message' => 'x'], 'en');

    expect($timeouts)->toBe(['/page' => [6, 2], '/mail' => [6, 2], '/pdf' => [35, 2]]);
});

it('returns mail parts and pdf bytes', function (): void {
    Http::fake([
        '*/mail' => Http::response(['html' => '<html dir="rtl"></html>', 'text' => 'hi', 'subject' => 'Hello']),
        '*/pdf' => Http::response('%PDF-1.4 bytes', 200, ['Content-Type' => 'application/pdf']),
    ]);

    $mail = httpRenderer()->mail('_health', ['message' => 'hi'], 'ar');

    expect($mail->html)->toBe('<html dir="rtl"></html>')
        ->and($mail->text)->toBe('hi')
        ->and($mail->subject)->toBe('Hello')
        ->and(httpRenderer()->pdf('_health', ['message' => 'hi'], 'en'))->toBe('%PDF-1.4 bytes');
});

it('maps a 422 to a validation exception with the issues, without retrying', function (): void {
    Http::fake(['*' => Http::response([
        'message' => 'Props for "_health" are invalid.',
        'issues' => [['path' => 'message', 'message' => 'Required']],
    ], 422)]);

    try {
        httpRenderer()->page('_health', [], 'en');
        $this->fail('Expected a validation exception.');
    } catch (RendererValidationException $e) {
        expect($e->getMessage())->toBe('Props for "_health" are invalid.')
            ->and($e->issues)->toBe([['path' => 'message', 'message' => 'Required']]);
    }

    Http::assertSentCount(1);
});

it('maps any other 4xx to a renderer exception, without retrying', function (): void {
    Http::fake(['*' => Http::response(['message' => 'No page template named "nope".'], 404)]);

    expect(fn () => httpRenderer()->page('nope', [], 'en'))
        ->toThrow(fn (RendererException $e) => expect($e)->not->toBeInstanceOf(RendererUnavailableException::class)
            ->and($e->getMessage())->toContain('(404): No page template named "nope".'));

    Http::assertSentCount(1);
});

it('does not retry a page, but retries a 5xx twice for mail, then reports the renderer unavailable', function (): void {
    Http::fake(['*' => Http::response(['message' => 'Rendering failed.'], 500)]);

    expect(fn () => httpRenderer()->page('_health', ['message' => 'x'], 'en'))
        ->toThrow(RendererUnavailableException::class, 'failed (500)');

    Http::assertSentCount(1);

    expect(fn () => httpRenderer()->mail('_health', ['message' => 'x'], 'en'))
        ->toThrow(RendererUnavailableException::class, 'failed (500)');

    Http::assertSentCount(4);
});

it('retries a connection error twice, then reports the renderer unavailable', function (): void {
    Http::fake(['*' => Http::failedConnection('Connection refused')]);

    expect(fn () => httpRenderer()->mail('_health', ['message' => 'x'], 'en'))
        ->toThrow(RendererUnavailableException::class, 'could not be reached');

    Http::assertSentCount(3);
});

function rendererTimeout(float $connectTime): Closure
{
    return static fn (Request $request) => Create::rejectionFor(new ConnectException(
        'cURL error 28: Operation timed out',
        $request->toPsrRequest(),
        null,
        ['errno' => 28, 'connect_time' => $connectTime],
    ));
}

it('does not retry a pdf that timed out after the renderer took it', function (): void {
    Http::fake(['*' => rendererTimeout(0.003)]);

    expect(fn () => httpRenderer()->pdf('_health', ['message' => 'x'], 'en'))
        ->toThrow(RendererUnavailableException::class, 'could not be reached');

    Http::assertSentCount(1);
});

it('still retries a connect timeout twice', function (): void {
    Http::fake(['*' => rendererTimeout(0.0)]);

    expect(fn () => httpRenderer()->pdf('_health', ['message' => 'x'], 'en'))
        ->toThrow(RendererUnavailableException::class, 'could not be reached');

    Http::assertSentCount(3);
});

it('recovers when a retry succeeds', function (): void {
    config(['renderer.retries.page_times' => 1]);
    Http::fakeSequence()
        ->push(['message' => 'busy'], 503)
        ->push(['html' => '<p>ok</p>']);

    expect(httpRenderer()->page('_health', ['message' => 'x'], 'en')->html)->toBe('<p>ok</p>');
});

it('fails fast without sending when no token is configured', function (): void {
    config(['renderer.token' => '']);
    Http::fake();

    expect(fn () => httpRenderer()->page('_health', ['message' => 'x'], 'en'))
        ->toThrow(RendererUnavailableException::class, 'RENDERER_TOKEN is empty');

    Http::assertNothingSent();
});

it('opens the circuit after five unavailable calls and stops sending', function (): void {
    config(['renderer.retries.times' => 0]);
    Http::fake(['*' => Http::response([], 502)]);

    for ($i = 0; $i < 5; $i++) {
        try {
            httpRenderer()->page('_health', ['message' => 'x'], 'en');
        } catch (RendererUnavailableException) {
        }
    }

    Http::assertSentCount(5);

    expect(fn () => httpRenderer()->page('_health', ['message' => 'x'], 'en'))
        ->toThrow(RendererUnavailableException::class, 'circuit is open');

    Http::assertSentCount(5);
});

it('does not open the circuit on validation errors', function (): void {
    config(['renderer.retries.times' => 0]);
    Http::fake(['*' => Http::response(['message' => 'bad', 'issues' => []], 422)]);

    for ($i = 0; $i < 6; $i++) {
        try {
            httpRenderer()->page('_health', [], 'en');
        } catch (RendererValidationException) {
        }
    }

    Http::assertSentCount(6);
});

it('reports health without throwing', function (): void {
    Http::fake(['*/health' => Http::response(['ok' => true, 'browser' => 'up', 'build' => 'abc'])]);

    $health = httpRenderer()->health();

    expect($health->reachable)->toBeTrue()
        ->and($health->browser)->toBe('up')
        ->and($health->build)->toBe('abc');
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET' && ! $request->hasHeader('X-Renderer-Token'));
});

it('reports an unreachable renderer as unhealthy', function (): void {
    Http::fake(['*' => Http::failedConnection('Connection refused')]);

    $health = httpRenderer()->health();

    expect($health->reachable)->toBeFalse()
        ->and($health->browser)->toBeNull()
        ->and($health->error)->toContain('Connection refused');
});
