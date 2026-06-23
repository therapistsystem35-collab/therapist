<?php

declare(strict_types=1);

namespace App\Core\Auth\Middleware;

use App\Domains\Therapists\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class RejectExpiredTherapistSubscription
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && TherapistSubscriptionGuard::isExpired($user)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => TherapistSubscriptionGuard::blockedMessage(),
                ], 401);
            }

            return redirect('/login')->with(
                'error',
                TherapistSubscriptionGuard::blockedMessage(),
            );
        }

        return $next($request);
    }
}
