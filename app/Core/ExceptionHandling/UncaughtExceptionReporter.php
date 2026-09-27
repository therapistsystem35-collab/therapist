<?php

declare(strict_types=1);

namespace App\Core\ExceptionHandling;

use App\Core\Logging\LogRedactor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Psy\Exception\BreakException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Logs uncaught exceptions to LogBull so they are observable in the admin
 * observability stack. Registered in `bootstrap/app.php` via
 * `->withExceptions(...)->report(...)`.
 *
 * Hard requirement: a failure inside this reporter MUST never replace or
 * propagate alongside the original exception.
 */
final class UncaughtExceptionReporter
{
    public function report(Throwable $e): void
    {
        try {
            if ($this->shouldSkip($e)) {
                return;
            }

            Log::channel('logbull')->error(
                'exception.uncaught',
                LogRedactor::exceptionContext($e, $this->resolveUrl(), $this->resolveUserId()),
            );
        } catch (Throwable) {
            // Logging MUST NOT mask the original exception or crash request handling.
        }
    }

    private function shouldSkip(Throwable $e): bool
    {
        if ($e instanceof NotFoundHttpException) {
            return true;
        }

        if ($e instanceof AuthenticationException) {
            return true;
        }

        if ($e instanceof ValidationException) {
            return true;
        }

        if ($e instanceof AuthorizationException) {
            return true;
        }

        if ($e instanceof HttpException && $e->getStatusCode() < 500) {
            return true;
        }

        if ($e instanceof BreakException) {
            return true;
        }

        return false;
    }

    private function resolveUrl(): ?string
    {
        try {
            $request = request();
        } catch (Throwable) {
            return null;
        }

        if ($request === null) {
            return null;
        }

        if (! method_exists($request, 'fullUrl')) {
            return null;
        }

        try {
            $url = (string) $request->fullUrl();
        } catch (Throwable) {
            return null;
        }

        return $url !== '' ? $url : null;
    }

    private function resolveUserId(): ?int
    {
        try {
            $id = auth()->id();
        } catch (Throwable) {
            return null;
        }

        return $id !== null ? (int) $id : null;
    }
}
