<?php

declare(strict_types=1);

use App\Domains\Patients\DTO\MedicalHistory\CreateMedicalHistoryData;

it('holds correct medical history values after construction', function () {
    $data = new CreateMedicalHistoryData(
        patientUserId: 3,
        chronicDisease: 'Diabetes',
        allergies: 'Penicillin',
        familyHistory: 'Hypertension',
        smokingStatus: 'Never',
        alchoholUse: 'Occasional',
        notes: 'Patient is compliant',
    );

    expect($data->patientUserId)->toBe(3)
        ->and($data->chronicDisease)->toBe('Diabetes')
        ->and($data->alchoholUse)->toBe('Occasional')
        ->and($data->notes)->toBe('Patient is compliant');
});

it('allows all optional fields to be null', function () {
    $data = new CreateMedicalHistoryData(
        patientUserId: 1,
        chronicDisease: null,
        allergies: null,
        familyHistory: null,
        smokingStatus: null,
        alchoholUse: null,
        notes: null,
    );

    expect($data->alchoholUse)->toBeNull()
        ->and($data->notes)->toBeNull();
});
