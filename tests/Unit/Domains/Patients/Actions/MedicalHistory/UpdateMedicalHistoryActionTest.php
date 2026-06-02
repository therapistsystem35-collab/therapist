<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\MedicalHistory\UpdateMedicalHistoryAction;
use App\Domains\Patients\DTO\MedicalHistory\UpdateMedicalHistoryData;
use App\Domains\Patients\Models\MedicalHistory;

it('updates medical history fields in the database', function () {
    $record = MedicalHistory::factory()->chronic()->create(['notes' => 'Initial']);

    $data = new UpdateMedicalHistoryData(
        chronicDisease: 'Updated disease',
        allergies: null,
        since: '2018-03-20',
        notes: 'Updated notes',
    );

    $updated = app(UpdateMedicalHistoryAction::class)->execute($record, $data);

    expect($updated->chronic_disease)->toBe('Updated disease')
        ->and($updated->since?->format('Y-m-d'))->toBe('2018-03-20')
        ->and($updated->notes)->toBe('Updated notes');
});

it('returns the updated MedicalHistory model', function () {
    $record = MedicalHistory::factory()->allergy()->create();

    $data = new UpdateMedicalHistoryData(
        chronicDisease: null,
        allergies: 'Shellfish',
        since: '2021-01-01',
        notes: 'Severe reaction',
    );

    $result = app(UpdateMedicalHistoryAction::class)->execute($record, $data);

    expect($result)->toBeInstanceOf(MedicalHistory::class)
        ->and($result->allergies)->toBe('Shellfish')
        ->and($result->notes)->toBe('Severe reaction');
});
