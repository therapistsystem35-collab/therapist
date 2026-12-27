<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Auth\Services\LoginAttemptService;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    RateLimiter::clear('login-ip:127.0.0.1');
    Cache::store('database')->flush();
});

function postFailedLogin(string $email, string $password = 'wrong-password'): TestResponse
{
    return test()->post(route('login.store'), withTurnstile([
        'email' => $email,
        'password' => $password,
    ]));
}

it('locks a known account after five failed attempts and rejects further logins with retry messaging', function (): void {
    // Frozen, so the minutes in the message cannot change between the request and the assertion.
    $this->freezeTime();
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

    $response = postFailedLogin($user->email, 'wrong-while-locked')
        ->assertSessionHasErrors('email');

    expect($response->getSession()->get('errors')->get('email'))
        ->toBe([LoginAttemptService::temporaryLockMessage($user->locked_until)]);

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

it('shows a permanent block message once the account is blocked', function (): void {
    $user = User::factory()->create([
        'login_attempts' => LoginAttemptService::MAX_ATTEMPTS_STAGE3,
        'blocked_at' => now(),
        'locked_until' => null,
        'is_active' => false,
    ]);

    $response = postFailedLogin($user->email, 'wrong-while-blocked')
        ->assertSessionHasErrors('email');

    expect($response->getSession()->get('errors')->get('email'))
        ->toBe([LoginAttemptService::blockedMessage()]);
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
    $this->post(route('login.store'), withTurnstile([
        'email' => 'notanemail',
        'password' => 'any-password',
    ]))->assertSessionHasErrors('email');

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

it('increments lockout attempts for failed phone logins the same as email', function (): void {
    $user = User::factory()->patient()->create([
        'phone' => '+96171111222',
        'login_attempts' => 0,
        'locked_until' => null,
        'blocked_at' => null,
    ]);

    for ($i = 1; $i <= 5; $i++) {
        postFailedLogin('+96171111222', 'wrong-phone-'.$i)
            ->assertSessionHasErrors('email');
    }

    $user->refresh();
    expect($user->login_attempts)->toBe(5)
        ->and($user->locked_until)->not->toBeNull()
        ->and($user->locked_until->isFuture())->toBeTrue();

    expect(LoginAttemptService::isLocked('+96171111222'))
        ->toMatchArray(['locked' => true, 'blocked' => false]);

    postFailedLogin('+96171111222', 'wrong-while-locked')
        ->assertSessionHasErrors('email');

    $user->refresh();
    expect($user->login_attempts)->toBe(5);
});

it('shares the same lockout counter across phone and email failures for one account', function (): void {
    $user = User::factory()->patient()->create([
        'email' => 'phone-email-lock@theralink.test',
        'phone' => '+96171333444',
        'login_attempts' => 0,
        'locked_until' => null,
        'blocked_at' => null,
    ]);

    postFailedLogin($user->email, 'wrong-via-email')->assertSessionHasErrors('email');
    postFailedLogin('+96171333444', 'wrong-via-phone')->assertSessionHasErrors('email');
    postFailedLogin($user->email, 'wrong-via-email-2')->assertSessionHasErrors('email');

    $user->refresh();
    expect($user->login_attempts)->toBe(3);
});

it('resets attempts after a successful phone login', function (): void {
    $user = User::factory()->patient()->create([
        'phone' => '+96171444555',
        'password' => bcrypt('correct-password'),
        'login_attempts' => 3,
        'locked_until' => null,
        'blocked_at' => null,
        'is_active' => true,
        'account_claimed_at' => now(),
        'portal_enabled_at' => now(),
    ]);

    test()->post(route('login.store'), withTurnstile([
        'email' => '+96171444555',
        'password' => 'correct-password',
    ]))->assertRedirect('/patient-dashboard');

    $user->refresh();
    expect($user->login_attempts)->toBe(0)
        ->and($user->locked_until)->toBeNull();
});

it('resets attempts after a successful email login', function (): void {
    $user = User::factory()->create([
        'password' => bcrypt('correct-password'),
        'login_attempts' => 4,
        'locked_until' => null,
        'blocked_at' => null,
        'is_active' => true,
    ]);

    test()->post(route('login.store'), withTurnstile([
        'email' => $user->email,
        'password' => 'correct-password',
    ]))->assertRedirect();

    $user->refresh();
    expect($user->login_attempts)->toBe(0)
        ->and($user->locked_until)->toBeNull();
});

it('returns identical retry messaging for real and fake identifiers after the same lockout threshold', function (): void {
    $user = User::factory()->create();
    $unknownEmail = 'unknown.user@theralink.test';

    for ($i = 1; $i <= LoginAttemptService::MAX_ATTEMPTS_STAGE1; $i++) {
        postFailedLogin($user->email, 'real-'.$i)->assertSessionHasErrors('email');
        postFailedLogin($unknownEmail, 'fake-'.$i)->assertSessionHasErrors('email');
    }

    $lockedResponse = postFailedLogin($user->email, 'wrong-while-locked');
    $unknownLockedResponse = postFailedLogin($unknownEmail, 'wrong-while-locked');

    $expectedMessage = LoginAttemptService::temporaryLockMessage($user->fresh()->locked_until);

    expect($lockedResponse->getSession()->get('errors')->get('email'))
        ->toBe([$expectedMessage])
        ->and($unknownLockedResponse->getSession()->get('errors')->get('email'))
        ->toBe([$expectedMessage]);
});

it('keeps generic failure messaging for a normal wrong-password attempt', function (): void {
    $user = User::factory()->create();

    $wrongPasswordResponse = postFailedLogin($user->email, 'wrong-password');

    expect($wrongPasswordResponse->getSession()->get('errors')->get('email'))
        ->toBe([LoginAttemptService::genericFailureMessage()]);
});

it('renders the countdown payload and disables the sign-in button during a temporary lock', function (): void {
    Carbon::setTestNow('2026-07-29 12:00:00');

    $user = User::factory()->create([
        'login_attempts' => LoginAttemptService::MAX_ATTEMPTS_STAGE1,
        'locked_until' => now()->addMinutes(LoginAttemptService::LOCKOUT_STAGE1_MINUTES),
        'blocked_at' => null,
    ]);

    $response = test()->post(route('login.store'), withTurnstile([
        'email' => $user->email,
        'password' => 'wrong-while-locked',
    ]));

    $response->assertSessionHasErrors([
        'email' => LoginAttemptService::temporaryLockMessage($user->locked_until),
    ]);

    $followUp = test()->withSession([
        '_old_input' => ['email' => $user->email],
    ])->get(route('login'));

    $html = $followUp->assertOk()->getContent();
    expect($html)
        ->toContain('id="root"')
        ->toContain('data-portal="auth"');

    $lockout = spaDocumentBootstrap($followUp)['spa']['login']['lockout'];
    expect($lockout['seconds_remaining'])->toBe(300)
        ->and($lockout['blocked'])->toBeFalse();

    Carbon::setTestNow();
});

it('does not create additional auth.login.failed audit rows during an active lock', function (): void {
    $user = User::factory()->create();

    for ($i = 1; $i <= LoginAttemptService::MAX_ATTEMPTS_STAGE1; $i++) {
        postFailedLogin($user->email, 'wrong-'.$i)->assertSessionHasErrors('email');
    }

    $baselineFailedRows = AuditLog::query()
        ->where('action', 'auth.login.failed')
        ->where('entity_id', $user->id)
        ->count();

    postFailedLogin($user->email, 'wrong-while-locked')->assertSessionHasErrors('email');

    $user->refresh();
    expect(AuditLog::query()
        ->where('action', 'auth.login.failed')
        ->where('entity_id', $user->id)
        ->count())->toBe($baselineFailedRows)
        ->and($user->locked_until)->not->toBeNull()
        ->and($user->locked_until->isFuture())->toBeTrue();
});

it('locks the user row for update when recording a failed attempt', function (): void {
    $user = User::factory()->create();
    $sawForUpdate = false;

    DB::listen(function ($query) use (&$sawForUpdate): void {
        if (str_contains(strtolower($query->sql), 'for update')) {
            $sawForUpdate = true;
        }
    });

    LoginAttemptService::recordFailedAttempt($user->email);

    expect($sawForUpdate)->toBeTrue();
    $user->refresh();
    expect($user->login_attempts)->toBe(1);
});

it('does not skip the stage-one lockout when many failures are recorded rapidly', function (): void {
    $user = User::factory()->create([
        'login_attempts' => 0,
        'locked_until' => null,
        'blocked_at' => null,
    ]);

    $results = [];
    for ($i = 0; $i < LoginAttemptService::MAX_ATTEMPTS_STAGE1; $i++) {
        $results[] = LoginAttemptService::recordFailedAttempt($user->email);
    }

    $user->refresh();
    expect($user->login_attempts)->toBe(LoginAttemptService::MAX_ATTEMPTS_STAGE1)
        ->and($user->locked_until)->not->toBeNull()
        ->and($user->blocked_at)->toBeNull()
        ->and($results[LoginAttemptService::MAX_ATTEMPTS_STAGE1 - 1]['locked'])->toBeTrue()
        ->and($results[LoginAttemptService::MAX_ATTEMPTS_STAGE1 - 1]['attempts'])->toBe(LoginAttemptService::MAX_ATTEMPTS_STAGE1);
});
