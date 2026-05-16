<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\Medication\CreateMedicationAction;
use App\Domains\Patients\DTO\Medication\CreateMedicationData;
use App\Domains\Patients\Models\MedicationHistory;
use Illuminate\Support\Facades\DB;

it('creates a medication record with correct fields', function () {
    $patient = makePatient();

    $data = new CreateMedicationData(
        patientUserId: (int) $patient->user_id,
        medicationName: 'Paracetamol',
        dosage: '500mg',
        frequency: 'Daily',
        startDate: '2026-01-01',
        endDate: null,
    );

    $medication = app(CreateMedicationAction::class)->execute($data);

    expect($medication)->toBeInstanceOf(MedicationHistory::class)
        ->and($medication->medicationm_name)->toBe('Paracetamol')
        ->and($medication->dosage)->toBe('500mg');
});

it('persists medication using the medicationm_name column', function () {
    $patient = makePatient();

    $data = new CreateMedicationData(
        patientUserId: (int) $patient->user_id,
        medicationName: 'Aspirin',
        dosage: '100mg',
        frequency: null,
        startDate: null,
        endDate: null,
    );

    $medication = app(CreateMedicationAction::class)->execute($data);

    expect(DB::table('medication_history')->where('id', $medication->id)->exists())->toBeTrue();
});

it('returns a MedicationHistory model instance', function () {
    $patient = makePatient();

    $data = new CreateMedicationData(
        patientUserId: (int) $patient->user_id,
        medicationName: 'Vitamin D',
        dosage: null,
        frequency: null,
        startDate: null,
        endDate: null,
    );

    $result = app(CreateMedicationAction::class)->execute($data);

    expect($result)->toBeInstanceOf(MedicationHistory::class);
});
