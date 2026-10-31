<?php

use App\Core\Auth\Responses\LoginResponse;
use App\Core\ExceptionHandling\UncaughtExceptionReporter;
use App\Http\Middleware\PreventSensitiveResponseCaching;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        then: function (): void {
            if (realpath(__DIR__.'/../routes/physio.php') !== false) {
                require __DIR__.'/../routes/physio.php';
            }
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(
            at: '*',
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );

        // Named limiter used by SPA JSON routes (`throttle:api` on web stack).
        $middleware->throttleApi('api');


        // Authenticated users visiting /login (guest route) redirect to their dashboard by role.
        $middleware->redirectUsersTo(function (Request $request): string {
            $path = LoginResponse::redirectPathForUser($request->user());

            return $path ?? '/login';
        });

        $middleware->validateCsrfTokens(except: [
            'csp-violation-report',
            'rum/web-vitals',
            'whish/callback/*',
            'webhooks/twilio/*',
        ]);

        $middleware->append(\App\Http\Middleware\ApplySecurityHeaders::class);

        $middleware->web(prepend: [
            \App\Http\Middleware\ForceHttpsUrls::class,
        ]);

        $middleware->web(append: [
            \App\Http\Middleware\AssignCspNonce::class,
            \App\Http\Middleware\ApplyContentSecurityPolicy::class,
            \App\Http\Middleware\PreventSensitiveResponseCaching::class,
            \App\Core\Auth\Middleware\RejectSoftDeletedAuthenticatedUser::class,
            \App\Core\Auth\Middleware\RejectExpiredTherapistSubscription::class,
            \App\Core\Auth\Middleware\RecordUserLastSeen::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Log every uncaught exception to system_errors. Filtering and try/catch safety live
        // inside the reporter; this callback MUST not throw or alter Laravel's rendering.
        $exceptions->report(function (\Throwable $e): void {
            try {
                app(UncaughtExceptionReporter::class)->report($e);
            } catch (\Throwable) {
                // Silently swallow — reporter must never replace the original exception.
            }
        });

        // Auth middleware throws before the response unwinds to PreventSensitiveResponseCaching.
        $exceptions->respond(function (Response $response, \Throwable $exception, Request $request): Response {
            return app(PreventSensitiveResponseCaching::class)->applyToResponse($request, $response);
        });
    })->create();
