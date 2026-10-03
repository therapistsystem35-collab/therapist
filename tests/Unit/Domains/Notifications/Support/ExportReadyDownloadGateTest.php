<?php

declare(strict_types=1);

use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Support\ExportReadyDownloadGate;

it('allows an unexpired export_ready notification with an action url', function (): void {
    $notification = new Notification([
        'type' => 'export_ready',
        'metadata' => [
            'action_url' => 'https://example.test/physio-dashboard/physio-exports/1/download',
            'action_expires_at' => now()->addHour()->toIso8601String(),
        ],
    ]);

    expect(ExportReadyDownloadGate::allows($notification))->toBeTrue()
        ->and(ExportReadyDownloadGate::actionUrl($notification))
        ->toBe('https://example.test/physio-dashboard/physio-exports/1/download');
});

it('rejects expired, wrong-type, or empty-url notifications', function (array $attrs): void {
    $notification = new Notification($attrs);

    expect(ExportReadyDownloadGate::allows($notification))->toBeFalse()
        ->and(ExportReadyDownloadGate::actionUrl($notification))->toBeNull();
})->with([
    'wrong type' => [[
        'type' => 'export_failed',
        'metadata' => [
            'action_url' => 'https://example.test/export',
        ],
    ]],
    'empty url' => [[
        'type' => 'export_ready',
        'metadata' => [
            'action_url' => '   ',
        ],
    ]],
    'expired' => [[
        'type' => 'export_ready',
        'metadata' => [
            'action_url' => 'https://example.test/export',
            'action_expires_at' => now()->subMinute()->toIso8601String(),
        ],
    ]],
]);
