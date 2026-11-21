<?php

declare(strict_types=1);

namespace App\Http\Errors;

use App\Core\Auth\Responses\LoginResponse;
use App\Core\ErrorPages\NotFoundPageContext;
use App\Core\Render\SitePage;
use App\Http\Resources\Site\Marketing\MarketingSeo;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * The HTML error pages.
 *
 * Runs on every response Laravel's exception handler builds (bootstrap/app.php `respond`).
 * 400, 401, 402, 403, 404, 405, 410, 413, 419 and 429 become the React page `errors.{code}` through SitePage.
 * Any other 5xx becomes the page prerendered at build, public/build/errors/{500|503}.html, served
 * as it is: it has no script and needs no database or renderer, so it also serves `php artisan down` (503).
 * JSON and API responses, redirects, non-HTML responses, the debug page and responses the app built
 * itself (HttpResponseException, Responsable or self-rendering exceptions) are left alone.
 * Other 4xx codes keep Laravel's own page. Building an error page must never fail the request:
 * on any error the original response goes out.
 */
final class ErrorPageResponder
{
    /** Statuses with their own server-rendered page. */
    public const array PAGE_STATUSES = [400, 401, 402, 403, 404, 405, 410, 413, 419, 429];

    /** Headers of the original response that describe the error (Retry-After, WWW-Authenticate, …). */
    private const array REPLACED_HEADERS = ['content-type', 'content-length', 'set-cookie'];

    public function respond(Request $request, Response $response, Throwable $exception): Response
    {
        if ($this->builtByTheApp($exception)) {
            return $response;
        }

        try {
            return $this->errorPage($request, $response) ?? $response;
        } catch (Throwable $failure) {
            report($failure);

            return $response;
        }
    }

    private function errorPage(Request $request, Response $response): ?Response
    {
        if (! $this->isHtmlErrorResponse($request, $response)) {
            return null;
        }

        $status = $response->getStatusCode();

        if (in_array($status, self::PAGE_STATUSES, true)) {
            return $this->withOriginalHeaders(
                SitePage::make("errors.{$status}", $this->props($request, $status), $status, cache: false),
                $response,
            );
        }

        if ($status >= 500 && ! config('app.debug')) {
            $page = $this->prerendered($status === 503 ? '503' : '500', $status);

            return $page === null ? null : $this->withOriginalHeaders($page, $response);
        }

        return null;
    }

    /**
     * A response the app made on purpose (a throttle's own 429 page, an exception that renders
     * itself) goes out as it is; only Laravel's generic error pages are replaced.
     */
    private function builtByTheApp(Throwable $exception): bool
    {
        return $exception instanceof HttpResponseException
            || $exception instanceof Responsable
            || method_exists($exception, 'render');
    }

    private function isHtmlErrorResponse(Request $request, Response $response): bool
    {
        return $response->getStatusCode() >= 400
            && ! $response instanceof RedirectResponse
            && ! $request->expectsJson()
            && ! $request->is('api/*')
            && str_contains(strtolower((string) $response->headers->get('Content-Type', 'text/html')), 'text/html');
    }

    /**
     * Props for resources/js/site/errors/schema.ts (the 404: errors/notFound/schema.ts).
     *
     * @return array<string, mixed>
     */
    private function props(Request $request, int $status): array
    {
        // The 404 is production's own page: its props come from NotFoundPageContext and config/not_found_page.php.
        if ($status === 404) {
            return [...NotFoundPageContext::resolve($request)->toProps(), 'icons' => MarketingSeo::icons()];
        }

        $user = $this->user($request);
        $homePath = $user instanceof User ? LoginResponse::redirectPathForUser($user) : null;

        return [
            'code' => (string) $status,
            'appName' => (string) config('app.name', 'TheraLink'),
            'signedIn' => $user instanceof User,
            'homePath' => $homePath !== null ? url($homePath) : null,
            'logoutUrl' => route('logout'),
            'csrfToken' => $request->hasSession() ? $request->session()->token() : null,
            'loginUrl' => url('/login'),
            'currentUrl' => $request->url(),
            'retryUrl' => $request->fullUrlWithQuery(['retry' => time()]),
            'icons' => MarketingSeo::icons(),
        ];
    }

    /** A 404 on an unknown URL runs no route middleware, so there may be no session to read a user from. */
    private function user(Request $request): ?User
    {
        if (! $request->hasSession()) {
            return null;
        }

        $user = $request->user();

        return $user instanceof User ? $user : null;
    }

    private function prerendered(string $page, int $status): ?Response
    {
        $path = public_path("build/errors/{$page}.html");

        if (! is_file($path)) {
            return null;
        }

        return response((string) file_get_contents($path), $status, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    private function withOriginalHeaders(Response $page, Response $original): Response
    {
        foreach ($original->headers->all() as $name => $values) {
            if (! in_array(strtolower($name), self::REPLACED_HEADERS, true)) {
                $page->headers->set($name, $values);
            }
        }

        foreach ($original->headers->getCookies() as $cookie) {
            $page->headers->setCookie($cookie);
        }

        return $page;
    }
}
