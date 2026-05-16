<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\MedicalHistory\CreateMedicalHistoryAction;
use App\Domains\Patients\DTO\MedicalHistory\CreateMedicalHistoryData;
use App\Domains\Patients\Models\MedicalHistory;
use Illuminate\Support\Facades\DB;

it('creates a medical history record with correct fields', function () {
    $patient = makePatient();

    $data = new CreateMedicalHistoryData(
        patientUserId: (int) $patient->user_id,
        chronicDisease: 'Asthma',
        allergies: 'Dust',
        familyHistory: null,
        smokingStatus: 'Never',
        alchoholUse: 'None',
        bloodType: 'A+',
        notes: 'Mild symptoms',
    );

    $record = app(CreateMedicalHistoryAction::class)->execute($data);

    expect($record)->toBeInstanceOf(MedicalHistory::class)
        ->and($record->chronic_disease)->toBe('Asthma')
        ->and($record->alchohol_use)->toBe('None');
});

it('persists medical history in the database', function () {
    $patient = makePatient();

    $data = new CreateMedicalHistoryData(
        patientUserId: (int) $patient->user_id,
        chronicDisease: 'Hypertension',
        allergies: null,
        familyHistory: null,
        smokingStatus: null,
        alchoholUse: null,
        bloodType: null,
        notes: null,
    );

    $record = app(CreateMedicalHistoryAction::class)->execute($data);

    expect(DB::table('medical_history')->where('id', $record->id)->exists())->toBeTrue();
});

it('returns a MedicalHistory model instance', function () {
    $patient = makePatient();

    $data = new CreateMedicalHistoryData(
        patientUserId: (int) $patient->user_id,
        chronicDisease: null,
        allergies: null,
        familyHistory: null,
        smokingStatus: null,
        alchoholUse: null,
        bloodType: null,
        notes: 'Note',
    );

    $result = app(CreateMedicalHistoryAction::class)->execute($data);

    expect($result)->toBeInstanceOf(MedicalHistory::class);
});
