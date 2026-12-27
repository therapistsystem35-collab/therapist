<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Patients\Actions\Admin\AdminCreatePatientAction;
use App\Domains\Patients\DTO\GuardianResolutionData;
use App\Domains\Patients\Exceptions\GuardianPhoneRefusedException;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\GuardianService;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;

describe('therapist path — guardian find-or-create + link', function (): void {
    it('creates a new guardian user, links the patient, and writes patient.guardian_linked audit', function (): void {
        $therapist = makeTherapistProfile();

        $patient = app(PatientService::class)->createForTherapist(
            therapistCreatePatientData((int) $therapist->user_id, guardianPatientData((int) $therapist->user_id, [
                'guardianPhone' => '+96178110001',
            ])),
        );

        $link = GuardianPatient::query()
            ->where('patient_id', $patient->id)
            ->sole();

        $guardianUser = User::query()->findOrFail($link->guardian_user_id);

        expect($guardianUser->first_name)->toBe('Rana')
            ->and($guardianUser->last_name)->toBe('Haddad')
            ->and($guardianUser->phone)->toBe('+96178110001')
            ->and($guardianUser->role)->toBe(UserRole::Patient)
            ->and($guardianUser->account_claimed_at)->toBeNull()
            ->and($link->relationship)->toBe('mother')
            ->and(Patient::query()->where('user_id', $guardianUser->id)->exists())->toBeFalse();

        $log = AuditLog::query()
            ->where('action', 'patient.guardian_linked')
            ->where('entity_id', $patient->id)
            ->sole();

        expect($log->new_values)->toMatchArray([
            'patient_id' => $patient->id,
            'guardian_user_id' => $guardianUser->id,
            'relationship' => 'mother',
            'guardian_was_existing' => false,
        ]);
    });

    it('reuses an existing guardian user without mutating their name and logs guardian_was_existing true', function (): void {
        $therapist = makeTherapistProfile();
        $existingGuardian = User::factory()->patient()->create([
            'first_name' => 'OnFile',
            'last_name' => 'Guardian',
            'phone' => '+96178222222',
        ]);

        $patient = app(PatientService::class)->createForTherapist(
            therapistCreatePatientData((int) $therapist->user_id, guardianPatientData((int) $therapist->user_id, [
                'guardianFirstName' => 'Typed',
                'guardianLastName' => 'Mismatch',
                'guardianPhone' => '+96178222222',
                'guardianConfirmed' => true,
                'guardianRelationship' => 'father',
            ])),
        );

        $link = GuardianPatient::query()->where('patient_id', $patient->id)->sole();

        expect($link->guardian_user_id)->toBe($existingGuardian->id)
            ->and($existingGuardian->fresh()->first_name)->toBe('OnFile')
            ->and($existingGuardian->fresh()->last_name)->toBe('Guardian');

        $log = AuditLog::query()
            ->where('action', 'patient.guardian_linked')
            ->where('entity_id', $patient->id)
            ->sole();

        expect($log->new_values['guardian_was_existing'])->toBeTrue()
            ->and($log->new_values['guardian_user_id'])->toBe($existingGuardian->id);
    });

    it('links a guardian who already has their own patient row with another therapist', function (): void {
        $therapistA = makeTherapistProfile();
        $therapistB = makeTherapistProfile();

        $existingGuardian = User::factory()->patient()->create([
            'first_name' => 'Dual',
            'last_name' => 'Role',
            'phone' => '+96178333333',
        ]);

        Patient::factory()->create([
            'user_id' => $existingGuardian->id,
            'therapist_id' => $therapistA->user_id,
        ]);

        $child = app(PatientService::class)->createForTherapist(
            therapistCreatePatientData((int) $therapistB->user_id, guardianPatientData((int) $therapistB->user_id, [
                'guardianPhone' => '+96178333333',
                'guardianConfirmed' => true,
                'guardianRelationship' => 'legal guardian',
            ])),
            therapistId: (int) $therapistB->user_id,
        );

        $link = GuardianPatient::query()->where('patient_id', $child->id)->sole();

        expect($link->guardian_user_id)->toBe($existingGuardian->id)
            ->and($link->relationship)->toBe('legal guardian')
            ->and(Patient::query()->where('user_id', $existingGuardian->id)->count())->toBe(1)
            ->and($child->user_id)->not->toBe($existingGuardian->id);
    });
});

describe('admin path — guardian find-or-create + link', function (): void {
    it('creates a new guardian user, links the patient, and writes patient.guardian_linked audit', function (): void {
        $therapist = makeTherapistProfile();

        app(AdminCreatePatientAction::class)->execute(
            adminCreatePatientData((int) $therapist->id, guardianPatientData((int) $therapist->id, [
                'guardianPhone' => '+96178444444',
            ])),
        );

        $patient = Patient::query()
            ->where('therapist_id', $therapist->user_id)
            ->whereHas('user', fn ($q) => $q->where('first_name', 'Minor'))
            ->firstOrFail();

        $link = GuardianPatient::query()->where('patient_id', $patient->id)->sole();
        $guardianUser = User::query()->findOrFail($link->guardian_user_id);

        expect($guardianUser->phone)->toBe('+96178444444')
            ->and($guardianUser->role)->toBe(UserRole::Patient)
            ->and(Patient::query()->where('user_id', $guardianUser->id)->exists())->toBeFalse();

        $log = AuditLog::query()
            ->where('action', 'patient.guardian_linked')
            ->where('entity_id', $patient->id)
            ->sole();

        expect($log->new_values['guardian_was_existing'])->toBeFalse();
    });

    it('reuses an existing guardian user without mutating their name and logs guardian_was_existing true', function (): void {
        $therapist = makeTherapistProfile();
        $existingGuardian = User::factory()->patient()->create([
            'first_name' => 'Stored',
            'last_name' => 'Parent',
            'phone' => '+96178555555',
        ]);

        app(AdminCreatePatientAction::class)->execute(
            adminCreatePatientData((int) $therapist->id, guardianPatientData((int) $therapist->id, [
                'guardianFirstName' => 'Different',
                'guardianLastName' => 'Input',
                'guardianPhone' => '+96178555555',
                'guardianConfirmed' => true,
            ])),
        );

        $patient = Patient::query()
            ->where('therapist_id', $therapist->user_id)
            ->whereHas('user', fn ($q) => $q->where('first_name', 'Minor'))
            ->firstOrFail();

        $link = GuardianPatient::query()->where('patient_id', $patient->id)->sole();

        expect($link->guardian_user_id)->toBe($existingGuardian->id)
            ->and($existingGuardian->fresh()->first_name)->toBe('Stored')
            ->and($existingGuardian->fresh()->last_name)->toBe('Parent');

        $log = AuditLog::query()
            ->where('action', 'patient.guardian_linked')
            ->where('entity_id', $patient->id)
            ->sole();

        expect($log->new_values['guardian_was_existing'])->toBeTrue();
    });

    it('links a guardian who already has their own patient row with another therapist', function (): void {
        $therapistA = makeTherapistProfile();
        $therapistB = makeTherapistProfile();

        $existingGuardian = User::factory()->patient()->create([
            'phone' => '+96178666666',
        ]);

        Patient::factory()->create([
            'user_id' => $existingGuardian->id,
            'therapist_id' => $therapistA->user_id,
        ]);

        app(AdminCreatePatientAction::class)->execute(
            adminCreatePatientData((int) $therapistB->id, guardianPatientData((int) $therapistB->id, [
                'guardianPhone' => '+96178666666',
                'guardianConfirmed' => true,
            ])),
        );

        $patient = Patient::query()
            ->where('therapist_id', $therapistB->user_id)
            ->whereHas('user', fn ($q) => $q->where('first_name', 'Minor'))
            ->firstOrFail();

        $link = GuardianPatient::query()->where('patient_id', $patient->id)->sole();

        expect($link->guardian_user_id)->toBe($existingGuardian->id)
            ->and(Patient::query()->where('user_id', $existingGuardian->id)->count())->toBe(1)
            ->and($patient->user_id)->not->toBe($existingGuardian->id);
    });

    it('returns the existing guardian link on a duplicate attempt without a second audit event', function (): void {
        $therapist = makeTherapistProfile();
        $guardianService = app(GuardianService::class);

        app(AdminCreatePatientAction::class)->execute(
            adminCreatePatientData((int) $therapist->id, guardianPatientData((int) $therapist->id, [
                'guardianPhone' => '+96178999991',
            ])),
        );

        $patient = Patient::query()
            ->where('therapist_id', $therapist->user_id)
            ->whereHas('user', fn ($q) => $q->where('first_name', 'Minor'))
            ->firstOrFail();

        $existingLink = GuardianPatient::query()->where('patient_id', $patient->id)->sole();
        $auditCountAfterCreate = AuditLog::query()
            ->where('action', 'patient.guardian_linked')
            ->where('entity_id', $patient->id)
            ->count();

        $secondLink = $guardianService->linkGuardianToPatient(
            (int) $existingLink->guardian_user_id,
            (int) $patient->id,
            'mother',
        );

        expect($secondLink->id)->toBe($existingLink->id)
            ->and(GuardianPatient::query()->where('patient_id', $patient->id)->count())->toBe(1)
            ->and(AuditLog::query()
                ->where('action', 'patient.guardian_linked')
                ->where('entity_id', $patient->id)
                ->count())->toBe($auditCountAfterCreate);
    });

    it('populates GuardianResolutionData::existingFullName when reusing an existing guardian phone', function (): void {
        $therapist = makeTherapistProfile();
        $holder = new class
        {
            public ?GuardianResolutionData $resolution = null;
        };

        $inner = app(GuardianService::class);
        $spy = Mockery::mock($inner)->makePartial();
        $spy->shouldReceive('resolveOrCreateGuardian')
            ->once()
            ->andReturnUsing(function (
                string $firstName,
                string $lastName,
                string $phone,
                bool $confirmed = false,
            ) use ($inner, $holder): GuardianResolutionData {
                $holder->resolution = $inner->resolveOrCreateGuardian($firstName, $lastName, $phone, $confirmed);

                return $holder->resolution;
            });
        app()->instance(GuardianService::class, $spy);

        User::factory()->patient()->create([
            'first_name' => 'Amal',
            'middle_name' => 'Marie',
            'last_name' => 'Gemayel',
            'phone' => '+96178999992',
        ]);

        app(AdminCreatePatientAction::class)->execute(
            adminCreatePatientData((int) $therapist->id, guardianPatientData((int) $therapist->id, [
                'guardianFirstName' => 'WrongFirst',
                'guardianLastName' => 'WrongLast',
                'guardianPhone' => '+96178999992',
                'guardianConfirmed' => true,
            ])),
        );

        expect($holder->resolution)->not->toBeNull()
            ->and($holder->resolution->wasExisting)->toBeTrue()
            ->and($holder->resolution->existingFullName)->toBe('Amal Marie Gemayel');
    });
});

describe('GuardianService::linkGuardianToPatient() idempotency', function (): void {
    it('returns the existing row on a duplicate link attempt without a second audit event', function (): void {
        $therapist = makeTherapistProfile();
        $guardianService = app(GuardianService::class);

        $patient = app(PatientService::class)->createForTherapist(
            therapistCreatePatientData((int) $therapist->user_id, guardianPatientData((int) $therapist->user_id, [
                'guardianPhone' => '+96178777777',
            ])),
        );

        $existingLink = GuardianPatient::query()->where('patient_id', $patient->id)->sole();
        $auditCountAfterCreate = AuditLog::query()
            ->where('action', 'patient.guardian_linked')
            ->where('entity_id', $patient->id)
            ->count();

        $secondLink = $guardianService->linkGuardianToPatient(
            (int) $existingLink->guardian_user_id,
            (int) $patient->id,
            'mother',
        );

        expect($secondLink->id)->toBe($existingLink->id)
            ->and(GuardianPatient::query()->count())->toBe(1)
            ->and(AuditLog::query()
                ->where('action', 'patient.guardian_linked')
                ->where('entity_id', $patient->id)
                ->count())->toBe($auditCountAfterCreate);
    });

    it('exposes existingFullName on GuardianResolutionData when the guardian user already exists', function (): void {
        $existingGuardian = User::factory()->patient()->create([
            'first_name' => 'Nadia',
            'middle_name' => 'Jean',
            'last_name' => 'Sleiman',
            'phone' => '+96178888888',
        ]);

        $resolution = app(GuardianService::class)->resolveOrCreateGuardian(
            'Wrong',
            'Name',
            '+96178888888',
            confirmed: true,
        );

        expect($resolution->wasExisting)->toBeTrue()
            ->and($resolution->userId)->toBe($existingGuardian->id)
            ->and($resolution->existingFullName)->toBe('Nadia Jean Sleiman');
    });

    it('refuses another person\'s number until the guardian is confirmed', function (): void {
        User::factory()->patient()->create(['first_name' => 'Nadia', 'last_name' => 'Sleiman', 'phone' => '+96178888877']);

        app(GuardianService::class)->resolveOrCreateGuardian('Wrong', 'Name', '+96178888877');
    })->throws(GuardianPhoneRefusedException::class);
});
