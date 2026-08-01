<?php

declare(strict_types=1);

use App\Domains\Injuries\DTO\UpdateCaseData;

it('holds correct update values after construction', function () {
    $data = new UpdateCaseData(
        title: 'Updated title',
        diagnose: 'Updated diagnose',
        injuryType: 'Chronic',
        bodyArea: 'Back',
        severity: 'Mild',
        cause: 'Posture',
        injuryDate: '2026-02-01',
        notes: 'Follow-up',
        status: 'closed',
        endDate: '2026-06-01',
        dischargeSummary: 'Discharged in good condition.',
    );

    expect($data->title)->toBe('Updated title')
        ->and($data->status)->toBe('closed')
        ->and($data->endDate)->toBe('2026-06-01')
        ->and($data->dischargeSummary)->toBe('Discharged in good condition.');
});

it('allows all fields to be null for partial updates', function () {
    $data = new UpdateCaseData(
        title: null,
        diagnose: null,
        injuryType: null,
        bodyArea: null,
        severity: null,
        cause: null,
        injuryDate: null,
        notes: null,
        status: null,
        endDate: null,
        dischargeSummary: null,
    );

    expect($data->title)->toBeNull()
        ->and($data->status)->toBeNull()
        ->and($data->dischargeSummary)->toBeNull();
});
