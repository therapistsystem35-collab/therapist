<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\MedicalHistory\UpdateMedicalHistoryAction;
use App\Domains\Patients\DTO\MedicalHistory\UpdateMedicalHistoryData;
use App\Domains\Patients\Models\MedicalHistory;

it('updates medical history fields in the database', function () {
    $record = MedicalHistory::factory()->create(['alchohol_use' => 'None']);

    $data = new UpdateMedicalHistoryData(
        chronicDisease: 'Updated disease',
        allergies: 'Peanuts',
        familyHistory: 'Heart disease',
        smokingStatus: 'Former',
        alchoholUse: 'Occasional',
        bloodType: 'B+',
        notes: 'Updated notes',
    );

    $updated = app(UpdateMedicalHistoryAction::class)->execute($record, $data);

    expect($updated->alchohol_use)->toBe('Occasional')
        ->and($updated->notes)->toBe('Updated notes');
});

it('returns the updated MedicalHistory model', function () {
    $record = MedicalHistory::factory()->create();

    $data = new UpdateMedicalHistoryData(
        chronicDisease: null,
        allergies: null,
        familyHistory: null,
        smokingStatus: null,
        alchoholUse: null,
        bloodType: null,
        notes: 'Only note',
    );

    $result = app(UpdateMedicalHistoryAction::class)->execute($record, $data);

    expect($result)->toBeInstanceOf(MedicalHistory::class)
        ->and($result->notes)->toBe('Only note');
});
