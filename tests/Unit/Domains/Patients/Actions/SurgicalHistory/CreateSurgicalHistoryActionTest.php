<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\SurgicalHistory\CreateSurgicalHistoryAction;
use App\Domains\Patients\DTO\SurgicalHistory\CreateSurgicalHistoryData;
use App\Domains\Patients\Models\SurgicalHistory;
use Illuminate\Support\Facades\DB;

it('creates a surgical history record with correct fields', function () {
    $patient = makePatient();

    $data = new CreateSurgicalHistoryData(
        patientUserId: (int) $patient->user_id,
        surgeryName: 'ACL Reconstruction',
        surgeryDate: '2024-06-01',
        hospital: 'City Hospital',
        surgeon: 'Dr. Ali',
        notes: 'Successful',
    );

    $record = app(CreateSurgicalHistoryAction::class)->execute($data);

    expect($record)->toBeInstanceOf(SurgicalHistory::class)
        ->and($record->surgery_name)->toBe('ACL Reconstruction')
        ->and($record->hospital)->toBe('City Hospital');
});

it('persists surgical history in the database', function () {
    $patient = makePatient();

    $data = new CreateSurgicalHistoryData(
        patientUserId: (int) $patient->user_id,
        surgeryName: 'Appendectomy',
        surgeryDate: null,
        hospital: null,
        surgeon: null,
        notes: null,
    );

    $record = app(CreateSurgicalHistoryAction::class)->execute($data);

    expect(DB::table('surgical_history')->where('id', $record->id)->exists())->toBeTrue();
});

it('returns a SurgicalHistory model instance', function () {
    $patient = makePatient();

    $data = new CreateSurgicalHistoryData(
        patientUserId: (int) $patient->user_id,
        surgeryName: 'Knee scope',
        surgeryDate: null,
        hospital: null,
        surgeon: null,
        notes: null,
    );

    expect(app(CreateSurgicalHistoryAction::class)->execute($data))->toBeInstanceOf(SurgicalHistory::class);
});
