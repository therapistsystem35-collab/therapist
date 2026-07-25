<?php

declare(strict_types=1);

use App\Core\Auth\Actions\ClearStaleDeviceFingerprintSessionsAction;
use App\Core\Auth\Models\DeviceFingerprint;
use App\Core\Auth\Models\Session;
use App\Domains\Users\Models\User;
use Illuminate\Support\Str;

it('clears fingerprint session_id when the session store no longer has that id', function (): void {
    $user = User::factory()->therapist()->create();
    $deadSessionId = Str::random(40);
    $liveSessionId = Str::random(40);

    seedLiveSessionStore($liveSessionId);

    $dead = DeviceFingerprint::create([
        'user_id' => $user->id,
        'fingerprint_hash' => hash('sha256', 'dead'),
        'browser_name' => 'Chrome',
        'os_name' => 'Windows',
        'ip_address' => '1.1.1.1',
        'session_id' => $deadSessionId,
        'last_seen_at' => now()->subHour(),
    ]);

    $live = DeviceFingerprint::create([
        'user_id' => $user->id,
        'fingerprint_hash' => hash('sha256', 'live'),
        'browser_name' => 'Firefox',
        'os_name' => 'Windows',
        'ip_address' => '2.2.2.2',
        'session_id' => $liveSessionId,
        'last_seen_at' => now(),
    ]);

    Session::query()->create([
        'id' => $deadSessionId,
        'user_id' => $user->id,
        'ip_address' => '1.1.1.1',
        'user_agent' => 'stale-shadow',
        'payload' => '',
        'last_activity' => now()->subHours(3)->timestamp,
    ]);

    $cleared = app(ClearStaleDeviceFingerprintSessionsAction::class)->execute((int) $user->id);

    expect($cleared)->toBe(1)
        ->and($dead->fresh()->session_id)->toBeNull()
        ->and($live->fresh()->session_id)->toBe($liveSessionId)
        ->and(Session::query()->whereKey($deadSessionId)->exists())->toBeFalse();
});

it('skips the excepted current session id even if the store read were empty', function (): void {
    $user = User::factory()->therapist()->create();
    $currentSessionId = Str::random(40);

    // Deliberately do not seed the store — exceptSessionId must protect it.
    DeviceFingerprint::create([
        'user_id' => $user->id,
        'fingerprint_hash' => hash('sha256', 'current'),
        'browser_name' => 'Chrome',
        'os_name' => 'Windows',
        'ip_address' => '3.3.3.3',
        'session_id' => $currentSessionId,
        'last_seen_at' => now(),
    ]);

    $cleared = app(ClearStaleDeviceFingerprintSessionsAction::class)
        ->execute((int) $user->id, $currentSessionId);

    expect($cleared)->toBe(0)
        ->and(
            DeviceFingerprint::query()
                ->where('user_id', $user->id)
                ->where('session_id', $currentSessionId)
                ->exists()
        )->toBeTrue();
});
