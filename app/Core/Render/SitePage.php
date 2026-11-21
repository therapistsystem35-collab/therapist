<?php

declare(strict_types=1);

namespace App\Core\Render;

use App\Core\Render\DTO\RenderedPage;
use App\Core\Render\Exceptions\RendererException;
use App\Core\Render\Exceptions\RendererUnavailableException;
use App\Core\Render\Exceptions\RendererValidationException;
use App\Core\Render\Interface\IRenderer;
use App\Core\Render\Support\LocaleDirection;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * A marketing, blog or site error page: React rendered by the Node renderer into the `site` host
 * document (SiteDocument). The browser runs no React: the page is markup, one stylesheet and the
 * enhancement scripts named by the page's assets.
 *
 * Only the renderer output is cached (SitePageCache). The nonce and lang/dir are filled per request.
 * When the renderer fails the answer is the last good copy of that page and locale (SiteStaleStore), with the
 * page's own status. With no copy it is the page prerendered at build, public/build/errors/503.html, with
 * status 503 and Retry-After, never cached; an `errors.*` template then serves public/build/errors/404.html
 * for a 404 when built, or throws so ErrorPageResponder keeps Laravel's own response.
 */
final class SitePage
{
    public function __construct(
        private readonly IRenderer $renderer,
        private readonly SitePageCache $cache,
        private readonly SiteDocument $document,
        private readonly SiteStaleStore $stale,
    ) {}

    /**
     * @param  string  $page  A page template (`marketing.home`, `blog.article`, `errors.404`)
     * @param  array<string, mixed>  $props  Must pass the template's schema
     */
    public static function make(string $page, array $props, int $status = 200, bool $cache = true): Response
    {
        return app(self::class)->render(request(), $page, $props, $status, $cache);
    }

    /**
     * @param  array<string, mixed>  $props
     */
    public function render(Request $request, string $page, array $props, int $status = 200, bool $cache = true): Response
    {
        $locale = self::locale();
        $url = $request->getRequestUri();
        $guest = $request->user() === null;
        $isError = str_starts_with($page, 'errors.');
        $cacheable = $cache && $status === 200 && $request->isMethod('GET') && $guest;

        // The contact page carries a one-time form token, flash and old input: never stored, never served stale.
        // Any other page only when it is a plain guest page (an error page, or a cacheable 200).
        $stale = $guest && $page !== 'marketing.contact' && ($isError || ($cache && $status === 200));
        $variant = $isError ? 'guest' : $url;

        $rendered = $cacheable ? $this->cache->get($page, $locale, $url) : null;

        if ($rendered === null) {
            try {
                $rendered = $this->renderer->page($page, $props, $locale);
            } catch (RendererException $e) {
                return $this->fallback($e, $page, $locale, $variant, $status, $stale, $isError);
            }

            if ($cacheable) {
                $this->cache->put($page, $locale, $url, $rendered);
            }

            if ($stale && $request->isMethod('GET')) {
                $this->stale->put($page, $locale, $variant, $rendered);
            }
        }

        return $this->document->render($rendered, $locale, LocaleDirection::for($locale), $status);
    }

    /**
     * The renderer failed: the last good copy of this page and locale with the status the page asked for;
     * with none, the prerendered 503 (a 404 page: the prerendered 404 when built), and an error template
     * throws so ErrorPageResponder keeps Laravel's own response.
     */
    private function fallback(RendererException $e, string $page, string $locale, string $variant, int $status, bool $stale, bool $isError): Response
    {
        $reason = match (true) {
            $e instanceof RendererUnavailableException => 'unavailable',
            $e instanceof RendererValidationException => 'validation',
            default => 'refused',
        };

        // An unreachable renderer is logged below; a refusal or a props mismatch is a bug worth reporting.
        if ($reason !== 'unavailable') {
            report($e);
        }

        $copy = $stale ? $this->stale->get($page, $locale, $variant) : null;
        $context = ['page' => $page, 'locale' => $locale, 'reason' => $reason, 'message' => $e->getMessage()];

        if ($copy !== null) {
            Log::warning('site.render_fallback', $context + ['served' => 'stale', 'age' => $copy['age'], 'cross_deploy' => $copy['cross_deploy']]);

            return $this->document->render($copy['page'], $locale, LocaleDirection::for($locale), $status);
        }

        if ($isError) {
            $prerendered = $status === 404 ? $this->prerendered('404', 404) : null;
            Log::error('site.render_fallback', $context + ['served' => $prerendered === null ? 'none' : 'prerendered']);

            return $prerendered ?? throw $e;
        }

        Log::error('site.render_fallback', $context + ['served' => 'prerendered']);

        return $this->unavailable();
    }

    public static function locale(): string
    {
        return app()->getLocale() === 'ar' ? 'ar' : 'en';
    }

    /** The page prerendered at build (renderer/prerender.ts): a plain 503 that crawlers retry. */
    private function unavailable(): Response
    {
        $response = $this->prerendered('503', 503) ?? new Response('Service Unavailable', 503, ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store']);
        $response->headers->set('Retry-After', (string) config('renderer.unavailable_retry_after_seconds', 60));

        return $response;
    }

    private function prerendered(string $name, int $status): ?Response
    {
        $path = public_path("build/errors/{$name}.html");

        return is_file($path)
            ? new Response((string) file_get_contents($path), $status, ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store'])
            : null;
    }
}
