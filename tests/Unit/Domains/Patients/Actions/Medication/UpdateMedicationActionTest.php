<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\Medication\UpdateMedicationAction;
use App\Domains\Patients\DTO\Medication\UpdateMedicationData;
use App\Domains\Patients\Models\MedicationHistory;

it('updates medication fields in the database', function () {
    $patient = makePatient();
    $medication = MedicationHistory::factory()->create([
        'user_id' => $patient->user_id,
        'medicationm_name' => 'Old Drug',
    ]);

    $data = new UpdateMedicationData(
        medicationName: 'New Drug',
        dosage: '250mg',
        frequency: 'Twice daily',
        startDate: '2026-02-01',
        endDate: '2026-12-01',
    );

    $updated = app(UpdateMedicationAction::class)->execute($medication, $data);

    expect($updated->medicationm_name)->toBe('New Drug')
        ->and($updated->dosage)->toBe('250mg')
        ->and($updated->frequency)->toBe('Twice daily');
});

it('returns the updated MedicationHistory model', function () {
    $medication = MedicationHistory::factory()->create();

    $data = new UpdateMedicationData(
        medicationName: 'Updated',
        dosage: null,
        frequency: null,
        startDate: null,
        endDate: null,
    );

    $result = app(UpdateMedicationAction::class)->execute($medication, $data);

    expect($result)->toBeInstanceOf(MedicationHistory::class);
});
