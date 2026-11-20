<?php

declare(strict_types=1);

use App\Core\Spa\DTO\SpaDocumentData;
use App\Core\Spa\SpaDocument;
use App\Core\Spa\SpaHost;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\File;

/**
 * @param  string|null  $built  html written as the built template
 * @return array{built: string, source: string}
 */
function spaDocumentUnitDirectories(?string $built = null): array
{
    $root = sys_get_temp_dir().'/spa-document-'.bin2hex(random_bytes(6));
    $directories = ['built' => $root.'/built', 'source' => $root.'/source'];

    File::ensureDirectoryExists($directories['built']);
    File::ensureDirectoryExists($directories['source']);

    File::put($directories['source'].'/document.html', '<html <!--app-html-attrs-->><head><script id="boot"><!--app-boot--></script><!--app-head--></head><body <!--app-body-attrs-->><script type="application/json" id="app-bootstrap"><!--app-data--></script><div id="root"><!--app-body--></div></body></html>');

    if ($built !== null) {
        File::put($directories['built'].'/document.html', $built);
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
    $directories = spaDocumentUnitDirectories('<html <!--app-html-attrs-->><head><!--app-head--></head><body <!--app-body-attrs-->><script type="application/json" id="app-bootstrap"><!--app-data--></script></body></html>');
    $document = new SpaDocument(app(Vite::class), $directories['built'], $directories['source']);

    $html = (string) $document->render(SpaHost::App, spaDocumentUnitData('A "quoted" <title>', 'x" onload="alert(1)'))->getContent();

    expect($html)->toContain('<html lang="en" dir="ltr" data-portal="physio" data-theme="colored">')
        ->and($html)->toContain('<title>A &quot;quoted&quot; &lt;title&gt;</title>')
        ->and($html)->toContain('<body class="x&quot; onload=&quot;alert(1)">')
        ->and($html)->not->toContain('onload="alert');
});

test('an Arabic panel document carries lang and dir on the html tag', function (): void {
    $directories = spaDocumentUnitDirectories('<html <!--app-html-attrs-->><head><!--app-head--></head><body <!--app-body-attrs-->></body></html>');
    $document = new SpaDocument(app(Vite::class), $directories['built'], $directories['source']);
    $data = new SpaDocumentData(
        lang: 'ar',
        dir: 'rtl',
        portal: 'physio',
        theme: 'colored',
        title: 'TheraLink',
        bodyClass: null,
        viteEntries: ['resources/js/spa/main.tsx'],
        favicon: 'panel',
        spa: ['panel' => 'physio'],
    );

    expect((string) $document->render(SpaHost::App, $data)->getContent())
        ->toContain('<html lang="ar" dir="rtl" data-portal="physio" data-theme="colored">');
});

test('the built template is used when it exists', function (): void {
    $directories = spaDocumentUnitDirectories('<html <!--app-html-attrs-->><head><script>built()</script><!--app-head--></head><body <!--app-body-attrs-->></body></html>');
    $document = new SpaDocument(app(Vite::class), $directories['built'], $directories['source']);

    expect((string) $document->render(SpaHost::App, spaDocumentUnitData())->getContent())->toContain('built()');
});

test('a missing build falls back to the source template outside production', function (): void {
    $directories = spaDocumentUnitDirectories();
    $document = new SpaDocument(app(Vite::class), $directories['built'], $directories['source']);

    $response = $document->render(SpaHost::App, spaDocumentUnitData(), 404);

    expect($response->getStatusCode())->toBe(404)
        ->and($response->headers->get('Content-Type'))->toBe('text/html; charset=UTF-8')
        ->and((string) $response->getContent())->not->toContain('<!--app-');
});

test('a missing build throws in production', function (): void {
    $directories = spaDocumentUnitDirectories();
    $document = new SpaDocument(app(Vite::class), $directories['built'], $directories['source']);

    app()->detectEnvironment(static fn (): string => 'production');

    try {
        expect(fn () => $document->render(SpaHost::App, spaDocumentUnitData()))
            ->toThrow(RuntimeException::class, 'is missing');
    } finally {
        app()->detectEnvironment(static fn (): string => 'testing');
    }
});

test('every host fills the one template, with its own meta tags first in the head', function (): void {
    $directories = spaDocumentUnitDirectories('<html <!--app-html-attrs-->><head><!--app-head--></head><body <!--app-body-attrs-->></body></html>');
    $document = new SpaDocument(app(Vite::class), $directories['built'], $directories['source']);
    $head = static fn (SpaHost $host): string => (string) $document->render($host, spaDocumentUnitData())->getContent();
    $noindex = '<head><meta name="robots" content="noindex, nofollow">';

    expect($head(SpaHost::App))->toContain('<head><title>')->not->toContain('robots')
        ->and($head(SpaHost::Site))->not->toContain('robots')
        ->and($head(SpaHost::Auth))->toContain($noindex)->not->toContain('referrer')
        ->and($head(SpaHost::Booking))->toContain($noindex)
        ->and($head(SpaHost::Public))->toContain($noindex."\n    ".'<meta name="referrer" content="no-referrer">');
});

test('every script without a nonce gets the request nonce, and existing nonces stay', function (): void {
    $directories = spaDocumentUnitDirectories('<html <!--app-html-attrs-->><head><script>a()</script><SCRIPT type="module">b()</SCRIPT><script nonce="kept">c()</script><!--app-head--></head><body <!--app-body-attrs-->><script type="application/json" id="app-bootstrap"><!--app-data--></script></body></html>');
    $nonce = app(Vite::class)->useCspNonce();
    $document = new SpaDocument(app(Vite::class), $directories['built'], $directories['source']);

    $html = (string) $document->render(SpaHost::App, spaDocumentUnitData())->getContent();

    expect($html)->toContain('<script nonce="'.$nonce.'">a()')
        ->and($html)->toContain('<script nonce="'.$nonce.'" type="module">b()')
        ->and($html)->toContain('<script nonce="kept">c()')
        ->and($html)->toContain('<script nonce="'.$nonce.'" type="application/json" id="app-bootstrap">');
});

test('the bootstrap json escapes markup and carries portal and theme', function (): void {
    $directories = spaDocumentUnitDirectories('<html <!--app-html-attrs-->><head><!--app-head--></head><body <!--app-body-attrs-->><script type="application/json" id="app-bootstrap"><!--app-data--></script></body></html>');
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

    $html = (string) $document->render(SpaHost::App, $data)->getContent();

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
