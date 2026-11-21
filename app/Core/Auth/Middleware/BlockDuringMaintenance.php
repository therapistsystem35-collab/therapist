<?php

declare(strict_types=1);

namespace App\Core\Auth\Middleware;

use App\Domains\Settings\Services\MaintenanceModeService;
use App\Domains\Users\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The only maintenance-mode gate for web and API requests. Blocked requests get a 503
 * (HTML maintenance page for browsers, JSON for API); the session is left as is, so a
 * signed-in therapist or patient continues normally once maintenance is off.
 */
final class BlockDuringMaintenance
{
    public function __construct(
        private readonly MaintenanceModeService $maintenance,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($this->maintenance->allowsRequest(
            $request->route()?->getName(),
            $request->path(),
            $user instanceof User ? $user : null,
        )) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'message' => $this->maintenance->blockedMessage(),
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        abort(Response::HTTP_SERVICE_UNAVAILABLE, $this->maintenance->blockedMessage());
    }
}
