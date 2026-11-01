<?php

declare(strict_types=1);

namespace App\Core\Auth\Middleware;

use App\Core\Auth\Models\Session as AuthSession;
use App\Core\Auth\Responses\LoginResponse;
use App\Core\Logging\LogRedactor;
use App\Domains\Users\Models\User;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Panel auth: guests go to the central /login, and a suspended account that
 * belongs to this panel is sent back to /login with a message instead of 403.
 */
class FilamentRedirectToLogin
{
    private const IDLE_EXPIRY_MESSAGE = 'Your session expired due to inactivity. Please log in again.';

    public function handle(Request $request, Closure $next, string $panel): Response
    {
        $guard = Auth::guard('web');

        if (! $guard->check()) {
            if (! $request->expectsJson() && $this->looksLikeIdleSessionExpiry($request)) {
                $request->session()->flash('error', self::IDLE_EXPIRY_MESSAGE);
            }

            if ($request->expectsJson()) {
                abort(401);
            }

            if ($request->isMethod('GET')) {
                redirect()->setIntendedUrl($request->fullUrl());
            }

            return redirect('/login');
        }

        $user = $guard->user();

        if ($user instanceof User) {
            $freshUser = User::withTrashed()->find($user->getKey());

            if ($freshUser !== null && $freshUser->trashed()) {
                $guard->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                throw new HttpResponseException(
                    redirect('/login')->with(
                        'error',
                        'This account has been deactivated. Contact your administrator if you need help.',
                    )
                );
            }
        }

        if ($user instanceof User && $user->canAccessPanel($panel)) {
            return $next($request);
        }

        $this->throwIfSuspendedUserShouldSeeLogin($request, $user, $panel);

        $homePath = LoginResponse::redirectPathForUser($user instanceof User ? $user : null);

        if ($homePath !== null && ! $request->is(trim($homePath, '/'))) {
            throw new HttpResponseException(redirect($homePath));
        }

        Log::warning('Auth: unauthorized access attempt', [
            'user_id' => auth()->id(),
            'masked_contact' => $user instanceof User
                ? LogRedactor::maskContact((string) ($user->email ?? $user->phone))
                : null,
            'url' => $request->fullUrl(),
            'middleware' => class_basename(static::class),
        ]);

        abort(403);
    }

    /**
     * Indexed authenticated session (shadow row) present while the guard is
     * guest — payload expired from idle timeout or Redis TTL, not a fresh visit.
     */
    private function looksLikeIdleSessionExpiry(Request $request): bool
    {
        if (! $request->hasSession()) {
            return false;
        }

        $sessionId = $request->session()->getId();

        if ($sessionId === '') {
            return false;
        }

        return AuthSession::query()
            ->where('id', $sessionId)
            ->whereNotNull('user_id')
            ->exists();
    }

    private function throwIfSuspendedUserShouldSeeLogin(Request $request, mixed $user, string $panel): void
    {
        if (! $user instanceof User || $user->is_active) {
            return;
        }

        $wouldHaveAccessIfActive = match ($panel) {
            'physio' => $user->isPhysioTherapist(),
            'admin' => $user->isAdmin(),
            'patient' => $user->isPatient(),
            default => false,
        };

        if (! $wouldHaveAccessIfActive) {
            return;
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        throw new HttpResponseException(
            redirect('/login')->with(
                'error',
                'Your account is suspended. Contact your administrator.'
            )
        );
    }
}
