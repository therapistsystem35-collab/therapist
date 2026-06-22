<?php

declare(strict_types=1);

namespace App\Core\Auth\Middleware;

use App\Domains\Users\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class RejectSoftDeletedAuthenticatedUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $userId = Auth::id();

        if ($userId !== null) {
            $user = User::withTrashed()->find($userId);

            if ($user !== null && $user->trashed()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => 'This account has been deactivated.',
                    ], 401);
                }

                return redirect('/login')->with(
                    'error',
                    'This account has been deactivated. Contact your administrator if you need help.',
                );
            }
        }

        return $next($request);
    }
}
