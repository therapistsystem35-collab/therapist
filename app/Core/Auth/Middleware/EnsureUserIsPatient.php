<?php

declare(strict_types=1);

namespace App\Core\Auth\Middleware;

use App\Core\Logging\LogRedactor;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsPatient
{
    /**
     * Restrict the patient panel to users with role === 'patient'.
     * Inactive patients are redirected to the central login page.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isPatient()) {
            Log::warning('Auth: unauthorized access attempt', [
                'user_id' => auth()->id(),
                'masked_contact' => LogRedactor::maskContact((string) ($user?->email ?? $user?->phone)),
                'url' => $request->fullUrl(),
                'middleware' => class_basename(static::class),
            ]);

            abort(403, 'Access denied. Patient access only.');
        }

        if (! $user->is_active) {
            Auth::guard('web')->logout();

            // API calls without the SPA origin carry no session (Sanctum stateful applies only to the SPA).
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Your account is inactive. Please contact your therapist.'], 401);
            }

            return redirect('/login')
                ->with('error', 'Your account is inactive. Please contact your therapist.');
        }

        return $next($request);
    }
}
