<?php

declare(strict_types=1);

namespace App\Core\Auth\Middleware;

use App\Core\Logging\LogRedactor;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsPhysioTherapist
{
    /**
     * Restrict panel to therapists whose profile type is Physical Therapist.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isPhysioTherapist()) {
            Log::warning('Auth: unauthorized access attempt', [
                'user_id' => auth()->id(),
                'masked_contact' => LogRedactor::maskContact((string) ($user?->email ?? $user?->phone)),
                'url' => $request->fullUrl(),
                'middleware' => class_basename(static::class),
            ]);

            abort(403, 'Access denied. Physio therapist access only.');
        }

        if (! $user->is_active) {
            Auth::guard('web')->logout();

            // API calls without the SPA origin carry no session (Sanctum stateful applies only to the SPA).
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Your account is suspended. Contact your administrator.'], 401);
            }

            return redirect('/login')
                ->with('error', 'Your account is suspended. Contact your administrator.');
        }

        if (TherapistSubscriptionGuard::isLockedOut($user)) {
            if (TherapistSubscriptionGuard::isAllowlistedWhenLockedOut($request)) {
                return $next($request);
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => TherapistSubscriptionGuard::blockedMessage(),
                ], 403);
            }

            return redirect(TherapistSubscriptionGuard::subscriptionPath())
                ->with('error', TherapistSubscriptionGuard::blockedMessage());
        }

        return $next($request);
    }
}
