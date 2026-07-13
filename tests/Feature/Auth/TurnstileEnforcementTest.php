<?php

declare(strict_types=1);

use App\Core\Auth\Services\LoginAttemptService;
use App\Core\Security\Actions\VerifyTurnstileTokenAction;
use App\Core\Security\Interface\Services\ITurnstileService;
use App\Core\Security\Services\TurnstileService;
use App\Domains\PatientPortal\Interface\Services\IAccountActivationService;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Notifications\Auth\ResetPasswordNotification;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function (): void {
    RateLimiter::clear('login-ip:127.0.0.1');
});

function bindRealTurnstileService(): void
{
    app()->bind(
        ITurnstileService::class,
        TurnstileService::class,
    );
}

function fakeCloudflareSiteverify(bool $success): void
{
    Http::fake([
        'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
            'success' => $success,
            'error-codes' => $success ? [] : ['invalid-input-response'],
        ]),
    ]);

    config(['services.turnstile.secret_key' => 'test-secret']);
}

function fakeCloudflareSiteverifyWithError(string $errorCode): void
{
    Http::fake([
        'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
            'success' => false,
            'error-codes' => [$errorCode],
        ]),
    ]);

    config(['services.turnstile.secret_key' => 'test-secret']);
}

function fakeCloudflareSiteverifyTimeout(): void
{
    Http::fake([
        'https://challenges.cloudflare.com/turnstile/v0/siteverify' => function (): never {
            throw new ConnectionException('Connection timed out');
        },
    ]);

    config(['services.turnstile.secret_key' => 'test-secret']);
}

function activationTokenFor(User $user): string
{
    $url = app(IAccountActivationService::class)->issueActivationUrl($user);

    return (string) str($url)->afterLast('/activate/');
}

describe('login', function (): void {
    it('rejects login when cf-turnstile-response is missing before credentials are checked', function (): void {
        $user = User::factory()->create();

        $response = test()->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', VerifyTurnstileTokenAction::GENERIC_FAILURE_MESSAGE);

        test()->assertGuest();
        expect($user->fresh()->login_attempts)->toBe(0);
    });

    it('rejects login when cf-turnstile-response is an empty string before credentials are checked', function (): void {
        $user = User::factory()->create();

        $response = test()->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
            'cf-turnstile-response' => '',
        ]);

        $response
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', VerifyTurnstileTokenAction::GENERIC_FAILURE_MESSAGE);

        test()->assertGuest();
        expect($user->fresh()->login_attempts)->toBe(0);
    });

    it('rejects login when Cloudflare siteverify rejects the token via the real service', function (): void {
        bindRealTurnstileService();
        fakeCloudflareSiteverify(success: false);

        $user = User::factory()->create([
            'login_attempts' => LoginAttemptService::MAX_ATTEMPTS_STAGE1 - 1,
        ]);

        $response = test()->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
            'cf-turnstile-response' => 'garbage-token-from-attacker',
        ]);

        $response
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', VerifyTurnstileTokenAction::GENERIC_FAILURE_MESSAGE);

        test()->assertGuest();
        expect($user->fresh()->login_attempts)->toBe(LoginAttemptService::MAX_ATTEMPTS_STAGE1 - 1);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://challenges.cloudflare.com/turnstile/v0/siteverify');
    });

    it('allows login when Cloudflare siteverify accepts the token via the real service', function (): void {
        bindRealTurnstileService();
        fakeCloudflareSiteverify(success: true);

        $user = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $response = test()->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
            'cf-turnstile-response' => 'cloudflare-valid-token',
        ]);

        $response->assertRedirect('/physio-dashboard');
        test()->assertAuthenticatedAs($user);
    });
});

describe('forgot password', function (): void {
    it('rejects forgot-password when cf-turnstile-response is missing before recovery runs', function (): void {
        Notification::fake();

        $response = test()->from(route('password.request'))
            ->post(route('password.email'), [
                'input' => 'someone@theralink.test',
            ]);

        $response
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('error', VerifyTurnstileTokenAction::GENERIC_FAILURE_MESSAGE)
            ->assertSessionMissing('password_reset_user_id');

        Notification::assertNothingSent();
    });

    it('rejects forgot-password when cf-turnstile-response is an empty string before recovery runs', function (): void {
        Notification::fake();

        $response = test()->from(route('password.request'))
            ->post(route('password.email'), [
                'input' => 'someone@theralink.test',
                'cf-turnstile-response' => '',
            ]);

        $response
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('error', VerifyTurnstileTokenAction::GENERIC_FAILURE_MESSAGE)
            ->assertSessionMissing('password_reset_user_id');

        Notification::assertNothingSent();
    });

    it('rejects forgot-password when Cloudflare siteverify rejects the token via the real service', function (): void {
        bindRealTurnstileService();
        fakeCloudflareSiteverify(success: false);
        Notification::fake();

        $user = User::factory()->create([
            'account_claimed_at' => now(),
        ]);

        $response = test()->from(route('password.request'))
            ->post(route('password.email'), [
                'input' => $user->email,
                'cf-turnstile-response' => 'garbage-token-from-attacker',
            ]);

        $response
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('error', VerifyTurnstileTokenAction::GENERIC_FAILURE_MESSAGE)
            ->assertSessionMissing('password_reset_user_id');

        Notification::assertNothingSent();
        expect($user->fresh()->otp_code)->toBeNull();

        Http::assertSent(fn ($request): bool => $request->url() === 'https://challenges.cloudflare.com/turnstile/v0/siteverify');
    });

    it('allows forgot-password when Cloudflare siteverify accepts the token via the real service', function (): void {
        bindRealTurnstileService();
        fakeCloudflareSiteverify(success: true);
        Notification::fake();

        $user = User::factory()->create([
            'account_claimed_at' => now(),
        ]);

        $response = test()->from(route('password.request'))
            ->post(route('password.email'), [
                'input' => $user->email,
                'cf-turnstile-response' => 'cloudflare-valid-token',
            ]);

        $response
            ->assertRedirect(route('password.otp.show'))
            ->assertSessionHas('status', 'If an account exists, a code has been sent.');

        Notification::assertSentTo($user, ResetPasswordNotification::class);
    });
});

describe('activate account', function (): void {
    it('rejects activation when cf-turnstile-response is missing before password is set', function (): void {
        $user = User::factory()->patient()->create([
            'account_claimed_at' => null,
        ]);

        $originalPasswordHash = (string) $user->password;
        $token = activationTokenFor($user);

        $response = test()->post(route('activate.store', ['token' => $token]), [
            'password' => 'SecurePass1!',
            'password_confirmation' => 'SecurePass1!',
        ]);

        $response->assertOk();
        expect($response->getContent())->toContain(VerifyTurnstileTokenAction::GENERIC_FAILURE_MESSAGE);

        expect($user->fresh()->password)->toBe($originalPasswordHash);
        expect(AccountActivationToken::query()->where('user_id', $user->id)->first()?->consumed_at)->toBeNull();
    });

    it('rejects activation when cf-turnstile-response is an empty string before password is set', function (): void {
        $user = User::factory()->patient()->create([
            'account_claimed_at' => null,
        ]);

        $originalPasswordHash = (string) $user->password;
        $token = activationTokenFor($user);

        $response = test()->post(route('activate.store', ['token' => $token]), [
            'password' => 'SecurePass1!',
            'password_confirmation' => 'SecurePass1!',
            'cf-turnstile-response' => '',
        ]);

        $response->assertOk();
        expect($response->getContent())->toContain(VerifyTurnstileTokenAction::GENERIC_FAILURE_MESSAGE);

        expect($user->fresh()->password)->toBe($originalPasswordHash);
        expect(AccountActivationToken::query()->where('user_id', $user->id)->first()?->consumed_at)->toBeNull();
    });

    it('rejects activation when Cloudflare siteverify rejects the token via the real service', function (): void {
        bindRealTurnstileService();
        fakeCloudflareSiteverify(success: false);

        $user = User::factory()->patient()->create([
            'account_claimed_at' => null,
        ]);

        $originalPasswordHash = (string) $user->password;
        $token = activationTokenFor($user);

        $response = test()->post(route('activate.store', ['token' => $token]), [
            'password' => 'SecurePass1!',
            'password_confirmation' => 'SecurePass1!',
            'cf-turnstile-response' => 'garbage-token-from-attacker',
        ]);

        $response->assertOk();
        expect($response->getContent())->toContain(VerifyTurnstileTokenAction::GENERIC_FAILURE_MESSAGE);

        expect($user->fresh()->password)->toBe($originalPasswordHash);
        expect(AccountActivationToken::query()->where('user_id', $user->id)->first()?->consumed_at)->toBeNull();

        Http::assertSent(fn ($request): bool => $request->url() === 'https://challenges.cloudflare.com/turnstile/v0/siteverify');
    });

    it('allows activation when Cloudflare siteverify accepts the token via the real service', function (): void {
        bindRealTurnstileService();
        fakeCloudflareSiteverify(success: true);

        $user = User::factory()->patient()->create([
            'account_claimed_at' => null,
        ]);

        $token = activationTokenFor($user);

        $response = test()->post(route('activate.store', ['token' => $token]), [
            'password' => 'SecurePass1!',
            'password_confirmation' => 'SecurePass1!',
            'cf-turnstile-response' => 'cloudflare-valid-token',
        ]);

        $response
            ->assertRedirect('/login')
            ->assertSessionHas('status', 'Your account is set up — log in to continue');

        expect(Hash::check('SecurePass1!', (string) $user->fresh()->password))->toBeTrue();
        expect(AccountActivationToken::query()->where('user_id', $user->id)->first()?->consumed_at)->not->toBeNull();
    });
});

// ─── Scenario 4: timeout-or-duplicate error code ──────────────────────────────
describe('scenario 4 — expired or replayed token (timeout-or-duplicate)', function (): void {
    it('rejects login when siteverify returns timeout-or-duplicate', function (): void {
        bindRealTurnstileService();
        fakeCloudflareSiteverifyWithError('timeout-or-duplicate');

        $user = User::factory()->create(['login_attempts' => 0]);

        test()->post(route('login.store'), [
            'email'                => $user->email,
            'password'             => 'password',
            'cf-turnstile-response' => 'stale-token',
        ])
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', VerifyTurnstileTokenAction::GENERIC_FAILURE_MESSAGE);

        test()->assertGuest();
        expect($user->fresh()->login_attempts)->toBe(0);
    });

    it('rejects forgot-password when siteverify returns timeout-or-duplicate', function (): void {
        bindRealTurnstileService();
        fakeCloudflareSiteverifyWithError('timeout-or-duplicate');
        Notification::fake();

        test()->from(route('password.request'))
            ->post(route('password.email'), [
                'input'                 => 'user@theralink.test',
                'cf-turnstile-response' => 'stale-token',
            ])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('error', VerifyTurnstileTokenAction::GENERIC_FAILURE_MESSAGE);

        Notification::assertNothingSent();
    });

    it('rejects activation when siteverify returns timeout-or-duplicate', function (): void {
        bindRealTurnstileService();
        fakeCloudflareSiteverifyWithError('timeout-or-duplicate');

        $user  = User::factory()->patient()->create(['account_claimed_at' => null]);
        $token = activationTokenFor($user);
        $originalHash = (string) $user->password;

        test()->post(route('activate.store', ['token' => $token]), [
            'password'              => 'SecurePass1!',
            'password_confirmation' => 'SecurePass1!',
            'cf-turnstile-response' => 'stale-token',
        ])->assertOk();

        expect($user->fresh()->password)->toBe($originalHash);
    });
});

// ─── Scenario 5: network failure / connection exception ───────────────────────
describe('scenario 5 — siteverify unreachable (B1 reliability hardening)', function (): void {
    it('rejects login gracefully — no 500 — when siteverify is unreachable', function (): void {
        bindRealTurnstileService();
        fakeCloudflareSiteverifyTimeout();

        $user = User::factory()->create(['login_attempts' => 0]);

        test()->post(route('login.store'), [
            'email'                => $user->email,
            'password'             => 'password',
            'cf-turnstile-response' => 'any-token',
        ])
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', VerifyTurnstileTokenAction::GENERIC_FAILURE_MESSAGE);

        test()->assertGuest();
        expect($user->fresh()->login_attempts)->toBe(0);
    });

    it('rejects forgot-password gracefully — no 500 — when siteverify is unreachable', function (): void {
        bindRealTurnstileService();
        fakeCloudflareSiteverifyTimeout();
        Notification::fake();

        test()->from(route('password.request'))
            ->post(route('password.email'), [
                'input'                 => 'user@theralink.test',
                'cf-turnstile-response' => 'any-token',
            ])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('error', VerifyTurnstileTokenAction::GENERIC_FAILURE_MESSAGE);

        Notification::assertNothingSent();
    });

    it('rejects activation gracefully — no 500 — when siteverify is unreachable', function (): void {
        bindRealTurnstileService();
        fakeCloudflareSiteverifyTimeout();

        $user  = User::factory()->patient()->create(['account_claimed_at' => null]);
        $token = activationTokenFor($user);
        $originalHash = (string) $user->password;

        test()->post(route('activate.store', ['token' => $token]), [
            'password'              => 'SecurePass1!',
            'password_confirmation' => 'SecurePass1!',
            'cf-turnstile-response' => 'any-token',
        ])->assertOk();

        expect($user->fresh()->password)->toBe($originalHash);
    });
});

// ─── Scenario 7: valid Turnstile + wrong credentials → lockout increments ─────
describe('scenario 7 — valid turnstile token, wrong password increments lockout', function (): void {
    it('increments login attempt counter when turnstile passes but credentials are wrong', function (): void {
        bindRealTurnstileService();
        fakeCloudflareSiteverify(success: true);

        $user = User::factory()->create(['login_attempts' => 0]);

        // Fortify redirects back to url()->previous(); set it via from() so the redirect
        // target is predictable. The key assertion is that login_attempts increments.
        test()->from(route('login'))->post(route('login.store'), [
            'email'                => $user->email,
            'password'             => 'wrong-password',
            'cf-turnstile-response' => 'cloudflare-valid-token',
        ])->assertRedirect(route('login'));

        test()->assertGuest();
        // Turnstile passed, so the credential failure DOES count toward lockout.
        expect($user->fresh()->login_attempts)->toBe(1);
    });
});

// ─── Scenario 8: generic-message identity across all rejection reasons ─────────
describe('scenario 8 — all rejection paths return byte-identical generic message', function (): void {
    it('exposes the same error message for missing, invalid, expired, and network-failure tokens on login', function (): void {
        $msg = VerifyTurnstileTokenAction::GENERIC_FAILURE_MESSAGE;

        // Missing token
        test()->post(route('login.store'), ['email' => 'x@y.com', 'password' => 'p'])
            ->assertSessionHas('error', $msg);

        // Invalid token (siteverify rejects)
        bindRealTurnstileService();
        fakeCloudflareSiteverify(success: false);
        test()->post(route('login.store'), ['email' => 'x@y.com', 'password' => 'p', 'cf-turnstile-response' => 'bad'])
            ->assertSessionHas('error', $msg);

        // Expired / duplicate
        fakeCloudflareSiteverifyWithError('timeout-or-duplicate');
        test()->post(route('login.store'), ['email' => 'x@y.com', 'password' => 'p', 'cf-turnstile-response' => 'exp'])
            ->assertSessionHas('error', $msg);

        // Network failure
        fakeCloudflareSiteverifyTimeout();
        test()->post(route('login.store'), ['email' => 'x@y.com', 'password' => 'p', 'cf-turnstile-response' => 'net'])
            ->assertSessionHas('error', $msg);
    });
});

// ─── Scenario 9: failure logging (B4 observability) ──────────────────────────
describe('scenario 9 — failure logging (B4)', function (): void {
    it('emits exactly one structured warning with IP but no token when siteverify rejects', function (): void {
        bindRealTurnstileService();
        fakeCloudflareSiteverify(success: false);

        /** @var list<MessageLogged> $captured */
        $captured = [];
        Log::listen(function (MessageLogged $event) use (&$captured): void {
            if ($event->message === 'turnstile.verification.failed') {
                $captured[] = $event;
            }
        });

        test()->post(route('login.store'), [
            'email'                => 'attacker@evil.test',
            'password'             => 'guess',
            'cf-turnstile-response' => 'garbage',
        ]);

        expect($captured)->toHaveCount(1);
        expect($captured[0]->level)->toBe('warning');
        expect($captured[0]->context)->toHaveKey('ip');
        expect($captured[0]->context)->not->toHaveKey('token');
        expect($captured[0]->context)->not->toHaveKey('cf-turnstile-response');
    });

    it('emits a structured warning with connection-error code when siteverify times out', function (): void {
        bindRealTurnstileService();
        fakeCloudflareSiteverifyTimeout();

        /** @var list<MessageLogged> $captured */
        $captured = [];
        Log::listen(function (MessageLogged $event) use (&$captured): void {
            if ($event->message === 'turnstile.verification.failed') {
                $captured[] = $event;
            }
        });

        test()->post(route('login.store'), [
            'email'                => 'user@theralink.test',
            'password'             => 'p',
            'cf-turnstile-response' => 'any-token',
        ]);

        expect($captured)->toHaveCount(1);
        expect($captured[0]->context['error_codes'])->toBe(['connection-error']);
    });

    // Item 2: confirm B4 logging fires correctly on forgot-password and activate
    // (action is shared code — verifying the assumption, not just inferring it)

    it('emits the failure log on forgot-password when siteverify rejects', function (): void {
        bindRealTurnstileService();
        fakeCloudflareSiteverify(success: false);
        Notification::fake();

        /** @var list<MessageLogged> $captured */
        $captured = [];
        Log::listen(function (MessageLogged $event) use (&$captured): void {
            if ($event->message === 'turnstile.verification.failed') {
                $captured[] = $event;
            }
        });

        test()->from(route('password.request'))
            ->post(route('password.email'), [
                'input'                 => 'attacker@evil.test',
                'cf-turnstile-response' => 'garbage',
            ]);

        expect($captured)->toHaveCount(1);
        expect($captured[0]->level)->toBe('warning');
        expect($captured[0]->context)->toHaveKey('ip');
        expect($captured[0]->context)->not->toHaveKey('token');
    });

    it('emits the failure log on activate when siteverify rejects', function (): void {
        bindRealTurnstileService();
        fakeCloudflareSiteverify(success: false);

        $user  = User::factory()->patient()->create(['account_claimed_at' => null]);
        $token = activationTokenFor($user);

        /** @var list<MessageLogged> $captured */
        $captured = [];
        Log::listen(function (MessageLogged $event) use (&$captured): void {
            if ($event->message === 'turnstile.verification.failed') {
                $captured[] = $event;
            }
        });

        test()->post(route('activate.store', ['token' => $token]), [
            'password'              => 'SecurePass1!',
            'password_confirmation' => 'SecurePass1!',
            'cf-turnstile-response' => 'garbage',
        ]);

        expect($captured)->toHaveCount(1);
        expect($captured[0]->level)->toBe('warning');
        expect($captured[0]->context)->toHaveKey('ip');
        expect($captured[0]->context)->not->toHaveKey('token');
    });
});
