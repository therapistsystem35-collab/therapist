<?php

declare(strict_types=1);

namespace App\Core\Auth\Middleware;

use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RejectExpiredTherapistSubscription
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! TherapistSubscriptionGuard::isLockedOut($user)) {
            return $next($request);
        }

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
}
