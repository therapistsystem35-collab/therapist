<?php

declare(strict_types=1);

use App\Core\Auth\Actions\RevokeUserSessionsAction;
use App\Core\Auth\Models\DeviceFingerprint;
use App\Core\Auth\Models\Session;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

it('revokes only the targeted session, leaving the user\'s other sessions untouched', function (): void {
    config(['session.driver' => 'database']);

    $user = User::factory()->therapist()->create();

    $targetSessionId = Str::random(40);
    $otherSessionId = Str::random(40);

    foreach ([$targetSessionId, $otherSessionId] as $sessionId) {
        DB::table('sessions')->insert([
            'id' => $sessionId,
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'TestBrowser/1.0',
            'payload' => base64_encode(serialize([])),
            'last_activity' => now()->timestamp,
        ]);
    }

    DeviceFingerprint::create([
        'user_id' => $user->id,
        'fingerprint_hash' => hash('sha256', 'device-a'),
        'browser_name' => 'Chrome',
        'os_name' => 'Windows',
        'ip_address' => '1.2.3.4',
        'session_id' => $targetSessionId,
        'last_seen_at' => now(),
    ]);

    DeviceFingerprint::create([
        'user_id' => $user->id,
        'fingerprint_hash' => hash('sha256', 'device-b'),
        'browser_name' => 'Firefox',
        'os_name' => 'MacOS',
        'ip_address' => '5.6.7.8',
        'session_id' => $otherSessionId,
        'last_seen_at' => now(),
    ]);

    $revoked = app(RevokeUserSessionsAction::class)->executeForSession($user, $targetSessionId);

    expect($revoked)->toBeTrue()
        ->and(Session::query()->where('id', $targetSessionId)->exists())->toBeFalse()
        ->and(Session::query()->where('id', $otherSessionId)->exists())->toBeTrue()
        ->and(DeviceFingerprint::query()->where('session_id', $targetSessionId)->exists())->toBeFalse()
        ->and(DeviceFingerprint::query()->where('session_id', $otherSessionId)->exists())->toBeTrue();
});

it('returns false and changes nothing when the session does not belong to the user', function (): void {
    config(['session.driver' => 'database']);

    $user = User::factory()->therapist()->create();
    $otherUser = User::factory()->therapist()->create();

    $foreignSessionId = Str::random(40);

    DB::table('sessions')->insert([
        'id' => $foreignSessionId,
        'user_id' => $otherUser->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'TestBrowser/1.0',
        'payload' => base64_encode(serialize([])),
        'last_activity' => now()->timestamp,
    ]);

    $revoked = app(RevokeUserSessionsAction::class)->executeForSession($user, $foreignSessionId);

    expect($revoked)->toBeFalse()
        ->and(Session::query()->where('id', $foreignSessionId)->exists())->toBeTrue();
});

it('returns false for a session id that does not exist', function (): void {
    config(['session.driver' => 'database']);

    $user = User::factory()->therapist()->create();

    $revoked = app(RevokeUserSessionsAction::class)->executeForSession($user, Str::random(40));

    expect($revoked)->toBeFalse();
});

it('revokes via fingerprint ownership when the sessions shadow table has no matching row', function (): void {
    $user = User::factory()->therapist()->create();

    $targetSessionId = Str::random(40);
    $otherSessionId = Str::random(40);

    DeviceFingerprint::create([
        'user_id' => $user->id,
        'fingerprint_hash' => hash('sha256', 'device-a'),
        'browser_name' => 'Edge',
        'os_name' => 'Windows',
        'ip_address' => '1.2.3.4',
        'session_id' => $targetSessionId,
        'last_seen_at' => now()->subSeconds(10),
    ]);

    DeviceFingerprint::create([
        'user_id' => $user->id,
        'fingerprint_hash' => hash('sha256', 'device-b'),
        'browser_name' => 'Chrome',
        'os_name' => 'Windows',
        'ip_address' => '5.6.7.8',
        'session_id' => $otherSessionId,
        'last_seen_at' => now(),
    ]);

    expect(DB::table('sessions')->count())->toBe(0);

    $revoked = app(RevokeUserSessionsAction::class)->executeForSession($user, $targetSessionId);

    expect($revoked)->toBeTrue()
        ->and(DeviceFingerprint::query()->where('session_id', $targetSessionId)->exists())->toBeFalse()
        ->and(DeviceFingerprint::query()->where('session_id', $otherSessionId)->exists())->toBeTrue();
});
