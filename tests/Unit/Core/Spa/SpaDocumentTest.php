<?php

declare(strict_types=1);

use App\Core\Spa\DTO\SpaDocumentData;
use App\Core\Spa\SpaDocument;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\File;

/**
 * @param  array<string, string>  $built  template name => html written to the built folder
 * @return array{built: string, source: string}
 */
function spaDocumentUnitDirectories(array $built = []): array
{
    $root = sys_get_temp_dir().'/spa-document-'.bin2hex(random_bytes(6));
    $directories = ['built' => $root.'/built', 'source' => $root.'/source'];

    File::ensureDirectoryExists($directories['built']);
    File::ensureDirectoryExists($directories['source']);

    File::put($directories['source'].'/app.html', '<html <!--app-html-attrs-->><head><script id="boot"><!--app-boot--></script><!--app-head--></head><body <!--app-body-attrs-->><script type="application/json" id="app-bootstrap"><!--app-data--></script><div id="root"><!--app-body--></div></body></html>');

    foreach ($built as $name => $html) {
        File::put($directories['built'].'/'.$name.'.html', $html);
    }

    test()->spaDocumentRoot = $root;

    return $directories;
}

function spaDocumentUnitData(string $title = 'TheraLink', ?string $bodyClass = null): SpaDocumentData
{
    return new SpaDocumentData(
        lang: 'en',
        dir: 'ltr',
        portal: 'physio',
        theme: 'colored',
        title: $title,
        bodyClass: $bodyClass,
        viteEntries: ['resources/js/spa/main.tsx'],
        favicon: 'panel',
        spa: ['panel' => 'physio'],
    );
}

beforeEach(function (): void {
    $this->withoutVite();
});

afterEach(function (): void {
    if (isset($this->spaDocumentRoot)) {
        File::deleteDirectory($this->spaDocumentRoot);
    }
});

test('attributes and the title are escaped', function (): void {
    $directories = spaDocumentUnitDirectories(['app' => '<html <!--app-html-attrs-->><head><!--app-head--></head><body <!--app-body-attrs-->><script type="application/json" id="app-bootstrap"><!--app-data--></script></body></html>']);
    $document = new SpaDocument(app(Vite::class), $directories['built'], $directories['source']);

    $html = (string) $document->render('app', spaDocumentUnitData('A "quoted" <title>', 'x" onload="alert(1)'))->getContent();

    expect($html)->toContain('<html lang="en" dir="ltr" data-portal="physio" data-theme="colored">')
        ->and($html)->toContain('<title>A &quot;quoted&quot; &lt;title&gt;</title>')
        ->and($html)->toContain('<body class="x&quot; onload=&quot;alert(1)">')
        ->and($html)->not->toContain('onload="alert');
});

test('the built template is used when it exists', function (): void {
    $directories = spaDocumentUnitDirectories(['app' => '<html <!--app-html-attrs-->><head><script>built()</script><!--app-head--></head><body <!--app-body-attrs-->></body></html>']);
    $document = new SpaDocument(app(Vite::class), $directories['built'], $directories['source']);

    expect((string) $document->render('app', spaDocumentUnitData())->getContent())->toContain('built()');
});

test('a missing build falls back to the source template outside production', function (): void {
    $directories = spaDocumentUnitDirectories();
    $document = new SpaDocument(app(Vite::class), $directories['built'], $directories['source']);

    $response = $document->render('app', spaDocumentUnitData(), 404);

    expect($response->getStatusCode())->toBe(404)
        ->and($response->headers->get('Content-Type'))->toBe('text/html; charset=UTF-8')
        ->and((string) $response->getContent())->not->toContain('<!--app-');
});

test('a missing build throws in production', function (): void {
    $directories = spaDocumentUnitDirectories();
    $document = new SpaDocument(app(Vite::class), $directories['built'], $directories['source']);

    app()->detectEnvironment(static fn (): string => 'production');

    try {
        expect(fn () => $document->render('app', spaDocumentUnitData()))
            ->toThrow(RuntimeException::class, 'is missing');
    } finally {
        app()->detectEnvironment(static fn (): string => 'testing');
    }
});

test('an unknown template is refused', function (): void {
    $directories = spaDocumentUnitDirectories();
    $document = new SpaDocument(app(Vite::class), $directories['built'], $directories['source']);

    expect(fn () => $document->render('../secrets', spaDocumentUnitData()))
        ->toThrow(InvalidArgumentException::class);
});

test('every script without a nonce gets the request nonce, and existing nonces stay', function (): void {
    $directories = spaDocumentUnitDirectories(['app' => '<html <!--app-html-attrs-->><head><script>a()</script><SCRIPT type="module">b()</SCRIPT><script nonce="kept">c()</script><!--app-head--></head><body <!--app-body-attrs-->><script type="application/json" id="app-bootstrap"><!--app-data--></script></body></html>']);
    $nonce = app(Vite::class)->useCspNonce();
    $document = new SpaDocument(app(Vite::class), $directories['built'], $directories['source']);

    $html = (string) $document->render('app', spaDocumentUnitData())->getContent();

    expect($html)->toContain('<script nonce="'.$nonce.'">a()')
        ->and($html)->toContain('<script nonce="'.$nonce.'" type="module">b()')
        ->and($html)->toContain('<script nonce="kept">c()')
        ->and($html)->toContain('<script nonce="'.$nonce.'" type="application/json" id="app-bootstrap">');
});

test('the bootstrap json escapes markup and carries portal and theme', function (): void {
    $directories = spaDocumentUnitDirectories(['app' => '<html <!--app-html-attrs-->><head><!--app-head--></head><body <!--app-body-attrs-->><script type="application/json" id="app-bootstrap"><!--app-data--></script></body></html>']);
    $document = new SpaDocument(app(Vite::class), $directories['built'], $directories['source']);
    $data = new SpaDocumentData(
        lang: 'en',
        dir: null,
        portal: 'auth',
        theme: null,
        title: 'Login',
        bodyClass: null,
        viteEntries: [],
        favicon: 'site',
        spa: ['error' => '</script><!--x-->&\'"'],
        document: ['loopbackRedirect' => true],
    );

    $html = (string) $document->render('app', $data)->getContent();

    preg_match('#id="app-bootstrap">(.*?)</script>#s', $html, $match);

    expect($match[1])->not->toContain('</script')
        ->and($match[1])->not->toContain('<!--')
        ->and(json_decode($match[1], true))->toBe([
            'spa' => ['error' => '</script><!--x-->&\'"'],
            'document' => ['portal' => 'auth', 'theme' => null, 'loopbackRedirect' => true],
        ])
        ->and($html)->toContain('<html lang="en" data-portal="auth">')
        ->and($html)->toContain('apple-touch-icon');
});
