<?php

declare(strict_types=1);

use App\Core\Auth\Services\LoginAttemptService;
use App\Domains\Users\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function (): void {
    RateLimiter::clear('login-ip:127.0.0.1');
    Cache::store('database')->flush();
});

function postFailedLogin(string $email, string $password = 'wrong-password'): \Illuminate\Testing\TestResponse
{
    return test()->post(route('login.store'), [
        'email' => $email,
        'password' => $password,
    ]);
}

it('locks a known account after five failed attempts and blocks the next login', function (): void {
    $user = User::factory()->create();

    for ($i = 1; $i <= 5; $i++) {
        postFailedLogin($user->email, 'wrong-'.$i)
            ->assertSessionHasErrors('email');
    }

    $user->refresh();
    expect($user->login_attempts)->toBe(5)
        ->and($user->locked_until)->not->toBeNull()
        ->and($user->locked_until->isFuture())->toBeTrue()
        ->and($user->blocked_at)->toBeNull();

    expect(LoginAttemptService::isLocked($user->email))
        ->toMatchArray(['locked' => true, 'blocked' => false]);

    postFailedLogin($user->email, 'wrong-while-locked')
        ->assertRedirect(route('login'))
        ->assertSessionHas('error');

    $user->refresh();
    expect($user->login_attempts)->toBe(5);
});

it('applies the stage two lockout threshold at eight failed attempts', function (): void {
    $user = User::factory()->create([
        'login_attempts' => 7,
        'locked_until' => null,
        'blocked_at' => null,
    ]);

    postFailedLogin($user->email, 'wrong-stage2')
        ->assertSessionHasErrors('email');

    $user->refresh();
    expect($user->login_attempts)->toBe(8)
        ->and($user->locked_until)->not->toBeNull()
        ->and($user->blocked_at)->toBeNull();
});

it('blocks the account at nine failed attempts', function (): void {
    $user = User::factory()->create([
        'login_attempts' => 8,
        'locked_until' => null,
        'blocked_at' => null,
        'is_active' => true,
    ]);

    postFailedLogin($user->email, 'wrong-stage3')
        ->assertSessionHasErrors('email');

    $user->refresh();
    expect($user->login_attempts)->toBe(LoginAttemptService::MAX_ATTEMPTS_STAGE3)
        ->and($user->blocked_at)->not->toBeNull()
        ->and($user->is_active)->toBeFalse();

    expect(LoginAttemptService::isLocked($user->email))
        ->toMatchArray(['locked' => true, 'blocked' => true]);
});

it('throttles credential spraying by IP across non-existent emails', function (): void {
    for ($i = 1; $i <= 10; $i++) {
        postFailedLogin("spray{$i}@nonexistent.example", 'common-password')
            ->assertSessionHasErrors('email');
    }

    $response = postFailedLogin('spray11@nonexistent.example', 'common-password');

    $response
        ->assertRedirect(route('login'))
        ->assertSessionHas('error')
        ->assertSessionDoesntHaveErrors('email');

    expect($response->getSession()->get('error'))
        ->toContain('Too many login attempts');

    $this->assertDatabaseMissing('users', [
        'email' => 'spray11@nonexistent.example',
    ]);
});

it('rejects a string that is neither a valid email nor a phone number', function (): void {
    // Since the login field now accepts email OR phone, 'notanemail' is not a
    // valid email and does not match the phone pattern.  The authenticating
    // callback returns null (no user found), Fortify adds an error to the
    // 'email' session key, and the user remains a guest.
    $this->post(route('login.store'), [
        'email' => 'notanemail',
        'password' => 'any-password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('counts distinct password guesses within the idempotency window', function (): void {
    $user = User::factory()->create();

    postFailedLogin($user->email, 'guess-one')
        ->assertSessionHasErrors('email');

    postFailedLogin($user->email, 'guess-two')
        ->assertSessionHasErrors('email');

    $user->refresh();
    expect($user->login_attempts)->toBe(2);
});
