<?php

declare(strict_types=1);

use App\Core\Auth\Models\DeviceFingerprint;
use App\Core\Auth\Models\Session;
use App\Core\Auth\Services\DeviceDetectionService;
use App\Domains\Therapists\Devices\Actions\RevokeDeviceSessionAction;
use App\Domains\Therapists\Devices\Exceptions\DeviceSessionNotRevocableException;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Users\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function seedDeviceSession(User $user, string $sessionId, array $overrides = []): DeviceFingerprint
{
    DB::table('sessions')->insert([
        'id' => $sessionId,
        'user_id' => $user->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'TestBrowser/1.0',
        'payload' => base64_encode(serialize([])),
        'last_activity' => now()->timestamp,
    ]);

    return DeviceFingerprint::create(array_merge([
        'user_id' => $user->id,
        'fingerprint_hash' => hash('sha256', Str::random(20)),
        'browser_name' => 'Chrome',
        'os_name' => 'Windows',
        'ip_address' => '185.14.22.42',
        'session_id' => $sessionId,
        'last_seen_at' => now(),
    ], $overrides));
}

it('revokes another device session and writes an audit log entry, leaving the current session alone', function (): void {
    config(['session.driver' => 'database']);

    $user = User::factory()->therapist()->create();

    $currentSessionId = Str::random(40);
    $otherSessionId = Str::random(40);

    seedDeviceSession($user, $currentSessionId);
    $otherDevice = seedDeviceSession($user, $otherSessionId);

    app(RevokeDeviceSessionAction::class)->execute($user, $otherDevice->id, $currentSessionId);

    expect(Session::query()->where('id', $otherSessionId)->exists())->toBeFalse()
        ->and(Session::query()->where('id', $currentSessionId)->exists())->toBeTrue()
        ->and(DeviceFingerprint::query()->whereKey($otherDevice->id)->first()->session_id)->toBeNull();

    $log = AuditLog::query()->where('action', 'device.session_revoked')->latest('id')->first();

    expect($log)->not->toBeNull()
        ->and($log->user_id)->toBe($user->id)
        ->and($log->old_values['fingerprint_id'])->toBe($otherDevice->id)
        ->and($log->old_values['session_id'])->toBe($otherSessionId);
});

it('refuses to revoke the caller\'s own current device session', function (): void {
    config(['session.driver' => 'database']);

    $user = User::factory()->therapist()->create();
    $currentSessionId = Str::random(40);
    $currentDevice = seedDeviceSession($user, $currentSessionId);

    expect(fn () => app(RevokeDeviceSessionAction::class)->execute($user, $currentDevice->id, $currentSessionId))
        ->toThrow(DeviceSessionNotRevocableException::class);

    expect(Session::query()->where('id', $currentSessionId)->exists())->toBeTrue();
});

it('refuses to revoke a device fingerprint that does not belong to the acting user', function (): void {
    config(['session.driver' => 'database']);

    $user = User::factory()->therapist()->create();
    $otherUser = User::factory()->therapist()->create();

    $foreignSessionId = Str::random(40);
    $foreignDevice = seedDeviceSession($otherUser, $foreignSessionId);

    expect(fn () => app(RevokeDeviceSessionAction::class)->execute($user, $foreignDevice->id, Str::random(40)))
        ->toThrow(DeviceSessionNotRevocableException::class);

    expect(Session::query()->where('id', $foreignSessionId)->exists())->toBeTrue();
});

it('refuses to revoke a device that is already logged out', function (): void {
    config(['session.driver' => 'database']);

    $user = User::factory()->therapist()->create();
    $loggedOutDevice = DeviceFingerprint::create([
        'user_id' => $user->id,
        'fingerprint_hash' => hash('sha256', 'stale-device'),
        'browser_name' => 'Safari',
        'os_name' => 'MacOS',
        'ip_address' => '9.9.9.9',
        'session_id' => null,
        'last_seen_at' => now()->subDays(3),
    ]);

    expect(fn () => app(RevokeDeviceSessionAction::class)->execute($user, $loggedOutDevice->id, Str::random(40)))
        ->toThrow(DeviceSessionNotRevocableException::class);
});

it('revokes a live non-current fingerprint even when the sessions shadow table has no matching row', function (): void {
    // Mirrors SESSION_DRIVER=redis: live devices are tracked on
    // device_fingerprints.session_id; the SQL sessions table is optional.
    $user = User::factory()->therapist()->create();

    $currentSessionId = Str::random(40);
    $otherSessionId = Str::random(40);

    DeviceFingerprint::create([
        'user_id' => $user->id,
        'fingerprint_hash' => hash('sha256', 'current-device'),
        'browser_name' => 'Chrome',
        'os_name' => 'Windows',
        'ip_address' => '185.14.22.42',
        'session_id' => $currentSessionId,
        'last_seen_at' => now(),
    ]);

    $otherDevice = DeviceFingerprint::create([
        'user_id' => $user->id,
        'fingerprint_hash' => hash('sha256', 'other-device'),
        'browser_name' => 'Edge',
        'os_name' => 'Windows',
        'ip_address' => '91.108.4.10',
        'session_id' => $otherSessionId,
        'last_seen_at' => now()->subSeconds(10),
    ]);

    expect(DB::table('sessions')->count())->toBe(0);

    app(RevokeDeviceSessionAction::class)->execute($user, $otherDevice->id, $currentSessionId);

    expect(DeviceFingerprint::query()->whereKey($otherDevice->id)->value('session_id'))->toBeNull()
        ->and(DeviceFingerprint::query()->where('session_id', $currentSessionId)->exists())->toBeTrue();
});

it('frees a device slot that is immediately usable for a new device login', function (): void {
    config(['session.driver' => 'database']);

    $user = User::factory()->therapist()->create();

    $sessionIds = [Str::random(40), Str::random(40), Str::random(40)];
    $devices = [];
    foreach ($sessionIds as $sessionId) {
        $devices[] = seedDeviceSession($user, $sessionId);
    }

    // At MAX_DEVICES (3), a brand-new fingerprint must be blocked.
    $blockedRequest = Request::create('/login', 'POST', [
        'timezone' => 'Asia/Beirut',
        'screen_resolution' => '1920x1080',
    ], [], [], ['HTTP_USER_AGENT' => 'Mozilla/5.0 New Device Before Free']);
    $blockedRequest->setLaravelSession(app('session.store'));

    expect(DeviceDetectionService::handle($user, $blockedRequest))->toBe('max_devices');

    // Free one slot via the new revoke action.
    app(RevokeDeviceSessionAction::class)->execute($user, $devices[0]->id, $sessionIds[1]);

    expect(Session::query()->where('user_id', $user->id)->count())->toBe(2);

    // The freed slot is immediately usable for a new device — no lag/cache issue.
    $allowedRequest = Request::create('/login', 'POST', [
        'timezone' => 'Asia/Beirut',
        'screen_resolution' => '1920x1080',
    ], [], [], ['HTTP_USER_AGENT' => 'Mozilla/5.0 New Device After Free']);
    $allowedRequest->setLaravelSession(app('session.store'));

    expect(DeviceDetectionService::handle($user, $allowedRequest))->toBeNull();
});
