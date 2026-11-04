<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Patients\Actions\Patient\CreatePatientAction;
use App\Domains\Patients\Actions\Patient\UpdatePatientProfileDetailsAction;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\DTO\Patient\PhysioPatientListFilterData;
use App\Domains\Patients\Exceptions\PatientPracticeSettingRequiredException;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PhysioPatientListRepository;
use App\Domains\Therapists\Models\TherapistProfile;

it('rejects create when both practice settings are false', function (): void {
    $therapist = makeTherapistProfile();

    $data = new CreatePatientData(
        therapistUserId: (int) $therapist->user_id,
        firstName: 'No',
        middleName: null,
        lastName: 'Setting',
        dateOfBirth: '1990-05-01',
        gender: 'male',
        phone: '+96170001111',
        isClinicPatient: false,
        isPrivatePatient: false,
    );

    expect(fn () => app(CreatePatientAction::class)->execute($data))
        ->toThrow(PatientPracticeSettingRequiredException::class);
});

it('persists practice settings on create and includes them in patient.created audit payload', function (): void {
    $therapist = makeTherapistProfile();

    $patient = app(CreatePatientAction::class)->execute(new CreatePatientData(
        therapistUserId: (int) $therapist->user_id,
        firstName: 'Both',
        middleName: null,
        lastName: 'Settings',
        dateOfBirth: '1991-05-01',
        gender: 'female',
        phone: '+96170002222',
        isClinicPatient: true,
        isPrivatePatient: true,
    ));

    expect($patient->is_clinic_patient)->toBeTrue()
        ->and($patient->is_private_patient)->toBeTrue();

    $log = AuditLog::query()
        ->where('action', 'patient.created')
        ->where('entity_id', $patient->id)
        ->latest('id')
        ->first();

    expect($log)->not->toBeNull()
        ->and($log->new_values['is_clinic_patient'] ?? null)->toBeTrue()
        ->and($log->new_values['is_private_patient'] ?? null)->toBeTrue();
});

it('audits practice setting changes and skips audit when unrelated fields change', function (): void {
    $patient = makePatient();
    expect($patient->is_clinic_patient)->toBeTrue()
        ->and($patient->is_private_patient)->toBeFalse();

    app(UpdatePatientProfileDetailsAction::class)->executeAttributes($patient, [
        'note' => 'Note only',
        'is_clinic_patient' => true,
        'is_private_patient' => false,
    ]);

    expect(
        AuditLog::query()
            ->where('action', 'patient.practice_setting.changed')
            ->where('entity_id', $patient->id)
            ->exists()
    )->toBeFalse();

    app(UpdatePatientProfileDetailsAction::class)->executeAttributes($patient->fresh(['user']), [
        'note' => 'Still note',
        'is_clinic_patient' => true,
        'is_private_patient' => true,
    ]);

    $log = AuditLog::query()
        ->where('action', 'patient.practice_setting.changed')
        ->where('entity_id', $patient->id)
        ->latest('id')
        ->first();

    expect($log)->not->toBeNull()
        ->and($log->old_values['is_clinic_patient'] ?? null)->toBeTrue()
        ->and($log->old_values['is_private_patient'] ?? null)->toBeFalse()
        ->and($log->new_values['is_clinic_patient'] ?? null)->toBeTrue()
        ->and($log->new_values['is_private_patient'] ?? null)->toBeTrue();
});

it('filters physio patient list by practice type inclusively', function (): void {
    $therapist = TherapistProfile::factory()->create();
    $therapistUserId = (int) $therapist->user_id;

    $clinicOnly = Patient::factory()->clinicPatient()->create(['therapist_id' => $therapistUserId]);
    $privateOnly = Patient::factory()->privatePatient()->create(['therapist_id' => $therapistUserId]);
    $both = Patient::factory()->bothPracticeSettings()->create(['therapist_id' => $therapistUserId]);

    $repo = app(PhysioPatientListRepository::class);

    $clinicIds = $repo->listForTherapist(
        $therapistUserId,
        new PhysioPatientListFilterData(practiceTypeFilter: 'clinic'),
    )->getCollection()->pluck('id')->all();

    $privateIds = $repo->listForTherapist(
        $therapistUserId,
        new PhysioPatientListFilterData(practiceTypeFilter: 'private'),
    )->getCollection()->pluck('id')->all();

    $bothIds = $repo->listForTherapist(
        $therapistUserId,
        new PhysioPatientListFilterData(practiceTypeFilter: 'both'),
    )->getCollection()->pluck('id')->all();

    expect($clinicIds)->toContain($clinicOnly->id, $both->id)
        ->and($clinicIds)->not->toContain($privateOnly->id)
        ->and($privateIds)->toContain($privateOnly->id, $both->id)
        ->and($privateIds)->not->toContain($clinicOnly->id)
        ->and($bothIds)->toContain($both->id)
        ->and($bothIds)->not->toContain($clinicOnly->id, $privateOnly->id);
});
