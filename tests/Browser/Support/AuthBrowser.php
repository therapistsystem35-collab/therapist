<?php

declare(strict_types=1);

namespace Tests\Browser\Support;

use App\Core\Auth\Responses\LoginResponse;
use App\Domains\Users\Models\User;
use Pest\Browser\Api\Webpage;

/**
 * Browser helper: authenticate via the real /login UI (not actingAs).
 */
final class AuthBrowser
{
    /**
     * Submit the Fortify login form and wait for a post-login URL or error.
     */
    public static function loginAs(User $user, string $password = 'password'): Webpage
    {
        $email = (string) ($user->email ?? $user->phone ?? '');

        $page = visit('/login');

        $page->assertPresent('#email')
            ->assertPresent('#password')
            ->fill('#email', $email)
            ->fill('#password', $password)
            ->click('#loginBtn');

        return $page;
    }

    /**
     * Expected panel path after a successful login for this user.
     */
    public static function expectedDashboardPath(User $user): string
    {
        return LoginResponse::redirectPathForUser($user) ?? '/login';
    }
}
