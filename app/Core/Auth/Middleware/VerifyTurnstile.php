<?php

declare(strict_types=1);

namespace App\Core\Auth\Middleware;

use App\Core\Security\Actions\VerifyTurnstileTokenAction;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

final class VerifyTurnstile
{
    /**
     * Verify Cloudflare Turnstile on POST /login before Fortify's throttle:login
     * middleware runs (account lockout lives inside that rate limiter).
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! ($request->isMethod('POST') && $request->path() === 'login')) {
            return $next($request);
        }

        try {
            app(VerifyTurnstileTokenAction::class)->execute(
                (string) $request->input('cf-turnstile-response', ''),
                $request->ip(),
            );
        } catch (ValidationException) {
            $message = VerifyTurnstileTokenAction::GENERIC_FAILURE_MESSAGE;

            if ($request->expectsJson()) {
                throw ValidationException::withMessages([
                    'cf-turnstile-response' => [$message],
                ]);
            }

            throw new HttpResponseException(
                redirect('/login')
                    ->withInput($request->only(Fortify::username()))
                    ->with('error', $message),
            );
        }

        return $next($request);
    }
}
