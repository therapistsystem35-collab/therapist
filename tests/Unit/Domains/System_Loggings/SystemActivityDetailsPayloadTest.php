<?php

declare(strict_types=1);

use App\Domains\System_Loggings\Support\SystemActivityDetailsPayload;

it('builds alpine details payload with category, entity display, and diff rows', function (): void {
    $payload = SystemActivityDetailsPayload::fromPresentedRow([
        'id' => 12,
        'row_number' => 3,
        'timestamp' => '2026-09-12 10:00',
        'actor' => 'Maya Admin (Admin)',
        'action' => 'admin.analytics_exported',
        'action_label' => 'Analytics Exported',
        'description' => 'Maya Admin (Admin) exported admin analytics as csv.',
        'entity_type' => 'admin_analytics',
        'entity_type_label' => 'Admin Analytics',
        'entity_id' => '42',
        'entity_label' => 'Admin Analytics #42',
        'entity_url' => null,
        'old_values' => '-',
        'new_values' => json_encode(['format' => 'csv'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
    ]);

    expect($payload['id'])->toBe(12)
        ->and($payload['row_number'])->toBe(3)
        ->and($payload['category'])->toBe('export')
        ->and($payload['entity_display_name'])->toBe('Admin Analytics')
        ->and($payload['diff_rows'])->toHaveCount(1)
        ->and($payload['diff_rows'][0]['field'])->toBe('format')
        ->and($payload['diff_rows'][0]['previous'])->toBe('Not recorded')
        ->and($payload['diff_rows'][0]['current'])->toBe('csv')
        ->and($payload['diff_rows'][0]['changed'])->toBeTrue();
});

it('overrides description and entity name for patient document uploads', function (): void {
    $payload = SystemActivityDetailsPayload::fromPresentedRow([
        'id' => 9,
        'row_number' => 1,
        'timestamp' => '2026-09-12 11:00',
        'actor' => 'Omar Patient (Patient)',
        'action' => 'patient.document_uploaded',
        'action_label' => 'Document Uploaded',
        'description' => 'fallback',
        'entity_type' => 'patient',
        'entity_type_label' => 'Patient #7',
        'entity_id' => '7',
        'entity_label' => 'Patient #7',
        'entity_url' => 'https://example.test/patients/7',
        'old_values' => '-',
        'new_values' => json_encode(['file_name' => 'scan.pdf'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
    ]);

    expect($payload['description'])->toBe('Omar Patient (Patient) uploaded a patient document: scan.pdf.')
        ->and($payload['entity_display_name'])->toBe('scan.pdf')
        ->and($payload['category'])->toBe('create')
        ->and($payload['entity_url'])->toBe('https://example.test/patients/7');
});
