<?php

declare(strict_types=1);

use App\Domains\Patients\DTO\MedicalHistory\CreateMedicalHistoryData;

it('holds correct medical history values after construction', function () {
    $data = new CreateMedicalHistoryData(
        patientUserId: 3,
        chronicDisease: 'Diabetes',
        allergies: null,
        since: '2020-01-15',
        notes: 'Patient is compliant',
    );

    expect($data->patientUserId)->toBe(3)
        ->and($data->chronicDisease)->toBe('Diabetes')
        ->and($data->since)->toBe('2020-01-15')
        ->and($data->notes)->toBe('Patient is compliant');
});

it('allows all optional fields to be null', function () {
    $data = new CreateMedicalHistoryData(
        patientUserId: 1,
        chronicDisease: null,
        allergies: null,
        since: null,
        notes: null,
    );

    expect($data->notes)->toBeNull();
});
