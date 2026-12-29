<?php

use App\Core\Auth\Middleware\BlockDuringMaintenance;
use App\Core\Auth\Middleware\RecordUserLastSeen;
use App\Core\Auth\Middleware\RejectExpiredTherapistSubscription;
use App\Core\Auth\Middleware\RejectSoftDeletedAuthenticatedUser;
use App\Core\Auth\Responses\LoginResponse;
use App\Core\ExceptionHandling\UncaughtExceptionReporter;
use App\Http\Errors\ErrorPageResponder;
use App\Http\Middleware\ApplyContentSecurityPolicy;
use App\Http\Middleware\ApplyLocaleFromCookie;
use App\Http\Middleware\ApplySecurityHeaders;
use App\Http\Middleware\AssignCspNonce;
use App\Http\Middleware\BookingPublicPage;
use App\Http\Middleware\ForceHttpsUrls;
use App\Http\Middleware\PreventSensitiveResponseCaching;
use App\Http\Middleware\PrivatePageHeaders;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        // JSON API for the React SPA: Sanctum stateful, same session as the panels.
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        then: function (): void {
            // One route file per area, in the same `web` group as web.php.
            Route::middleware('web')->group(__DIR__.'/../routes/site.php');
            Route::middleware('web')->group(__DIR__.'/../routes/blog.php');
            Route::middleware('web')->group(__DIR__.'/../routes/booking.php');

            Route::middleware('web')->group(__DIR__.'/../routes/panels.php');

            if (realpath(__DIR__.'/../routes/physio.php') !== false) {
                require __DIR__.'/../routes/physio.php';
            }
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // No `at:` here: TrustProxies reads config/trustedproxy.php (Cloudflare edges and private ranges,
        // TRUSTED_PROXIES to override), never every peer.
        $middleware->trustProxies(
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );

        // Authenticated users visiting /login (guest route) redirect to their dashboard by role.
        $middleware->redirectUsersTo(function (Request $request): string {
            $path = LoginResponse::redirectPathForUser($request->user());

            return $path ?? '/login';
        });

        $middleware->validateCsrfTokens(except: [
            'csp-violation-report',
            'rum/web-vitals',
            'whish/callback/*',
            'webhooks/meta/whatsapp',
        ]);

        $middleware->append(ApplySecurityHeaders::class);

        // The booking feature flag 404 runs before any route throttle, so a disabled link costs nothing.
        // Without this the priority sort moves `throttle` ahead of BookingPublicPage whatever the route lists.
        $middleware->prependToPriorityList(
            before: ThrottleRequests::class,
            prepend: BookingPublicPage::class,
        );

        // Private pages keep noindex, no-referrer and no-store on the route throttle's 429 too.
        $middleware->prependToPriorityList(
            before: ThrottleRequests::class,
            prepend: PrivatePageHeaders::class,
        );

        // Keep the locale cookie reader ahead of BookingPublicPage in the priority sort, else it runs last and resets the locale.
        $middleware->appendToPriorityList(
            after: EncryptCookies::class,
            append: ApplyLocaleFromCookie::class,
        );

        $middleware->web(prepend: [
            ForceHttpsUrls::class,
        ]);

        // React SPA: requests from APP_URL / SANCTUM_STATEFUL_DOMAINS get session cookies + CSRF, so the
        // The web login session works on /api/* (Sanctum stateful mode, no tokens).
        $middleware->statefulApi();

        $middleware->api(append: [
            ApplyLocaleFromCookie::class,
            PreventSensitiveResponseCaching::class,
            RejectSoftDeletedAuthenticatedUser::class,
            BlockDuringMaintenance::class,
            RecordUserLastSeen::class,
        ]);

        $middleware->web(append: [
            ApplyLocaleFromCookie::class,
            AssignCspNonce::class,
            ApplyContentSecurityPolicy::class,
            PreventSensitiveResponseCaching::class,
            RejectSoftDeletedAuthenticatedUser::class,
            BlockDuringMaintenance::class,
            RejectExpiredTherapistSubscription::class,
            RecordUserLastSeen::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A patient's booking code (HUS-90) is a secret like a password: never flashed back after an error.
        $exceptions->dontFlash(['booking_code']);

        // Log every uncaught exception to system_errors. Filtering and try/catch safety live
        // inside the reporter; this callback MUST not throw or alter Laravel's rendering.
        $exceptions->report(function (Throwable $e): void {
            try {
                app(UncaughtExceptionReporter::class)->report($e);
            } catch (Throwable) {
                // Silently swallow — reporter must never replace the original exception.
            }
        });

        // JSON/XHR callers never see Laravel's raw "CSRF token mismatch." text.
        $exceptions->render(function (TokenMismatchException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => __('errors.pages.page_expired.message')], 419);
            }

            return null;
        });

        // HTML error pages are React :ErrorPageResponder swaps Laravel's page for errors.{code}
        // or the prerendered 5xx page. Auth middleware throws before the response unwinds to
        // PreventSensitiveResponseCaching, so it runs here too.
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            $response = app(ErrorPageResponder::class)->respond($request, $response, $exception);

            return app(PreventSensitiveResponseCaching::class)->applyToResponse($request, $response);
        });
    })->create();
