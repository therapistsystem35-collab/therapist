<?php

declare(strict_types=1);

use App\Domains\Patients\DTO\Medication\CreateMedicationData;

it('holds correct medication values after construction', function () {
    $data = new CreateMedicationData(
        patientUserId: 10,
        medicationName: 'Ibuprofen',
        dosage: '400mg',
        frequency: 'Twice daily',
        startDate: '2026-01-01',
        endDate: null,
    );

    expect($data->patientUserId)->toBe(10)
        ->and($data->medicationName)->toBe('Ibuprofen')
        ->and($data->dosage)->toBe('400mg')
        ->and($data->frequency)->toBe('Twice daily')
        ->and($data->endDate)->toBeNull();
});
