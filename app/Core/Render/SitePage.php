<?php

declare(strict_types=1);

namespace App\Core\Render;

use App\Core\Render\DTO\RenderedPage;
use App\Core\Render\Exceptions\RendererException;
use App\Core\Render\Exceptions\RendererUnavailableException;
use App\Core\Render\Exceptions\RendererValidationException;
use App\Core\Render\Interface\IRenderer;
use App\Core\Render\Support\LocaleDirection;
use App\Domains\PublicIntake\Submissions\Support\ContactFormProtection;
use App\Support\Localization\PublicLocale;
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
 *
 * The contact page is stored only from a clean guest GET (no flash, errors or old input), with its two per-request form values
 * (the session CSRF token and the one-time `_contact_token`) swapped for placeholders; a stored copy gets fresh values when served.
 */
final class SitePage
{
    private const CONTACT = 'marketing.contact';

    private const CSRF_PLACEHOLDER = '__TL_CSRF_TOKEN__';

    private const CONTACT_PLACEHOLDER = '__TL_CONTACT_TOKEN__';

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

        // The contact page is kept only as a clean guest GET (see contactIsClean), with its form tokens as placeholders.
        // Any other page only when it is a plain guest page (an error page, or a cacheable 200).
        $contact = $page === self::CONTACT;
        $stale = $guest && ($contact
            ? $status === 200 && $request->isMethod('GET') && $this->contactIsClean($request, $props)
            : ($isError || ($cache && $status === 200)));
        $variant = $isError ? 'guest' : ($contact ? $request->getPathInfo() : $url);

        $rendered = $cacheable ? $this->cache->get($page, $locale, $url) : null;

        if ($rendered === null) {
            try {
                $rendered = $this->renderer->page($page, $props, $locale);
            } catch (RendererException $e) {
                return $this->fallback($e, $request, $page, $locale, $variant, $status, $stale, $isError);
            }

            if ($cacheable) {
                $this->cache->put($page, $locale, $url, $rendered);
            }

            if ($stale && $request->isMethod('GET')) {
                $this->stale->put($page, $locale, $variant, $contact ? $this->withContactPlaceholders($rendered, $props) : $rendered);
            }
        }

        return $this->document->render($rendered, $locale, LocaleDirection::for($locale), $status);
    }

    /**
     * The renderer failed: the last good copy of this page and locale with the status the page asked for;
     * with none, the prerendered 503 (a 404 page: the prerendered 404 when built), and an error template
     * throws so ErrorPageResponder keeps Laravel's own response.
     */
    private function fallback(RendererException $e, Request $request, string $page, string $locale, string $variant, int $status, bool $stale, bool $isError): Response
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

            $served = $page === self::CONTACT ? $this->withFreshContactTokens($copy['page'], $request) : $copy['page'];

            return $this->document->render($served, $locale, LocaleDirection::for($locale), $status);
        }

        if ($isError) {
            $prerendered = $status === 404 ? $this->prerendered('404', 404) : null;
            Log::error('site.render_fallback', $context + ['served' => $prerendered === null ? 'none' : 'prerendered']);

            return $prerendered ?? throw $e;
        }

        Log::error('site.render_fallback', $context + ['served' => 'prerendered']);

        return $this->unavailable();
    }

    /**
     * Clean = nothing that belongs to one visitor's last post: no flashed errors, success or error message, no old input,
     * and no values, errors or messages in the page props.
     *
     * @param  array<string, mixed>  $props
     */
    private function contactIsClean(Request $request, array $props): bool
    {
        $form = (array) ($props['form'] ?? []);

        foreach (['values', 'errors'] as $key) {
            if ((array) ($form[$key] ?? []) !== []) {
                return false;
            }
        }

        foreach (['success', 'error'] as $key) {
            if (($form[$key] ?? null) !== null) {
                return false;
            }
        }

        if (! $request->hasSession()) {
            return true;
        }

        $session = $request->session();
        $errors = $session->get('errors');

        return $request->old() === []
            && ($errors === null || ! method_exists($errors, 'any') || ! $errors->any())
            && $session->get('contact_success') === null
            && $session->get('contact_error') === null;
    }

    /**
     * @param  array<string, mixed>  $props
     */
    private function withContactPlaceholders(RenderedPage $rendered, array $props): RenderedPage
    {
        $form = (array) ($props['form'] ?? []);
        $pairs = [];

        foreach (['csrfToken' => self::CSRF_PLACEHOLDER, 'token' => self::CONTACT_PLACEHOLDER] as $key => $placeholder) {
            if (is_string($form[$key] ?? null) && $form[$key] !== '') {
                $pairs[$form[$key]] = $placeholder;
            }
        }

        return new RenderedPage(
            html: strtr($rendered->html, $pairs),
            locale: $rendered->locale,
            dir: $rendered->dir,
            head: strtr($rendered->head, $pairs),
            body: strtr($rendered->body, $pairs),
            assets: $rendered->assets,
            htmlDir: $rendered->htmlDir,
            bodyClass: $rendered->bodyClass,
        );
    }

    /** A stored contact page with this request's session CSRF token and a fresh one-time form token, as ContactPageProps issues them. */
    private function withFreshContactTokens(RenderedPage $stored, Request $request): RenderedPage
    {
        $pairs = [
            self::CSRF_PLACEHOLDER => $request->hasSession() ? (string) $request->session()->token() : '',
            self::CONTACT_PLACEHOLDER => $request->hasSession() ? app(ContactFormProtection::class)->issue($request) : '',
        ];

        return new RenderedPage(
            html: strtr($stored->html, $pairs),
            locale: $stored->locale,
            dir: $stored->dir,
            head: strtr($stored->head, $pairs),
            body: strtr($stored->body, $pairs),
            assets: $stored->assets,
            htmlDir: $stored->htmlDir,
            bodyClass: $stored->bodyClass,
        );
    }

    public static function locale(): string
    {
        return PublicLocale::normalize(app()->getLocale());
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
