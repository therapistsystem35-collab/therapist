<?php

declare(strict_types=1);

use App\Core\Security\Actions\VerifyTurnstileTokenAction;
use App\Domains\PatientPortal\Interface\Services\IAccountActivationService;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\Users\Models\User;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Rate-limited visibility into missing-token traffic (Item 1).
 *
 * The action emits a single structured warning per IP per 5-minute window once
 * MISSING_TOKEN_THRESHOLD tokenless attempts arrive — targeting browser-less bots
 * that hit the form directly with no widget token.
 *
 * Rejection behaviour is unchanged: missing token is always immediately rejected
 * with the generic message, regardless of whether the counter has fired.
 */

$threshold  = VerifyTurnstileTokenAction::MISSING_TOKEN_THRESHOLD;
$windowSecs = VerifyTurnstileTokenAction::MISSING_TOKEN_WINDOW_SECONDS;
$defaultIp  = '127.0.0.1';
$rateLimiterKey = 'turnstile:missing-token:' . $defaultIp;
$altIp  = '203.0.113.1';
$altKey = 'turnstile:missing-token:' . $altIp;

beforeEach(function () use ($rateLimiterKey, $altKey): void {
    RateLimiter::clear($rateLimiterKey);
    RateLimiter::clear($altKey);
});

// ─── helpers shared across describes ─────────────────────────────────────────

function missingTokenLoginPost(array $server = []): void
{
    test()->withServerVariables($server)->post(route('login.store'), [
        'email'    => 'x@y.com',
        'password' => 'p',
        // deliberately omitting 'cf-turnstile-response'
    ]);
}

function missingTokenForgotPost(array $server = []): void
{
    test()->withServerVariables($server)->from(route('password.request'))
        ->post(route('password.email'), ['input' => 'x@y.com']);
}

function activationTokenForUser(User $user): string
{
    $url = app(IAccountActivationService::class)->issueActivationUrl($user);

    return (string) str($url)->afterLast('/activate/');
}

function captureThresholdLogs(): array
{
    $captured = [];
    Log::listen(function (MessageLogged $event) use (&$captured): void {
        if ($event->message === 'turnstile.missing_token_threshold') {
            $captured[] = $event;
        }
    });

    return $captured;
}

// ─── threshold and isolation tests ───────────────────────────────────────────

describe('missing-token rate limiter', function () use ($threshold, $rateLimiterKey, $altIp, $altKey): void {

    it('does not log before the threshold is crossed', function () use ($threshold): void {
        $captured = [];
        Log::listen(function (MessageLogged $event) use (&$captured): void {
            if ($event->message === 'turnstile.missing_token_threshold') {
                $captured[] = $event;
            }
        });

        // threshold - 1 = 9 attempts: one short of the alert boundary
        for ($i = 0; $i < $threshold - 1; $i++) {
            missingTokenLoginPost();
        }

        expect($captured)->toHaveCount(0);
    });

    it('logs exactly once on the threshold-crossing attempt', function () use ($threshold): void {
        $captured = [];
        Log::listen(function (MessageLogged $event) use (&$captured): void {
            if ($event->message === 'turnstile.missing_token_threshold') {
                $captured[] = $event;
            }
        });

        for ($i = 0; $i < $threshold; $i++) {
            missingTokenLoginPost();
        }

        expect($captured)->toHaveCount(1);
        expect($captured[0]->level)->toBe('warning');
        expect($captured[0]->context)->toHaveKey('ip');
        expect($captured[0]->context)->toHaveKey('count');
        expect($captured[0]->context['count'])->toBe($threshold);
        expect($captured[0]->context)->not->toHaveKey('token');
        expect($captured[0]->context)->not->toHaveKey('cf-turnstile-response');
    });

    it('does not log again on subsequent attempts within the same window', function () use ($threshold): void {
        // Run threshold attempts silently (capture registered after)
        for ($i = 0; $i < $threshold; $i++) {
            missingTokenLoginPost();
        }

        // Now listen for any additional log entries
        $captured = [];
        Log::listen(function (MessageLogged $event) use (&$captured): void {
            if ($event->message === 'turnstile.missing_token_threshold') {
                $captured[] = $event;
            }
        });

        // Five more attempts in same window — none should trigger a second log row
        for ($i = 0; $i < 5; $i++) {
            missingTokenLoginPost();
        }

        expect($captured)->toHaveCount(0);
    });

    it('rejection behaviour is unchanged — generic message always returned immediately', function (): void {
        // Even the very first missing-token attempt is immediately rejected
        test()->post(route('login.store'), ['email' => 'x@y.com', 'password' => 'p'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', VerifyTurnstileTokenAction::GENERIC_FAILURE_MESSAGE);

        test()->assertGuest();
    });

    it('attempts from a different IP do not contribute to the first IP counter', function () use ($threshold, $altIp): void {
        $captured = [];
        Log::listen(function (MessageLogged $event) use (&$captured): void {
            if ($event->message === 'turnstile.missing_token_threshold') {
                $captured[] = $event;
            }
        });

        // 9 attempts from default IP (127.0.0.1) — just below threshold
        for ($i = 0; $i < $threshold - 1; $i++) {
            missingTokenLoginPost();
        }

        // 10 attempts from a different IP — crosses THAT IP's threshold (fires a log),
        // but must not affect the first IP's counter
        for ($i = 0; $i < $threshold; $i++) {
            missingTokenLoginPost(['REMOTE_ADDR' => $altIp]);
        }

        // The first IP still has only 9 hits — no log from 127.0.0.1
        $firstIpLogs = array_filter($captured, fn ($e) => $e->context['ip'] === '127.0.0.1');
        expect($firstIpLogs)->toHaveCount(0);

        // The second IP crossed threshold — one log entry for it
        $altIpLogs = array_filter($captured, fn ($e) => $e->context['ip'] === $altIp);
        expect(array_values($altIpLogs))->toHaveCount(1);
    });

    it('counter resets after the window expires and a new window starts from zero', function () use ($threshold, $rateLimiterKey): void {
        // Cross the threshold in the current window
        for ($i = 0; $i < $threshold; $i++) {
            missingTokenLoginPost();
        }

        // Simulate TTL expiry by clearing the rate limiter key (same effect as the
        // MISSING_TOKEN_WINDOW_SECONDS TTL elapsing on the Redis key)
        RateLimiter::clear($rateLimiterKey);

        // Now listen — fresh window, 9 attempts should not reach threshold
        $captured = [];
        Log::listen(function (MessageLogged $event) use (&$captured): void {
            if ($event->message === 'turnstile.missing_token_threshold') {
                $captured[] = $event;
            }
        });

        for ($i = 0; $i < $threshold - 1; $i++) {
            missingTokenLoginPost();
        }

        expect($captured)->toHaveCount(0);
    });

    // ─── shared code path: same action fires on all three forms ───────────────

    it('fires on the forgot-password form via the same shared action', function () use ($threshold): void {
        $captured = [];
        Log::listen(function (MessageLogged $event) use (&$captured): void {
            if ($event->message === 'turnstile.missing_token_threshold') {
                $captured[] = $event;
            }
        });

        for ($i = 0; $i < $threshold; $i++) {
            missingTokenForgotPost();
        }

        expect($captured)->toHaveCount(1);
        expect($captured[0]->context)->toHaveKey('ip');
        expect($captured[0]->context['count'])->toBe($threshold);
    });

    it('fires on the activate form via the same shared action', function () use ($threshold): void {
        $user  = User::factory()->patient()->create(['account_claimed_at' => null]);
        $token = activationTokenForUser($user);

        $captured = [];
        Log::listen(function (MessageLogged $event) use (&$captured): void {
            if ($event->message === 'turnstile.missing_token_threshold') {
                $captured[] = $event;
            }
        });

        for ($i = 0; $i < $threshold; $i++) {
            test()->post(route('activate.store', ['token' => $token]), [
                'password'              => 'SecurePass1!',
                'password_confirmation' => 'SecurePass1!',
                // deliberately no 'cf-turnstile-response'
            ]);
        }

        expect($captured)->toHaveCount(1);
        expect($captured[0]->context)->toHaveKey('ip');
        expect($captured[0]->context['count'])->toBe($threshold);
    });
});
