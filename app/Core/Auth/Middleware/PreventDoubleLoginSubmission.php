<?php

declare(strict_types=1);

namespace App\Core\Auth\Middleware;

use App\Core\Auth\Services\LoginIdempotency;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PreventDoubleLoginSubmission
{
    /**
     * Prevent duplicate POST /login submissions within the idempotency window.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! ($request->isMethod('POST') && $request->path() === 'login')) {
            return $next($request);
        }

        if (LoginIdempotency::isDuplicate($request)) {
            return back()
                ->withInput(['email' => (string) $request->input('email')])
                ->withErrors(['email' => 'Your request is already being processed. Please wait.']);
        }

        return $next($request);
    }
}
