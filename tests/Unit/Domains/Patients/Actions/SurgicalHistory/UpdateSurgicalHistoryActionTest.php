<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\SurgicalHistory\UpdateSurgicalHistoryAction;
use App\Domains\Patients\DTO\SurgicalHistory\UpdateSurgicalHistoryData;
use App\Domains\Patients\Models\SurgicalHistory;

it('updates surgical history fields in the database', function () {
    $record = SurgicalHistory::factory()->create(['surgery_name' => 'Old']);

    $data = new UpdateSurgicalHistoryData(
        surgeryName: 'New procedure',
        surgeryDate: '2025-01-01',
        hospital: 'New Hospital',
        surgeon: 'Dr. New',
        notes: 'Updated',
    );

    $updated = app(UpdateSurgicalHistoryAction::class)->execute($record, $data);

    expect($updated->surgery_name)->toBe('New procedure')
        ->and($updated->surgeon)->toBe('Dr. New');
});

it('returns the updated SurgicalHistory model', function () {
    $record = SurgicalHistory::factory()->create();

    $data = new UpdateSurgicalHistoryData(
        surgeryName: 'Procedure',
        surgeryDate: null,
        hospital: null,
        surgeon: null,
        notes: null,
    );

    expect(app(UpdateSurgicalHistoryAction::class)->execute($record, $data))
        ->toBeInstanceOf(SurgicalHistory::class);
});
