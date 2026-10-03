<?php

declare(strict_types=1);

use App\Core\Audit\Support\SystemActivityDetailsPayload;

it('builds a plain details payload with allowlisted details and changes', function (): void {
    $payload = SystemActivityDetailsPayload::fromPresentedRow([
        'id' => 12,
        'timestamp' => '2026-09-12 10:00',
        'actor' => 'Maya Admin',
        'actor_role' => 'Admin',
        'action' => 'admin.analytics_exported',
        'action_label' => 'Analytics Exported',
        'description' => 'Maya Admin exported admin analytics as csv.',
        'about' => 'Admin analytics',
        'entity_type' => 'admin_analytics',
        'entity_id' => '42',
        'entity_url' => null,
        'details' => [['label' => 'Format', 'value' => 'csv']],
        'changes' => [],
    ]);

    expect($payload['id'])->toBe(12)
        ->and($payload['category'])->toBe('export')
        ->and($payload['about'])->toBe('Admin analytics')
        ->and($payload['details'])->toBe([['label' => 'Format', 'value' => 'csv']])
        ->and($payload['changes'])->toBe([])
        ->and($payload)->not->toHaveKey('diff_rows')
        ->and($payload)->not->toHaveKey('row_number');
});
