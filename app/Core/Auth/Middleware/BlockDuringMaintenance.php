<?php

declare(strict_types=1);

namespace App\Core\Auth\Middleware;

use App\Domains\Settings\Services\MaintenanceModeService;
use App\Domains\Users\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The only maintenance-mode gate for web requests. Runs on the web group (login, Fortify,
 * /livewire/update, /broadcasting/auth, public routes) and on the Physio and Patient panels.
 * Blocked requests get the 503 maintenance page; the session is left as is, so a signed-in
 * therapist or patient continues normally once maintenance is off.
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

        // Livewire shows a non-2xx response in its error modal, so a blocked component call is never silent.
        return response()->view('errors.maintenance', [
            'message' => $this->maintenance->blockedMessage(),
        ], Response::HTTP_SERVICE_UNAVAILABLE);
    }
}
