<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\Rehabilitation\CreateRehabilitationAction;
use App\Domains\Patients\DTO\Rehabilitation\CreateRehabilitationData;
use App\Domains\Patients\Models\PreviousRehabilation;
use Illuminate\Support\Facades\DB;

it('creates a rehabilitation record with correct fields', function () {
    $patient = makePatient();

    $data = new CreateRehabilitationData(
        patientUserId: (int) $patient->user_id,
        condition: 'Lower back pain',
        treatmentType: 'Physiotherapy',
        duration: '6 weeks',
        clinic: 'Recovery Center',
        notes: 'Completed program',
    );

    $record = app(CreateRehabilitationAction::class)->execute($data);

    expect($record)->toBeInstanceOf(PreviousRehabilation::class)
        ->and($record->condition)->toBe('Lower back pain')
        ->and($record->clinic)->toBe('Recovery Center');
});

it('persists rehabilitation in the previous_rehabilation table', function () {
    $patient = makePatient();

    $data = new CreateRehabilitationData(
        patientUserId: (int) $patient->user_id,
        condition: 'Shoulder injury',
        treatmentType: null,
        duration: null,
        clinic: null,
        notes: null,
    );

    $record = app(CreateRehabilitationAction::class)->execute($data);

    expect(DB::table('previous_rehabilation')->where('id', $record->id)->exists())->toBeTrue();
});

it('returns a PreviousRehabilation model instance', function () {
    $patient = makePatient();

    $data = new CreateRehabilitationData(
        patientUserId: (int) $patient->user_id,
        condition: 'Knee rehab',
        treatmentType: null,
        duration: null,
        clinic: null,
        notes: null,
    );

    expect(app(CreateRehabilitationAction::class)->execute($data))->toBeInstanceOf(PreviousRehabilation::class);
});
