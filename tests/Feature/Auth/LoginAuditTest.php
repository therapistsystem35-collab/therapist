<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Auth\Models\DeviceFingerprint;
use App\Core\Auth\Services\LoginAttemptService;
use App\Core\Logging\LogRedactor;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    RateLimiter::clear('login-ip:127.0.0.1');
    Cache::store('database')->flush();
});

function postLoginAttempt(array $payload): TestResponse
{
    return test()->post(route('login.store'), withTurnstile($payload));
}

function assertAuditRowExcludesSecrets(AuditLog $log, string $password, string $timezone, string $screenResolution): void
{
    $serialized = json_encode([
        $log->action,
        $log->user_id,
        $log->entity_type,
        $log->entity_id,
        $log->old_values,
        $log->new_values,
        $log->ip_address,
        $log->user_agent,
    ], JSON_THROW_ON_ERROR);

    expect($serialized)
        ->not->toContain($password)
        ->not->toContain($timezone)
        ->not->toContain($screenResolution);
}

it('updates last_login_at on successful login without writing an audit row', function (): void {
    $user = User::factory()->therapist()->create([
        'last_login_at' => null,
    ]);

    TherapistProfile::factory()
        ->physicalTherapist()
        ->create(['user_id' => $user->id]);

    $password = 'password';
    $timezone = 'America/New_York';
    $screenResolution = '1920x1080';

    postLoginAttempt([
        'email' => $user->email,
        'password' => $password,
        'timezone' => $timezone,
        'screen_resolution' => $screenResolution,
    ])->assertRedirect('/physio-dashboard');

    expect($user->fresh()->last_login_at)->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'auth.login.success')->where('entity_id', $user->id)->exists())->toBeFalse();
});

it('tracks a new therapist device login without creating the removed security alert notification', function (): void {
    $user = User::factory()->therapist()->create([
        'last_login_at' => null,
    ]);

    TherapistProfile::factory()
        ->physicalTherapist()
        ->create(['user_id' => $user->id]);

    postLoginAttempt([
        'email' => $user->email,
        'password' => 'password',
        'timezone' => 'Asia/Beirut',
        'screen_resolution' => '1440x900',
    ])->assertRedirect('/physio-dashboard');

    expect(DeviceFingerprint::query()->where('user_id', $user->id)->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'device.new_login')->where('entity_id', $user->id)->exists())->toBeTrue()
        ->and(Notification::query()->where('to_user_id', $user->id)->where('title', 'New Device Login Detected')->exists())->toBeFalse();
});

it('writes an auth.login.failed audit row for a known account', function (): void {
    $user = User::factory()->create();

    $password = 'audit-failed-known-secret-7k';
    $timezone = 'Europe/London';
    $screenResolution = '1366x768';

    postLoginAttempt([
        'email' => $user->email,
        'password' => $password,
        'timezone' => $timezone,
        'screen_resolution' => $screenResolution,
    ])->assertSessionHasErrors('email');

    $log = AuditLog::query()
        ->where('action', 'auth.login.failed')
        ->where('entity_id', $user->id)
        ->orderByDesc('id')
        ->first();

    expect($log)->not->toBeNull()
        ->and($log->user_id)->toBeNull()
        ->and($log->entity_type)->toBe(User::class)
        ->and($log->new_values)->toBe(['login_identifier_masked' => LogRedactor::maskContact($user->email)]);

    assertAuditRowExcludesSecrets($log, $password, $timezone, $screenResolution);
});

it('writes an auth.login.failed audit row for an unknown email', function (): void {
    $email = 'spray-audit-unknown@nonexistent.example';
    $password = 'audit-failed-unknown-secret-3m';
    $timezone = 'Asia/Beirut';
    $screenResolution = '1440x900';

    postLoginAttempt([
        'email' => $email,
        'password' => $password,
        'timezone' => $timezone,
        'screen_resolution' => $screenResolution,
    ])->assertSessionHasErrors('email');

    $log = AuditLog::query()
        ->where('action', 'auth.login.failed')
        ->where('new_values->login_identifier_masked', LogRedactor::maskContact($email))
        ->orderByDesc('id')
        ->first();

    expect($log)->not->toBeNull()
        ->and($log->user_id)->toBeNull()
        ->and($log->entity_id)->toBeNull()
        ->and($log->new_values)->toBe(['login_identifier_masked' => LogRedactor::maskContact($email)]);

    assertAuditRowExcludesSecrets($log, $password, $timezone, $screenResolution);
});

it('writes an auth.login.locked audit row when stage one lockout is applied', function (): void {
    $user = User::factory()->create();

    $password = 'audit-lock-stage1-secret-2p';
    $timezone = 'Australia/Sydney';
    $screenResolution = '2560x1440';

    for ($i = 1; $i <= LoginAttemptService::MAX_ATTEMPTS_STAGE1; $i++) {
        postLoginAttempt([
            'email' => $user->email,
            'password' => $password.'-'.$i,
            'timezone' => $timezone,
            'screen_resolution' => $screenResolution,
        ])->assertSessionHasErrors('email');
    }

    $log = AuditLog::query()
        ->where('action', 'auth.login.locked')
        ->where('entity_id', $user->id)
        ->orderByDesc('id')
        ->first();

    expect($log)->not->toBeNull()
        ->and($log->new_values['login_identifier_masked'] ?? null)->toBe(LogRedactor::maskContact($user->email))
        ->and($log->new_values['lock_duration_minutes'] ?? null)->toBe(LoginAttemptService::LOCKOUT_STAGE1_MINUTES)
        ->and($log->new_values['attempts'] ?? null)->toBe(LoginAttemptService::MAX_ATTEMPTS_STAGE1)
        ->and($log->new_values['locked_until'] ?? null)->not->toBeNull();

    assertAuditRowExcludesSecrets($log, $password, $timezone, $screenResolution);
});

it('writes an auth.login.blocked audit row when stage three lockout is applied', function (): void {
    $user = User::factory()->create([
        'login_attempts' => 8,
        'locked_until' => null,
        'blocked_at' => null,
        'is_active' => true,
    ]);

    $password = 'audit-block-stage3-secret-5q';
    $timezone = 'Pacific/Auckland';
    $screenResolution = '1280x720';

    postLoginAttempt([
        'email' => $user->email,
        'password' => $password,
        'timezone' => $timezone,
        'screen_resolution' => $screenResolution,
    ])->assertSessionHasErrors('email');

    $log = AuditLog::query()
        ->where('action', 'auth.login.blocked')
        ->where('entity_id', $user->id)
        ->orderByDesc('id')
        ->first();

    expect($log)->not->toBeNull()
        ->and($log->new_values['login_identifier_masked'] ?? null)->toBe(LogRedactor::maskContact($user->email))
        ->and($log->new_values['attempts'] ?? null)->toBe(LoginAttemptService::MAX_ATTEMPTS_STAGE3);

    assertAuditRowExcludesSecrets($log, $password, $timezone, $screenResolution);
});
