<?php

declare(strict_types=1);

use App\Core\Auth\Services\LoginAttemptService;
use App\Core\Security\Actions\VerifyTurnstileTokenAction;
use App\Domains\Users\Models\User;

beforeEach(function (): void {
    $this->app->bind(
        \App\Core\Security\Interface\Services\ITurnstileService::class,
        fn () => new class implements \App\Core\Security\Interface\Services\ITurnstileService
        {
            public function verify(string $token, ?string $remoteIp = null): \App\Core\Security\DTO\TurnstileVerificationResult
            {
                return new \App\Core\Security\DTO\TurnstileVerificationResult(
                    success: false,
                    errorCodes: ['invalid-input-response'],
                );
            }
        },
    );
});

it('rejects login when cf-turnstile-response is missing before credentials are checked', function (): void {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response
        ->assertRedirect(route('login'))
        ->assertSessionHas('error', VerifyTurnstileTokenAction::GENERIC_FAILURE_MESSAGE);

    $this->assertGuest();
    expect($user->fresh()->login_attempts)->toBe(0);
});

it('rejects login when cf-turnstile-response is invalid before credentials are checked', function (): void {
    $user = User::factory()->create([
        'login_attempts' => 0,
    ]);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
        'cf-turnstile-response' => 'invalid-token',
    ]);

    $response
        ->assertRedirect(route('login'))
        ->assertSessionHas('error', VerifyTurnstileTokenAction::GENERIC_FAILURE_MESSAGE);

    $this->assertGuest();
    expect($user->fresh()->login_attempts)->toBe(0);
});

it('does not increment login lockout counters when turnstile verification fails', function (): void {
    $user = User::factory()->create([
        'login_attempts' => LoginAttemptService::MAX_ATTEMPTS_STAGE1 - 1,
    ]);

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
        'cf-turnstile-response' => 'invalid-token',
    ])->assertRedirect(route('login'));

    expect($user->fresh()->login_attempts)->toBe(LoginAttemptService::MAX_ATTEMPTS_STAGE1 - 1);
});
