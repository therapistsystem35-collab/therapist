<?php

declare(strict_types=1);

namespace App\Core\Auth\Middleware;

use App\Core\Logging\LogRedactor;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsAdmin
{
    /**
     * Restrict panel access to users with role === 'admin'.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isAdmin()) {
            Log::warning('Auth: unauthorized access attempt', [
                'user_id' => auth()->id(),
                'masked_contact' => LogRedactor::maskContact((string) ($user?->email ?? $user?->phone)),
                'url' => $request->fullUrl(),
                'middleware' => class_basename(static::class),
            ]);

            abort(403, 'Access denied. Admin role required.');
        }

        return $next($request);
    }
}
