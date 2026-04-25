<?php

namespace App\Core\Auth\Middleware;

use Filament\Http\Middleware\Authenticate as FilamentAuthenticate;

/**
 * Filament auth middleware that redirects unauthenticated users to the central /login
 * instead of a panel-specific login (auth-first: single entry point).
 */
class FilamentRedirectToLogin extends FilamentAuthenticate
{
    protected function redirectTo($request): ?string
    {
        return url('/login');
    }
}
