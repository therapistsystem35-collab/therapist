<?php

declare(strict_types=1);

use App\Core\Auth\Services\DeviceDetectionService;
use Illuminate\Http\Request;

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
