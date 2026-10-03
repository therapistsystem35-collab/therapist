<?php

declare(strict_types=1);

namespace Tests\Browser\Support;

use App\Core\Auth\Responses\LoginResponse;
use App\Domains\Therapists\Services\DailyBriefingSeenStore;
use App\Domains\Users\Models\User;

/**
 * Browser helper: authenticate for journeys.
 *
 * - {@see loginAs} / {@see loginToDashboard} exercise the real /login UI (auth coverage).
 * - {@see authenticateAs} / {@see openAs} / {@see openDashboard} use Pest Browser's
 *   in-process actingAs (same isolation, no repeated UI login) — preferred for setup.
 */
final class AuthBrowser
{
    /**
     * Authenticate the browser HTTP kernel as this user without visiting /login.
     * Marks the physio daily briefing as seen so panel pages are not blocked.
     */
    public static function authenticateAs(User $user): void
    {
        if ($user->isPhysioTherapist()) {
            app(DailyBriefingSeenStore::class)->markSeenToday((int) $user->id);
        }

        test()->actingAs($user);
    }

    /**
     * Session-auth, then open a path (skips /login UI).
     */
    public static function openAs(User $user, string $path): mixed
    {
        self::authenticateAs($user);

        $page = visit($path);
        $page->resize(1280, 900);

        return $page;
    }

    /**
     * Session-auth and open the user's panel dashboard.
     */
    public static function openDashboard(User $user): mixed
    {
        return self::openAs($user, self::expectedDashboardPath($user));
    }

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
     * UI login and assert the user lands on their panel path.
     * Use for auth-routing coverage only — prefer {@see openDashboard} elsewhere.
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
     * Dismiss it after physio UI login so smoke asserts see the destination page.
     */
    public static function dismissPhysioDailyBriefingIfOpen(mixed $page, User $user): void
    {
        if (! $user->isPhysioTherapist()) {
            return;
        }

        $page->resize(1280, 900);

        // Prefer waiting for either the briefing controls or the panel shell, not a sleep.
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

        // Briefing close animation is ~280ms when present; assertPathIs already passed.
        // Only wait when the overlay is still in the DOM after the click attempt.
        $stillOpen = (bool) $page->script(<<<'JS'
            (() => {
                const panel = document.querySelector('.physio-daily-briefing__panel');
                if (!panel) return false;
                const style = window.getComputedStyle(panel);
                return style.display !== 'none' && style.visibility !== 'hidden';
            })()
        JS);

        if ($stillOpen) {
            $page->wait(0.35);
            $page->script(<<<'JS'
                (() => {
                    const gotIt = document.querySelector('.physio-daily-briefing__got-it');
                    if (gotIt) gotIt.click();
                    const closeBtn = document.querySelector('.physio-daily-briefing__close');
                    if (closeBtn) closeBtn.click();
                })()
            JS);
        }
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
