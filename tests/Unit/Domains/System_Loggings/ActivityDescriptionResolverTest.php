<?php

declare(strict_types=1);

use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\System_Loggings\Services\ActivityDescriptionResolver;
use App\Domains\System_Loggings\Support\ActivityLabels;

it('describes known audit actions in human language', function (): void {
    $resolver = new ActivityDescriptionResolver(new ActivityLabels());
    $log = new AuditLog([
        'action' => 'admin.broadcast_notification_sent',
        'entity_type' => 'admin_broadcast',
        'entity_id' => 7,
        'new_values' => [
            'audience' => 'all_patients',
            'recipient_count' => 12,
            'title' => 'Clinic update',
        ],
    ]);

    expect($resolver->describe($log, 'Maya Admin (Admin)'))
        ->toBe('Maya Admin (Admin) sent a broadcast notification to all patients for 12 recipients titled "Clinic update".');
});

it('describes therapists-by-plan broadcasts with the plan name', function (): void {
    $resolver = new ActivityDescriptionResolver(new ActivityLabels());
    $log = new AuditLog([
        'action' => 'admin.broadcast_notification_sent',
        'entity_type' => 'admin_broadcast',
        'entity_id' => 8,
        'new_values' => [
            'audience' => 'therapists_by_plan',
            'plan_name' => 'Basic',
            'recipient_count' => 4,
            'title' => 'Plan perk',
        ],
    ]);

    expect($resolver->describe($log, 'Maya Admin (Admin)'))
        ->toBe('Maya Admin (Admin) sent a broadcast notification to therapists on the Basic plan for 4 recipients titled "Plan perk".');
});

it('falls back to readable labels for unknown audit actions', function (): void {
    $resolver = new ActivityDescriptionResolver(new ActivityLabels());
    $log = new AuditLog([
        'action' => 'custom.deep_audit_event',
        'entity_type' => 'injury',
        'entity_id' => 84,
    ]);

    expect($resolver->describe($log, 'System'))
        ->toBe('System performed custom deep audit event on Case #84.');
});
