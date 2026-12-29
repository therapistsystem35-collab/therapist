<?php

declare(strict_types=1);

use App\Core\Auth\Services\LoginAttemptService;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    RateLimiter::clear('login-ip:127.0.0.1');
    Cache::store('database')->flush();
});

function postIdempotencyLoginAttempt(string $email, string $password = 'wrong-password'): TestResponse
{
    return test()->post(route('login.store'), withTurnstile([
        'email' => $email,
        'password' => $password,
    ]));
}

it('returns the idempotency message for duplicate identical login submissions', function (): void {
    $user = User::factory()->create();

    test()->from(route('login'));

    postIdempotencyLoginAttempt($user->email, 'wrong-password')
        ->assertSessionHasErrors('email');

    $duplicateResponse = postIdempotencyLoginAttempt($user->email, 'wrong-password');

    $duplicateResponse->assertSessionHasErrors('email');

    expect($duplicateResponse->getSession()->get('errors')->get('email'))
        ->toBe(['Your request is already being processed. Please wait.']);
});

it('does not increment login attempts when a duplicate submission is blocked', function (): void {
    $user = User::factory()->create([
        'login_attempts' => 0,
        'locked_until' => null,
        'blocked_at' => null,
    ]);

    test()->from(route('login'));

    postIdempotencyLoginAttempt($user->email, 'wrong-password')
        ->assertSessionHasErrors('email');

    postIdempotencyLoginAttempt($user->email, 'wrong-password')
        ->assertSessionHasErrors('email');

    $user->refresh();
    expect($user->login_attempts)->toBe(1);
});

it('allows distinct password guesses within the idempotency window to reach authentication', function (): void {
    $user = User::factory()->create([
        'login_attempts' => 0,
        'locked_until' => null,
        'blocked_at' => null,
    ]);

    test()->from(route('login'));

    postIdempotencyLoginAttempt($user->email, 'guess-one')
        ->assertSessionHasErrors('email');

    postIdempotencyLoginAttempt($user->email, 'guess-two')
        ->assertSessionHasErrors('email');

    $user->refresh();
    expect($user->login_attempts)->toBe(2);
});

it('does not return the idempotency message for distinct password guesses', function (): void {
    $user = User::factory()->create();

    test()->from(route('login'));

    postIdempotencyLoginAttempt($user->email, 'guess-one')
        ->assertSessionHasErrors('email');

    $secondResponse = postIdempotencyLoginAttempt($user->email, 'guess-two');

    $secondResponse->assertSessionHasErrors('email');

    expect($secondResponse->getSession()->get('errors')->get('email'))
        ->toBe([LoginAttemptService::genericFailureMessage()]);
});

it('deduplicates identical phone login submissions within the idempotency window', function (): void {
    $user = User::factory()->patient()->create([
        'phone' => '+96171555666',
        'login_attempts' => 0,
        'locked_until' => null,
        'blocked_at' => null,
    ]);

    test()->from(route('login'));

    postIdempotencyLoginAttempt('+96171555666', 'wrong-phone-password')
        ->assertSessionHasErrors('email');

    $duplicateResponse = postIdempotencyLoginAttempt('+96171555666', 'wrong-phone-password');

    $duplicateResponse->assertSessionHasErrors('email');

    expect($duplicateResponse->getSession()->get('errors')->get('email'))
        ->toBe(['Your request is already being processed. Please wait.']);

    $user->refresh();
    expect($user->login_attempts)->toBe(1);
});
