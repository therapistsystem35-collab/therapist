<?php

declare(strict_types=1);

use App\Core\Auth\Models\DeviceFingerprint;
use App\Core\Auth\Services\DeviceDetectionService;
use App\Domains\Users\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

it('builds a 64-character sha256 device fingerprint hash', function (): void {
    $request = Request::create('/login', 'POST', [
        'timezone' => 'Asia/Beirut',
        'screen_resolution' => '1920x1080',
    ], [], [], [
        'HTTP_USER_AGENT' => 'Mozilla/5.0 Test Browser',
    ]);

    $fingerprint = DeviceDetectionService::getFingerprint($request);

    expect($fingerprint)
        ->toHaveLength(64)
        ->toMatch('/^[a-f0-9]{64}$/')
        ->toBe(hash('sha256', 'Mozilla/5.0 Test Browser|Asia/Beirut|1920x1080'));
});

it('uses unknown defaults when device signals are missing', function (): void {
    $request = Request::create('/login', 'POST', server: [
        'HTTP_USER_AGENT' => '',
    ]);

    $fingerprint = DeviceDetectionService::getFingerprint($request);

    expect($fingerprint)->toBe(hash('sha256', '|unknown|unknown'));
});

it('blocks a brand-new device when three fingerprints already have live session_ids, even with no sessions shadow rows', function (): void {
    $user = User::factory()->therapist()->create();

    foreach (range(1, 3) as $i) {
        $sessionId = Str::random(40);
        seedLiveSessionStore($sessionId);

        DeviceFingerprint::create([
            'user_id' => $user->id,
            'fingerprint_hash' => hash('sha256', "live-device-{$i}"),
            'browser_name' => 'Chrome',
            'os_name' => 'Windows',
            'ip_address' => "1.1.1.{$i}",
            'session_id' => $sessionId,
            'last_seen_at' => now(),
        ]);
    }

    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);

    $request = Request::create('/login', 'POST', [
        'timezone' => 'Asia/Beirut',
        'screen_resolution' => '1920x1080',
    ], [], [], ['HTTP_USER_AGENT' => 'Mozilla/5.0 Brand New Device']);
    $request->setLaravelSession(app('session.store'));

    expect(DeviceDetectionService::handle($user, $request))->toBe('max_devices');
});

it('allows a brand-new device when live fingerprint slots are under the limit despite orphaned sessions shadow rows', function (): void {
    $user = User::factory()->therapist()->create();

    $liveSessionId = Str::random(40);
    seedLiveSessionStore($liveSessionId);

    DeviceFingerprint::create([
        'user_id' => $user->id,
        'fingerprint_hash' => hash('sha256', 'only-live'),
        'browser_name' => 'Firefox',
        'os_name' => 'Windows',
        'ip_address' => '2.2.2.2',
        'session_id' => $liveSessionId,
        'last_seen_at' => now(),
    ]);

    foreach (range(1, 3) as $i) {
        DB::table('sessions')->insert([
            'id' => Str::random(40),
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'stale',
            'payload' => base64_encode(serialize([])),
            'last_activity' => now()->timestamp,
        ]);
    }

    $request = Request::create('/login', 'POST', [
        'timezone' => 'Asia/Beirut',
        'screen_resolution' => '1920x1080',
    ], [], [], ['HTTP_USER_AGENT' => 'Mozilla/5.0 Another New Device']);
    $request->setLaravelSession(app('session.store'));

    expect(DeviceDetectionService::handle($user, $request))->toBeNull()
        ->and(
            DeviceFingerprint::query()
                ->where('user_id', $user->id)
                ->whereNotNull('session_id')
                ->count()
        )->toBe(2);
});

it('frees a max-device slot when a fingerprint session_id is dead in the session store', function (): void {
    $user = User::factory()->therapist()->create();

    foreach (range(1, 2) as $i) {
        $sessionId = Str::random(40);
        seedLiveSessionStore($sessionId);

        DeviceFingerprint::create([
            'user_id' => $user->id,
            'fingerprint_hash' => hash('sha256', "live-{$i}"),
            'browser_name' => 'Chrome',
            'os_name' => 'Windows',
            'ip_address' => "1.1.1.{$i}",
            'session_id' => $sessionId,
            'last_seen_at' => now(),
        ]);
    }

    // Third slot looks live on the fingerprint row but the store already expired it.
    DeviceFingerprint::create([
        'user_id' => $user->id,
        'fingerprint_hash' => hash('sha256', 'expired-ghost'),
        'browser_name' => 'Safari',
        'os_name' => 'MacOS',
        'ip_address' => '9.9.9.9',
        'session_id' => Str::random(40),
        'last_seen_at' => now()->subHours(3),
    ]);

    $request = Request::create('/login', 'POST', [
        'timezone' => 'Asia/Beirut',
        'screen_resolution' => '1920x1080',
    ], [], [], ['HTTP_USER_AGENT' => 'Mozilla/5.0 Replacement Device']);
    $request->setLaravelSession(app('session.store'));

    expect(DeviceDetectionService::handle($user, $request))->toBeNull()
        ->and(
            DeviceFingerprint::query()
                ->where('user_id', $user->id)
                ->where('fingerprint_hash', hash('sha256', 'expired-ghost'))
                ->value('session_id')
        )->toBeNull();
});
