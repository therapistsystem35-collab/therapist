<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Target of the fallback routes in routes/web.php: a URL no other route matches.
 *
 * Throws NotFoundHttpException so the standard handler renders errors.404 inside the route's
 * middleware pipeline (for GET, with session and auth, so the page can be role-aware).
 *
 * A fallback route matches every path, which would turn Laravel's "path exists, wrong verb" 405
 * into a 404 (the router's alternate-verb check finds the fallback). So before the 404 this does
 * that check itself, skipping fallback routes, and answers exactly as the router would have:
 * 405 with the allowed verbs, or for OPTIONS a 200 with an Allow header.
 */
final class NotFoundFallbackController extends Controller
{
    public function __invoke(Request $request, Router $router): Response
    {
        $allowed = $this->alternateMethods($request, $router);

        if ($allowed !== []) {
            if ($request->isMethod('OPTIONS')) {
                return new Response('', 200, ['Allow' => implode(',', $allowed)]);
            }

            throw new MethodNotAllowedHttpException($allowed, sprintf(
                'The %s method is not supported for route %s. Supported methods: %s.',
                $request->getMethod(),
                $request->path(),
                implode(', ', $allowed),
            ));
        }

        throw new NotFoundHttpException(sprintf('The route %s could not be found.', $request->path()));
    }

    /**
     * @return list<string> the other verbs a real (non-fallback) route accepts for this path
     */
    private function alternateMethods(Request $request, Router $router): array
    {
        $routes = $router->getRoutes();
        $allowed = [];

        foreach (array_diff(Router::$verbs, [$request->getMethod()]) as $method) {
            foreach ($routes->get($method) as $route) {
                if ($route instanceof Route && ! $route->isFallback && $route->matches($request, false)) {
                    $allowed[] = $method;

                    break;
                }
            }
        }

        return $allowed;
    }
}
