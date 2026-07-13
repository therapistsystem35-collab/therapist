<?php

declare(strict_types=1);

use App\Domains\Injuries\Actions\CreateCaseAction;
use App\Domains\Injuries\DTO\CreateCaseData;
use App\Domains\Injuries\Models\Injury;
use App\Domains\System_Loggings\Models\AuditLog;
use Illuminate\Support\Facades\DB;

it('creates a case with correct fields for the authenticated therapist', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    $this->actingAs($therapist->user);

    $data = new CreateCaseData(
        patientUserId: (int) $patient->user_id,
        therapistUserId: 999,
        title: 'Shoulder case',
        diagnose: 'Rotator cuff',
        injuryType: 'Acute',
        bodyArea: 'Shoulder',
        severity: 'Moderate',
        cause: 'Fall',
        injuryDate: '2026-01-10',
        notes: 'Pain on elevation',
    );

    $case = app(CreateCaseAction::class)->execute($data);

    expect($case)->toBeInstanceOf(Injury::class)
        ->and($case->title)->toBe('Shoulder case')
        ->and($case->severity)->toBe('moderate')
        ->and($case->therapist_id)->toBe($therapist->user_id)
        ->and($case->user_id)->toBe($patient->user_id)
        ->and(AuditLog::query()->where('action', 'injury.opened')->where('entity_id', $case->id)->exists())->toBeTrue();
});

it('persists the injury record in the database', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $this->actingAs($therapist->user);

    $data = new CreateCaseData(
        patientUserId: (int) $patient->user_id,
        therapistUserId: (int) $therapist->user_id,
        title: 'Back pain',
        diagnose: null,
        injuryType: null,
        bodyArea: 'Knee',
        severity: null,
        cause: null,
        injuryDate: now()->subDay()->format('Y-m-d'),
        notes: null,
    );

    $case = app(CreateCaseAction::class)->execute($data);

    expect(DB::table('injuries')->where('id', $case->id)->exists())->toBeTrue();
});

it('returns an Injury model instance', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $this->actingAs($therapist->user);

    $data = new CreateCaseData(
        patientUserId: (int) $patient->user_id,
        therapistUserId: (int) $therapist->user_id,
        title: 'Case',
        diagnose: null,
        injuryType: null,
        bodyArea: 'Knee',
        severity: null,
        cause: null,
        injuryDate: now()->subDay()->format('Y-m-d'),
        notes: null,
    );

    expect(app(CreateCaseAction::class)->execute($data))->toBeInstanceOf(Injury::class);
});
