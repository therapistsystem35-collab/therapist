<?php

declare(strict_types=1);

namespace App\Core\Auth\Middleware;

use App\Core\Auth\Models\Session as AuthSession;
use App\Core\Auth\Responses\LoginResponse;
use App\Core\Logging\LogRedactor;
use App\Domains\Users\Models\User;
use Closure;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate as FilamentAuthenticate;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Filament auth middleware that redirects unauthenticated users to the central /login
 * instead of a panel-specific login (auth-first: single entry point).
 *
 * Suspended (inactive) accounts are sent back to /login with a message instead of 403,
 * matching Fortify behaviour after credentials are accepted.
 */
class FilamentRedirectToLogin extends FilamentAuthenticate
{
    private const IDLE_EXPIRY_MESSAGE = 'Your session expired due to inactivity. Please log in again.';

    /**
     * @param  array<string>  $guards
     */
    public function handle($request, Closure $next, ...$guards)
    {
        if (
            ! Filament::auth()->check()
            && ! $request->expectsJson()
            && $this->looksLikeIdleSessionExpiry($request)
        ) {
            $request->session()->flash('error', self::IDLE_EXPIRY_MESSAGE);

            if ($request->isMethod('GET')) {
                redirect()->setIntendedUrl($request->fullUrl());
            }

            return redirect('/login');
        }

        return parent::handle($request, $next, ...$guards);
    }

    protected function redirectTo($request): ?string
    {
        return url('/login');
    }

    /**
     * @param  array<string>  $guards
     */
    protected function authenticate($request, array $guards): void
    {
        $guard = Filament::auth();

        if (! $guard->check()) {
            $this->unauthenticated($request, $guards);

            return;
        }

        $this->auth->shouldUse(Filament::getAuthGuard());

        /** @var Model $user */
        $user = $guard->user();

        if ($user instanceof User) {
            $freshUser = User::withTrashed()->find($user->getKey());

            if ($freshUser !== null && $freshUser->trashed()) {
                Auth::guard('web')->logout();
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

        $panel = Filament::getCurrentOrDefaultPanel();

        if ($user instanceof FilamentUser) {
            if (! $user->canAccessPanel($panel)) {
                $this->throwIfSuspendedUserShouldSeeLogin($request, $user, $panel);

                $homePath = LoginResponse::redirectPathForUser(
                    $user instanceof User ? $user : null,
                );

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

            return;
        }

        Log::warning('Auth: unauthorized access attempt', [
            'user_id' => auth()->id(),
            'masked_contact' => $user instanceof User
                ? LogRedactor::maskContact((string) ($user->email ?? $user->phone))
                : null,
            'url' => $request->fullUrl(),
            'middleware' => class_basename(static::class),
        ]);

        abort_if(config('app.env') !== 'local', 403);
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

    private function throwIfSuspendedUserShouldSeeLogin(Request $request, FilamentUser $user, Panel $panel): void
    {
        if (! $user instanceof User) {
            return;
        }

        if ($user->is_active) {
            return;
        }

        $wouldHaveAccessIfActive = match ($panel->getId()) {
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
