<?php

declare(strict_types=1);

use App\Core\Auth\Models\DeviceFingerprint;
use App\Domains\Therapists\Devices\Interface\Services\IDeviceSessionService;
use App\Domains\Users\Models\User;
use Illuminate\Support\Str;

it('lists only live devices and marks non-current ones revocable without a sessions shadow row', function (): void {
    $user = User::factory()->therapist()->create();
    $currentSessionId = Str::random(40);
    $otherSessionId = Str::random(40);

    // Genuinely live in the session store (Redis/array handler). Deliberately
    // no SQL "sessions" shadow rows — that table is not the source of truth.
    seedLiveSessionStore($otherSessionId);

    $current = DeviceFingerprint::create([
        'user_id' => $user->id,
        'fingerprint_hash' => hash('sha256', 'device-a'),
        'browser_name' => 'Chrome',
        'os_name' => 'Windows',
        'ip_address' => '185.14.22.42',
        'session_id' => $currentSessionId,
        'last_seen_at' => now(),
    ]);

    $other = DeviceFingerprint::create([
        'user_id' => $user->id,
        'fingerprint_hash' => hash('sha256', 'device-b'),
        'browser_name' => 'Firefox',
        'os_name' => 'Windows',
        'ip_address' => '91.108.4.10',
        'session_id' => $otherSessionId,
        'last_seen_at' => now()->subMinutes(5),
    ]);

    $devices = app(IDeviceSessionService::class)->listForUser((int) $user->id, $currentSessionId);

    $currentDto = collect($devices)->firstWhere('id', $current->id);
    $otherDto = collect($devices)->firstWhere('id', $other->id);

    expect($devices)->toHaveCount(2)
        ->and($currentDto->isCurrent)->toBeTrue()
        ->and($currentDto->isRevocable)->toBeFalse()
        ->and($otherDto->isCurrent)->toBeFalse()
        ->and($otherDto->isRevocable)->toBeTrue();
});

it('clears an expired store session and omits that fingerprint from the live list', function (): void {
    $user = User::factory()->therapist()->create();
    $currentSessionId = Str::random(40);
    $expiredSessionId = Str::random(40);

    DeviceFingerprint::create([
        'user_id' => $user->id,
        'fingerprint_hash' => hash('sha256', 'current-device'),
        'browser_name' => 'Chrome',
        'os_name' => 'Windows',
        'ip_address' => '1.1.1.1',
        'session_id' => $currentSessionId,
        'last_seen_at' => now(),
    ]);

    $expired = DeviceFingerprint::create([
        'user_id' => $user->id,
        'fingerprint_hash' => hash('sha256', 'expired-device'),
        'browser_name' => 'Safari',
        'os_name' => 'MacOS',
        'ip_address' => '8.8.8.8',
        'session_id' => $expiredSessionId,
        'last_seen_at' => now()->subHours(2),
    ]);

    $devices = app(IDeviceSessionService::class)->listForUser((int) $user->id, $currentSessionId);

    expect($expired->fresh()->session_id)->toBeNull()
        ->and(collect($devices)->firstWhere('id', $expired->id))->toBeNull()
        ->and($devices)->toHaveCount(1);
});

it('omits already-logged-out fingerprints from the list entirely', function (): void {
    $user = User::factory()->therapist()->create();
    $currentSessionId = Str::random(40);

    $live = DeviceFingerprint::create([
        'user_id' => $user->id,
        'fingerprint_hash' => hash('sha256', 'live-device'),
        'browser_name' => 'Chrome',
        'os_name' => 'Windows',
        'ip_address' => '1.1.1.1',
        'session_id' => $currentSessionId,
        'last_seen_at' => now(),
    ]);

    $loggedOut = DeviceFingerprint::create([
        'user_id' => $user->id,
        'fingerprint_hash' => hash('sha256', 'stale-device'),
        'browser_name' => 'Safari',
        'os_name' => 'MacOS',
        'ip_address' => '9.9.9.9',
        'session_id' => null,
        'last_seen_at' => now()->subDays(3),
    ]);

    $devices = app(IDeviceSessionService::class)->listForUser((int) $user->id, $currentSessionId);

    expect($devices)->toHaveCount(1)
        ->and(collect($devices)->firstWhere('id', $live->id))->not->toBeNull()
        ->and(collect($devices)->firstWhere('id', $loggedOut->id))->toBeNull();
});
