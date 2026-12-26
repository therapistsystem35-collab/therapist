<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Public booking stays a normal redirect for browsers. A JSON client (the React booking flow) gets the next
 * screen in the same answer, with `url` to show in the address bar: one round trip per step instead of a
 * redirect and a second request. The errors and typed answers a step flashed are shown on that screen and
 * then dropped, as the redirect's next request would have done.
 *
 * Only a booking screen (a GET route named booking.public.* or booking.manage.*) is rendered in place. Any
 * other target, a permanent move (301) or an outside address answers `{redirect}` for the client to follow.
 * It runs inside the session and locale middleware of its route group.
 */
final class BookingJsonRedirect
{
    /** A step may answer a redirect to a screen that itself redirects (the first step that still lacks something). */
    private const int MAX_FOLLOWS = 3;

    public function __construct(
        private readonly Router $router,
        private readonly Container $container,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->expectsJson() || ! $response instanceof RedirectResponse) {
            return $response;
        }

        for ($follows = 0; $follows < self::MAX_FOLLOWS; $follows++) {
            $target = $response->getTargetUrl();

            if ($this->isExternal($request, $target)) {
                return new JsonResponse(['redirect' => $target, 'external' => true]);
            }

            $url = $this->localUrl($target);
            $route = $response->getStatusCode() === 301 ? null : $this->screenRoute($url);

            if ($route === null) {
                return new JsonResponse(['redirect' => $url], $response->getStatusCode() === 301 ? 301 : 200);
            }

            $response = $this->render($request, $route, $url);

            if (! $response instanceof RedirectResponse) {
                return $this->withUrl($response, $url);
            }
        }

        return new JsonResponse(['redirect' => $this->localUrl($response->getTargetUrl())]);
    }

    private function isExternal(Request $request, string $target): bool
    {
        $host = parse_url($target, PHP_URL_HOST);
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);

        return is_string($host) && $host !== '' && $host !== $request->getHost() && $host !== $appHost;
    }

    /** The path and query of a same-site address. */
    private function localUrl(string $target): string
    {
        $path = parse_url($target, PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? $path : '/';
        $query = parse_url($target, PHP_URL_QUERY);

        return $path.(is_string($query) && $query !== '' ? '?'.$query : '');
    }

    /** The booking screen route an address opens, or null when it is anything else. */
    private function screenRoute(string $url): ?Route
    {
        try {
            $route = $this->router->getRoutes()->match(Request::create($url, 'GET'));
        } catch (HttpException) {
            return null;
        }

        $name = (string) $route->getName();

        return str_starts_with($name, 'booking.public.') || str_starts_with($name, 'booking.manage.') ? $route : null;
    }

    /**
     * Runs the screen's controller action for a GET of `$url` in this request, with the same session, and
     * drops what the step flashed once the screen has read it. The route's middleware is not run again: this
     * request already passed it (locale, throttle, private headers).
     */
    private function render(Request $request, Route $route, string $url): Response
    {
        $get = Request::create($url, 'GET', [], $request->cookies->all(), [], $request->server->all());
        $get->headers->replace($request->headers->all());
        $get->setLaravelSession($request->session());
        $get->setRouteResolver(static fn (): Route => $route);
        $route->bind($get);

        $this->container->instance('request', $get);

        try {
            $response = $this->router->prepareResponse($get, $route->run());
        } catch (HttpResponseException $exception) {
            $response = $exception->getResponse();
        } finally {
            $this->container->instance('request', $request);
        }

        $session = $request->session();
        $flashed = (array) $session->get('_flash.new', []);
        $session->forget($flashed);
        $session->put('_flash.new', []);

        return $response;
    }

    private function withUrl(Response $response, string $url): Response
    {
        if (! $response instanceof JsonResponse) {
            return $response;
        }

        $data = $response->getData(true);

        if (! is_array($data) || ! array_key_exists('screen', $data)) {
            return $response;
        }

        return $response->setData([...$data, 'url' => $url]);
    }
}
