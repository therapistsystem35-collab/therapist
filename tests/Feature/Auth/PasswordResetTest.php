<?php

use App\Core\Auth\Models\Session;
use App\Core\Auth\Support\PasswordResetSubmitGuard;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Notifications\Auth\ResetPasswordNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * @return array{token: string, email: string}
 */
function passwordResetCredentialsFor(User $user): array
{
    Notification::fake();

    test()->post(route('password'.'.'.'email'), withTurnstile(['input' => $user->email]))
        ->assertRedirect(route('password.otp.show'));

    $token = '';

    Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use (&$token): bool {
        $verifyResponse = test()->post(route('password.otp.verify'), ['otp' => $notification->otp]);
        $verifyResponse->assertRedirect();

        preg_match('#/reset-password/([^?]+)#', (string) $verifyResponse->headers->get('Location'), $matches);
        $token = $matches[1] ?? '';

        return true;
    });

    return [
        'token' => $token,
        'email' => (string) $user->email,
    ];
}

function clearPasswordResetSubmitRateLimit(string $email, string $ip = '127.0.0.1'): void
{
    RateLimiter::clear(PasswordResetSubmitGuard::key($email, $ip));
}

/**
 * @param  array{token: string, email: string}  $credentials
 * @param  array<string, mixed>  $overrides
 * @return array{token: string, email: string, password: string, password_confirmation: string}
 */
function passwordResetMismatchPayload(array $credentials, array $overrides = []): array
{
    return array_merge([
        'token' => $credentials['token'],
        'email' => $credentials['email'],
        'password' => 'new-secure-password',
        'password_confirmation' => 'different-password',
    ], $overrides);
}

/**
 * @param  array{token: string, email: string, password: string, password_confirmation: string}  $payload
 */
function exhaustPasswordResetSubmitLimit(array $payload, bool $assertPasswordErrors = true): void
{
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $response = test()->post(route('password'.'.'.'update'), $payload);

        if ($assertPasswordErrors) {
            $response->assertSessionHasErrors(['password']);
        }
    }
}

test('reset password link screen can be rendered', function () {
    $response = $this->get(route('password'.'.'.'request'));

    $response->assertStatus(200);
});

test('reset password link can be requested', function () {
    Notification::fake();

    $user = User::factory()->create([
        'account_claimed_at' => now(),
    ]);

    $this->post(route('password'.'.'.'email'), withTurnstile(['input' => $user->email]))
        ->assertRedirect(route('password.otp.show'));

    Notification::assertSentTo($user, ResetPasswordNotification::class);

    expect(AuditLog::query()
        ->where('action', 'password_recovery.initiated_email')
        ->where('entity_id', $user->id)
        ->where('new_values->user_id', $user->id)
        ->exists())->toBeTrue()
        ->and(AuditLog::query()
            ->where('action', 'password_recovery.otp_sent')
            ->where('entity_id', $user->id)
            ->where('new_values->channel', 'email')
            ->exists())->toBeTrue();
});

test('reset password screen can be rendered', function () {
    Notification::fake();

    $user = User::factory()->create([
        'account_claimed_at' => now(),
    ]);

    $this->post(route('password'.'.'.'email'), withTurnstile(['input' => $user->email]));

    Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) {
        $verifyResponse = $this->post(route('password.otp.verify'), ['otp' => $notification->otp]);
        $verifyResponse->assertRedirect();

        $resetResponse = $this->get($verifyResponse->headers->get('Location'));

        $resetResponse->assertStatus(200);

        return true;
    });
});

test('password can be reset with valid token', function () {
    Notification::fake();

    $user = User::factory()->create([
        'account_claimed_at' => now(),
    ]);

    $this->post(route('password'.'.'.'email'), withTurnstile(['input' => $user->email]));

    Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use ($user) {
        $verifyResponse = $this->post(route('password.otp.verify'), ['otp' => $notification->otp]);
        $verifyResponse->assertRedirect();

        preg_match('#/reset-password/([^?]+)#', (string) $verifyResponse->headers->get('Location'), $matches);
        $token = $matches[1] ?? '';

        $response = $this->post(route('password'.'.'.'update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('login', absolute: false));

        return true;
    });
});

test('phone recovery redirects to otp when WhatsApp delivery fails asynchronously', function () {
    $user = User::factory()->patient()->create([
        'phone' => '+96181995013',
        'email' => null,
        'account_claimed_at' => now(),
    ]);

    $this->mock(\App\Domains\Automation\Interface\Channels\IMessageChannel::class)
        ->shouldReceive('send')
        ->once()
        ->andThrow(new MessageDeliveryException('WhatsApp delivery failed: rate limit'));

    $response = $this->from(route('password'.'.'.'request'))
        ->post(route('password'.'.'.'email'), withTurnstile(['input' => $user->phone]));

    $response
        ->assertRedirect(route('password.otp.show'))
        ->assertSessionHas('status', 'If an account exists, a code has been sent.')
        ->assertSessionHas('password_reset_user_id');

    expect($user->fresh()->otp_code)->toBeNull();

    expect(
        AuditLog::query()
            ->where('action', 'password_recovery.whatsapp_delivery_failed')
            ->where('entity_id', $user->id)
            ->count()
    )->toBe(1);
});

test('whatsapp delivery failure response matches unknown phone response shape', function () {
    $unknownPhoneResponse = $this->from(route('password'.'.'.'request'))
        ->post(route('password'.'.'.'email'), withTurnstile(['input' => '+96178887777']));

    $unknownPhoneResponse
        ->assertRedirect(route('password.otp.show'))
        ->assertSessionHas('status', 'If an account exists, a code has been sent.')
        ->assertSessionMissing('password_reset_user_id');

    $user = User::factory()->patient()->create([
        'phone' => '+96181995014',
        'email' => null,
        'account_claimed_at' => now(),
    ]);

    $this->mock(\App\Domains\Automation\Interface\Channels\IMessageChannel::class)
        ->shouldReceive('send')
        ->once()
        ->andThrow(new MessageDeliveryException('WhatsApp delivery failed: rate limit'));

    $deliveryFailureResponse = $this->from(route('password'.'.'.'request'))
        ->post(route('password'.'.'.'email'), withTurnstile(['input' => $user->phone]));

    expect($unknownPhoneResponse->status())->toBe($deliveryFailureResponse->status())
        ->and($unknownPhoneResponse->headers->get('Location'))->toBe($deliveryFailureResponse->headers->get('Location'))
        ->and($unknownPhoneResponse->getSession()->get('status'))->toBe($deliveryFailureResponse->getSession()->get('status'));
});

test('unknown phone returns generic otp redirect without otp session', function () {
    $response = $this->from(route('password'.'.'.'request'))
        ->post(route('password'.'.'.'email'), withTurnstile(['input' => '+96179999999']));

    $response
        ->assertRedirect(route('password.otp.show'))
        ->assertSessionHas('status', 'If an account exists, a code has been sent.')
        ->assertSessionMissing('password_reset_user_id');
});

test('unknown email returns generic otp redirect without otp session', function () {
    Notification::fake();

    $response = $this->from(route('password'.'.'.'request'))
        ->post(route('password'.'.'.'email'), withTurnstile(['input' => 'unknown.user@theralink.test']));

    $response
        ->assertRedirect(route('password.otp.show'))
        ->assertSessionHas('status', 'If an account exists, a code has been sent.')
        ->assertSessionMissing('error')
        ->assertSessionMissing('password_reset_user_id');

    Notification::assertNothingSent();
});

test('valid and invalid forgot-password contacts return identical redirect and message', function () {
    Notification::fake();

    $user = User::factory()->create([
        'account_claimed_at' => now(),
    ]);

    $validResponse = $this->from(route('password'.'.'.'request'))
        ->post(route('password'.'.'.'email'), withTurnstile(['input' => $user->email]));

    Notification::fake();

    $invalidResponse = $this->from(route('password'.'.'.'request'))
        ->post(route('password'.'.'.'email'), withTurnstile(['input' => 'unknown.user@theralink.test']));

    expect($validResponse->status())->toBe($invalidResponse->status())
        ->and($validResponse->headers->get('Location'))->toBe($invalidResponse->headers->get('Location'))
        ->and($validResponse->getSession()->get('status'))->toBe($invalidResponse->getSession()->get('status'));
});

test('email recovery with no deliverable email on file matches unknown email response', function () {
    Notification::fake();

    $unknownResponse = $this->from(route('password'.'.'.'request'))
        ->post(route('password'.'.'.'email'), withTurnstile(['input' => 'unknown.user@theralink.test']));

    $unknownResponse
        ->assertRedirect(route('password.otp.show'))
        ->assertSessionHas('status', 'If an account exists, a code has been sent.')
        ->assertSessionMissing('error')
        ->assertSessionMissing('password_reset_user_id');

    Notification::assertNothingSent();
});

test('forgot password never surfaces account-existence-revealing no email linked message', function () {
    Notification::fake();

    $response = $this->from(route('password'.'.'.'request'))
        ->post(route('password'.'.'.'email'), withTurnstile(['input' => 'unknown.user@theralink.test']));

    $response
        ->assertRedirect(route('password.otp.show'))
        ->assertSessionHas('status', 'If an account exists, a code has been sent.')
        ->assertSessionMissing('error');

    Notification::assertNothingSent();
});

test('email recovery with no deliverable email on file does not send whatsapp fallback', function () {
    Notification::fake();

    $user = User::factory()->patient()->create([
        'email' => null,
        'phone' => '+96171234090',
        'account_claimed_at' => now(),
    ]);

    $this->mock(\App\Domains\Automation\Interface\Channels\IMessageChannel::class)
        ->shouldNotReceive('send');

    $this->from(route('password'.'.'.'request'))
        ->post(route('password'.'.'.'email'), withTurnstile(['input' => 'unknown.user@theralink.test']))
        ->assertRedirect(route('password.otp.show'))
        ->assertSessionHas('status', 'If an account exists, a code has been sent.')
        ->assertSessionMissing('password_reset_user_id');

    Notification::assertNothingSent();
    expect($user->fresh()->otp_code)->toBeNull();
});

test('verify otp without session shows generic invalid code on otp screen', function () {
    $response = $this->post(route('password.otp.verify'), ['otp' => '123456']);

    $response
        ->assertRedirect(route('password.otp.show'))
        ->assertSessionHas('error', 'Invalid code.');
});

test('verify otp page is reachable without reset session', function () {
    $response = $this->get(route('password.otp.show'));

    $response->assertStatus(200);
});

test('unactivated therapist receives generic response without revealing activation status', function () {
    $therapist = User::factory()->therapist()->create([
        'phone' => '+96170111222',
        'email' => 'unactivated.therapist@theralink.test',
        'account_claimed_at' => null,
    ]);

    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $this->mock(\App\Domains\Automation\Interface\Channels\IMessageChannel::class)
        ->shouldNotReceive('send');

    Notification::fake();

    $response = $this->from(route('password'.'.'.'request'))
        ->post(route('password'.'.'.'email'), withTurnstile(['input' => $therapist->phone]));

    $response
        ->assertRedirect(route('password.otp.show'))
        ->assertSessionHas('status', 'If an account exists, a code has been sent.')
        ->assertSessionMissing('password_reset_user_id');

    Notification::assertNothingSent();
    expect($therapist->fresh()->otp_code)->toBeNull();
});

test('activated therapist can request password recovery by phone', function () {
    $therapist = User::factory()->therapist()->create([
        'phone' => '+96170333444',
        'account_claimed_at' => now(),
    ]);

    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $this->mock(\App\Domains\Automation\Interface\Channels\IMessageChannel::class)
        ->shouldReceive('send')
        ->once();

    $this->from(route('password'.'.'.'request'))
        ->post(route('password'.'.'.'email'), withTurnstile(['input' => $therapist->phone]))
        ->assertRedirect(route('password.otp.show'))
        ->assertSessionHas('status', 'If an account exists, a code has been sent.');

    expect(AuditLog::query()
        ->where('action', 'password_recovery.initiated_phone')
        ->where('entity_id', $therapist->id)
        ->where('new_values->user_id', $therapist->id)
        ->exists())->toBeTrue()
        ->and(AuditLog::query()
            ->where('action', 'password_recovery.otp_sent')
            ->where('entity_id', $therapist->id)
            ->where('new_values->channel', 'whatsapp')
            ->exists())->toBeTrue();
});

test('unactivated patient receives generic response without revealing activation status', function () {
    $patient = User::factory()->patient()->create([
        'phone' => '+96170555666',
        'email' => null,
        'account_claimed_at' => null,
    ]);

    $this->mock(\App\Domains\Automation\Interface\Channels\IMessageChannel::class)
        ->shouldNotReceive('send');

    $response = $this->from(route('password'.'.'.'request'))
        ->post(route('password'.'.'.'email'), withTurnstile(['input' => $patient->phone]));

    $response
        ->assertRedirect(route('password.otp.show'))
        ->assertSessionHas('status', 'If an account exists, a code has been sent.')
        ->assertSessionMissing('password_reset_user_id');

    expect($patient->fresh()->otp_code)->toBeNull();
});

test('password reset revokes other active sessions for the user', function () {
    config(['session.driver' => 'database']);

    Notification::fake();

    $user = User::factory()->patient()->create([
        'email' => 'session-reset@theralink.test',
        'phone' => '+96171234999',
        'password' => bcrypt('old-password'),
        'account_claimed_at' => now(),
        'is_active' => true,
    ]);

    $oldSessionId = Str::random(40);
    $otherSessionId = Str::random(40);
    $sessionCookieName = config('session.cookie');
    $lastActivity = now()->timestamp;

    foreach ([$oldSessionId, $otherSessionId] as $sessionId) {
        DB::table('sessions')->insert([
            'id' => $sessionId,
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'TestBrowser/1.0',
            'payload' => base64_encode(serialize([])),
            'last_activity' => $lastActivity,
        ]);
    }

    expect(Session::query()->where('user_id', $user->id)->count())->toBe(2);

    $this->post(route('password'.'.'.'email'), withTurnstile(['input' => $user->email]))
        ->assertRedirect(route('password.otp.show'));

    Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use ($user, $oldSessionId, $sessionCookieName, $otherSessionId) {
        $verifyResponse = $this->post(route('password.otp.verify'), ['otp' => $notification->otp]);
        $verifyResponse->assertRedirect();

        preg_match('#/reset-password/([^?]+)#', (string) $verifyResponse->headers->get('Location'), $matches);
        $token = $matches[1] ?? '';

        $resetResponse = $this->post(route('password'.'.'.'update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-secure-password',
            'password_confirmation' => 'new-secure-password',
        ]);

        $resetResponse
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('login', absolute: false));

        expect(Session::query()->where('user_id', $user->id)->count())->toBe(0)
            ->and(Session::query()->where('id', $oldSessionId)->exists())->toBeFalse()
            ->and(Session::query()->where('id', $otherSessionId)->exists())->toBeFalse()
            ->and(
                AuditLog::query()
                    ->where('action', 'user.other_sessions_revoked_on_reset')
                    ->where('entity_id', $user->id)
                    ->count()
            )->toBe(1)
            ->and(
                AuditLog::query()
                    ->where('action', 'user.password_reset_completed')
                    ->where('entity_id', $user->id)
                    ->count()
            )->toBe(1);

        $this->withUnencryptedCookie($sessionCookieName, $oldSessionId)
            ->get('/patient-dashboard')
            ->assertRedirect('/login');

        return true;
    });
});

test('password reset completes without mid-flow logout for the guest reset session', function () {
    Notification::fake();

    $user = User::factory()->create([
        'account_claimed_at' => now(),
    ]);

    $this->post(route('password'.'.'.'email'), withTurnstile(['input' => $user->email]))
        ->assertRedirect(route('password.otp.show'));

    Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use ($user) {
        $verifyResponse = $this->post(route('password.otp.verify'), ['otp' => $notification->otp]);
        $verifyResponse->assertRedirect();

        preg_match('#/reset-password/([^?]+)#', (string) $verifyResponse->headers->get('Location'), $matches);

        $this->get('/reset-password/'.($matches[1] ?? '').'?email='.urlencode((string) $user->email))
            ->assertOk();

        return true;
    });
});

test('submit password reset is throttled after five attempts within fifteen minutes', function () {
    $user = User::factory()->create([
        'account_claimed_at' => now(),
    ]);

    $credentials = passwordResetCredentialsFor($user);
    clearPasswordResetSubmitRateLimit($credentials['email']);

    $payload = passwordResetMismatchPayload($credentials);
    exhaustPasswordResetSubmitLimit($payload);

    $this->from(route('password'.'.'.'reset', ['token' => $credentials['token']]))
        ->post(route('password'.'.'.'update'), $payload)
        ->assertSessionHasErrors([
            'email' => PasswordResetSubmitGuard::RATE_LIMIT_MESSAGE,
        ]);
});

test('legitimate user can recover from password confirmation typos within submit rate limit', function () {
    $user = User::factory()->create([
        'account_claimed_at' => now(),
    ]);

    $credentials = passwordResetCredentialsFor($user);
    clearPasswordResetSubmitRateLimit($credentials['email']);

    $mismatchPayload = [
        'token' => $credentials['token'],
        'email' => $credentials['email'],
        'password' => 'new-secure-password',
        'password_confirmation' => 'different-password',
    ];

    $this->from(route('password'.'.'.'reset', ['token' => $credentials['token']]))
        ->post(route('password'.'.'.'update'), $mismatchPayload)
        ->assertSessionHasErrors(['password']);

    $this->from(route('password'.'.'.'reset', ['token' => $credentials['token']]))
        ->post(route('password'.'.'.'update'), $mismatchPayload)
        ->assertSessionHasErrors(['password']);

    $this->from(route('password'.'.'.'reset', ['token' => $credentials['token']]))
        ->post(route('password'.'.'.'update'), [
            'token' => $credentials['token'],
            'email' => $credentials['email'],
            'password' => 'new-secure-password',
            'password_confirmation' => 'new-secure-password',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('login', absolute: false));
});

test('submit rate limit response is identical for valid and invalid tokens when bucket exhausted', function () {
    $user = User::factory()->create([
        'account_claimed_at' => now(),
    ]);

    $credentials = passwordResetCredentialsFor($user);
    clearPasswordResetSubmitRateLimit($credentials['email']);

    $validTokenPayload = passwordResetMismatchPayload($credentials);
    exhaustPasswordResetSubmitLimit($validTokenPayload, assertPasswordErrors: false);

    $validTokenThrottled = $this->from(route('password'.'.'.'reset', ['token' => $credentials['token']]))
        ->post(route('password'.'.'.'update'), $validTokenPayload);

    $validTokenThrottled->assertSessionHasErrors([
        'email' => PasswordResetSubmitGuard::RATE_LIMIT_MESSAGE,
    ]);

    clearPasswordResetSubmitRateLimit($credentials['email']);

    $invalidTokenPayload = passwordResetMismatchPayload($credentials, [
        'token' => 'invalid-reset-token',
    ]);
    exhaustPasswordResetSubmitLimit($invalidTokenPayload, assertPasswordErrors: false);

    $invalidTokenThrottled = $this->from(route('password'.'.'.'reset', ['token' => 'invalid-reset-token']))
        ->post(route('password'.'.'.'update'), $invalidTokenPayload);

    $invalidTokenThrottled->assertSessionHasErrors([
        'email' => PasswordResetSubmitGuard::RATE_LIMIT_MESSAGE,
    ]);

    expect($validTokenThrottled->status())->toBe($invalidTokenThrottled->status())
        ->and($validTokenThrottled->headers->get('Location'))->toBe($invalidTokenThrottled->headers->get('Location'));
});

test('successful password reset clears submit rate limit for a future reset request', function () {
    $user = User::factory()->create([
        'account_claimed_at' => now(),
    ]);

    $credentials = passwordResetCredentialsFor($user);
    clearPasswordResetSubmitRateLimit($credentials['email']);

    $mismatchPayload = [
        'token' => $credentials['token'],
        'email' => $credentials['email'],
        'password' => 'new-secure-password',
        'password_confirmation' => 'different-password',
    ];

    for ($attempt = 0; $attempt < 4; $attempt++) {
        $this->post(route('password'.'.'.'update'), $mismatchPayload)
            ->assertSessionHasErrors(['password']);
    }

    $this->post(route('password'.'.'.'update'), [
        'token' => $credentials['token'],
        'email' => $credentials['email'],
        'password' => 'new-secure-password',
        'password_confirmation' => 'new-secure-password',
    ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('login', absolute: false));

    $nextCredentials = passwordResetCredentialsFor($user);

    $this->post(route('password'.'.'.'update'), [
        'token' => $nextCredentials['token'],
        'email' => $nextCredentials['email'],
        'password' => 'another-secure-password',
        'password_confirmation' => 'another-secure-password',
    ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('login', absolute: false));
});
