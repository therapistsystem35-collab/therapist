<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Generates a per-request CSP nonce and wires it into Laravel Vite + Livewire.
 *
 * Livewire reads Vite::cspNonce() for script/style tags; Vite @vite entries
 * receive the same nonce. Views use the shared $cspNonce variable.
 */
final class AssignCspNonce
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        view()->share('cspNonce', $nonce);

        return $next($request);
    }
}
