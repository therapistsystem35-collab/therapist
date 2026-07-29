<?php

declare(strict_types=1);

use App\Domains\System_Loggings\Support\ActivityLabels;

it('provides friendly action and entity labels with readable fallbacks', function (): void {
    $labels = new ActivityLabels();

    expect($labels->actionLabel('patient.case_report_viewed'))->toBe('Case Report Viewed')
        ->and($labels->actionLabel('custom.deep_audit_event'))->toBe('Custom Deep Audit Event')
        ->and($labels->entityLabel('injury'))->toBe('Case')
        ->and($labels->entityLabel(App\Domains\Patients\Models\Patient::class))->toBe('Patient');
});

it('returns sorted labeled filter options keyed by raw values', function (): void {
    $labels = new ActivityLabels();

    expect($labels->labelActionOptions([
        'password_recovery.otp_sent',
        'admin.analytics_exported',
    ]))->toBe([
        'admin.analytics_exported' => 'Analytics Exported',
        'password_recovery.otp_sent' => 'Password Recovery Code Sent',
    ]);
});
