<?php

declare(strict_types=1);

use App\Domains\Injuries\DTO\CreateCaseData;

it('holds correct case values after construction', function () {
    $data = new CreateCaseData(
        patientUserId: 10,
        therapistUserId: 5,
        title: 'Knee injury',
        diagnose: 'ACL sprain',
        injuryType: 'Acute',
        bodyArea: 'Knee',
        severity: 'Moderate',
        cause: 'Sports',
        injuryDate: '2026-01-15',
        notes: 'Initial assessment',
        status: 'active',
    );

    expect($data->patientUserId)->toBe(10)
        ->and($data->title)->toBe('Knee injury')
        ->and($data->diagnose)->toBe('ACL sprain')
        ->and($data->status)->toBe('active');
});

it('defaults status to active when not specified', function () {
    $data = new CreateCaseData(
        patientUserId: 1,
        therapistUserId: 2,
        title: 'Case',
        diagnose: null,
        injuryType: null,
        bodyArea: null,
        severity: null,
        cause: null,
        injuryDate: null,
        notes: null,
    );

    expect($data->status)->toBe('active');
});
