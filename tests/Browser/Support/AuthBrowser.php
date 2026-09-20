<?php

declare(strict_types=1);

namespace Tests\Browser\Support;

use App\Core\Auth\Responses\LoginResponse;
use App\Domains\Users\Models\User;

/**
 * Browser helper: authenticate via the real /login UI (not actingAs).
 */
final class AuthBrowser
{
    /**
     * Open /login, unlock Turnstile for the testing stack, then sign in.
     */
    public static function loginAs(User $user, string $password = 'password'): mixed
    {
        $identifier = (string) ($user->email ?? $user->phone ?? '');

        $page = visit('/login');

        $page->assertPresent('#email')
            ->assertPresent('#password');

        self::prepareLoginForm($page);

        $page->fill('#email', $identifier)
            ->fill('#password', $password)
            ->click('#loginBtn');

        return $page;
    }

    /**
     * Login and assert the user lands on their panel path.
     */
    public static function loginToDashboard(User $user, string $password = 'password'): mixed
    {
        $page = self::loginAs($user, $password);
        $page->assertPathIs(self::expectedDashboardPath($user));
        self::dismissPhysioDailyBriefingIfOpen($page, $user);

        return $page;
    }

    /**
     * Auto-open daily briefing covers panel content on desktop and races navigation.
     * Dismiss it after physio login so smoke asserts see the destination page.
     */
    public static function dismissPhysioDailyBriefingIfOpen(mixed $page, User $user): void
    {
        if (! $user->isPhysioTherapist()) {
            return;
        }

        $page->resize(1280, 900);
        $page->wait(0.6);

        $page->script(<<<'JS'
            (() => {
                const gotIt = document.querySelector('.physio-daily-briefing__got-it');
                if (gotIt) {
                    gotIt.click();
                    return;
                }
                const closeBtn = document.querySelector('.physio-daily-briefing__close');
                if (closeBtn) {
                    closeBtn.click();
                }
            })()
        JS);

        $page->wait(0.4);
    }

    /**
     * Expected panel path after a successful login for this user.
     */
    public static function expectedDashboardPath(User $user): string
    {
        return LoginResponse::redirectPathForUser($user) ?? '/login';
    }

    /**
     * Cloudflare widget may not populate a token inside Pest's browser (CDN/network).
     * Feature/Browser TestCase mocks ITurnstileService to accept any non-empty token —
     * inject that token and unlock submit the same way the widget success callback would.
     */
    public static function prepareLoginForm(mixed $page): void
    {
        $page->script(<<<'JS'
            (() => {
                const form = document.getElementById('loginForm')
                    || document.querySelector('form.login-form')
                    || document.querySelector('form');
                if (!form) {
                    return;
                }

                let input = form.querySelector('[name="cf-turnstile-response"]');
                if (!input) {
                    input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'cf-turnstile-response';
                    form.appendChild(input);
                }
                input.value = 'test-turnstile-token';

                const btn = document.getElementById('loginBtn')
                    || form.querySelector('button[type="submit"]');
                if (btn) {
                    btn.disabled = false;
                }
            })()
        JS);
    }
}
