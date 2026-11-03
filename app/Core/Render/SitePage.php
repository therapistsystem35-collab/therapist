<?php

declare(strict_types=1);

namespace App\Core\Render;

use App\Core\Render\DTO\RenderedPage;
use App\Core\Render\Exceptions\RendererUnavailableException;
use App\Core\Render\Interface\IRenderer;
use App\Core\Render\Support\LocaleDirection;
use App\Core\Spa\DTO\SpaDocumentData;
use App\Core\Spa\SpaDocument;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use InvalidArgumentException;
use RuntimeException;
use stdClass;

/**
 * A marketing, blog or site error page: React rendered by the Node renderer into the `site`
 * host document, hydrated by resources/js/site/entry-client.tsx (8-react-only-frontend-plan.md S4.1).
 *
 * Only the renderer output is cached (SitePageCache). The nonce, CSRF token, bootstrap JSON and
 * lang/dir are filled per request, so a cached page never carries another visitor's token.
 * When the renderer is down the page still answers: the props ship in the bootstrap JSON and
 * the browser renders it (`ssr: false`); that answer is not cached.
 */
final class SitePage
{
    public const string ENTRY = 'resources/js/site/entry-client.tsx';

    public const string STYLES = 'resources/js/spa/styles/site.css';

    /** renderer/prerender.ts NONCE_PLACEHOLDER. */
    public const string NONCE_PLACEHOLDER = '__CSP_NONCE__';

    public function __construct(
        private readonly IRenderer $renderer,
        private readonly SitePageCache $cache,
        private readonly SpaDocument $documents,
        private readonly Vite $vite,
    ) {}

    /**
     * @param  string  $page  A page template (`marketing.home`, `blog.article`, `errors.404`)
     * @param  array<string, mixed>  $props  Must pass the template's schema
     * @param  array<string, mixed>  $spa  Extra window.__theralinkSpa keys for the page's client code
     */
    public static function make(string $page, array $props, int $status = 200, bool $cache = true, array $spa = []): Response
    {
        return app(self::class)->render(request(), $page, $props, $status, $cache, $spa);
    }

    /**
     * A page prerendered at build (`static: true`, S4.2): public/build/site/{locale}/{page}.html
     * with the request's CSP nonce. Without a build (local, testing) it renders on request with
     * `$props()` instead.
     *
     * @param  (callable(): array<string, mixed>)|null  $props
     */
    public static function static(string $page, ?callable $props = null, int $status = 200): Response
    {
        return app(self::class)->serveStatic(request(), $page, $props, $status);
    }

    /**
     * @param  (callable(): array<string, mixed>)|null  $props
     */
    public function serveStatic(Request $request, string $page, ?callable $props = null, int $status = 200): Response
    {
        if (preg_match('/^[a-z0-9][a-z0-9._-]*$/', $page) !== 1 || str_contains($page, '..')) {
            throw new InvalidArgumentException("Invalid page template name [{$page}].");
        }

        $locale = self::locale();
        $path = public_path("build/site/{$locale}/{$page}.html");

        if (! is_file($path)) {
            if (! app()->environment(['local', 'testing'])) {
                throw new RuntimeException("Prerendered page [{$path}] is missing. Run `npm run build`.");
            }

            return $this->render($request, $page, $props !== null ? $props() : [], $status);
        }

        $nonce = $this->vite->cspNonce() ?? $this->vite->useCspNonce();
        $html = str_replace(self::NONCE_PLACEHOLDER, e($nonce), (string) file_get_contents($path));

        return new Response($html, $status, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  array<string, mixed>  $spa
     */
    public function render(Request $request, string $page, array $props, int $status = 200, bool $cache = true, array $spa = []): Response
    {
        $locale = self::locale();
        $url = $request->getRequestUri();
        $cacheable = $cache && $status === 200 && $request->isMethod('GET') && $request->user() === null;

        $rendered = $cacheable ? $this->cache->get($page, $locale, $url) : null;

        if ($rendered === null) {
            try {
                $rendered = $this->renderer->page($page, $props, $locale);
            } catch (RendererUnavailableException $e) {
                report($e);
            }

            if ($rendered !== null && $cacheable) {
                $this->cache->put($page, $locale, $url, $rendered);
            }
        }

        return $this->document($page, $props, $locale, $rendered, $status, $spa);
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  array<string, mixed>  $spa
     */
    public function document(string $page, array $props, string $locale, ?RenderedPage $rendered, int $status = 200, array $spa = []): Response
    {
        $dir = LocaleDirection::for($locale);

        return $this->documents->render('site', new SpaDocumentData(
            lang: $locale,
            dir: $dir,
            portal: 'site',
            theme: null,
            title: '',
            bodyClass: null,
            viteEntries: [self::STYLES, self::ENTRY],
            favicon: 'none',
            spa: self::spaConfig($locale, $dir, $spa),
            document: ['site' => [
                'page' => $page,
                'props' => $props === [] ? new stdClass : $props,
                'locale' => $locale,
                'dir' => $dir,
                'ssr' => $rendered !== null,
            ]],
            headHtml: $rendered?->head ?? '',
            bodyHtml: $rendered?->body ?? '',
        ), $status);
    }

    public static function locale(): string
    {
        return app()->getLocale() === 'ar' ? 'ar' : 'en';
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private static function spaConfig(string $locale, string $dir, array $extra): array
    {
        $turnstile = (bool) config('services.turnstile.enabled');

        return array_merge([
            'panel' => null,
            'basename' => '',
            'locale' => $locale,
            'dir' => $dir,
            'turnstileEnabled' => $turnstile,
            'turnstileSiteKey' => $turnstile ? (string) config('services.turnstile.site_key') : '',
        ], $extra);
    }
}
