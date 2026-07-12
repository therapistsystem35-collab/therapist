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
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Hash;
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
