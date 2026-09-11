<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\Admin\AdminCreatePatientAction;
use App\Domains\Patients\Exceptions\PatientContactRequiredException;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use Illuminate\Support\Facades\DB;

describe('therapist path — PatientService::createForTherapist()', function (): void {
    it('allows phone-only creation without guardian fields', function (): void {
        $therapist = makeTherapistProfile();

        $patient = app(IPatientService::class)->createForTherapist(
            therapistCreatePatientData((int) $therapist->user_id, [
                'phone' => '+96171110001',
            ]),
        );

        expect($patient)->toBeInstanceOf(Patient::class)
            ->and($patient->user->phone)->toBe('+96171110001');
    });

    it('allows null phone when a complete guardian set is provided and creates a guardian link', function (): void {
        $therapist = makeTherapistProfile();

        $patient = app(IPatientService::class)->createForTherapist(
            therapistCreatePatientData((int) $therapist->user_id, [
                'phone' => null,
                'firstName' => 'Minor',
                'lastName' => 'Dependent',
                'guardianFirstName' => 'Rana',
                'guardianLastName' => 'Haddad',
                'guardianPhone' => '+96170333333',
                'guardianRelationship' => 'mother',
            ]),
        );

        expect($patient)->toBeInstanceOf(Patient::class)
            ->and($patient->user->phone)->toBeNull()
            ->and(GuardianPatient::query()->where('patient_id', $patient->id)->exists())->toBeTrue();
    });

    it('throws when phone and guardian fields are all absent', function (): void {
        $therapist = makeTherapistProfile();
        $before = patientCreationTableCounts();

        expect(fn () => app(IPatientService::class)->createForTherapist(
            therapistCreatePatientData((int) $therapist->user_id, [
                'phone' => null,
            ]),
        ))->toThrow(PatientContactRequiredException::class);

        $after = patientCreationTableCounts();

        expect($after)->toBe($before);
    });

    it('throws when guardian fields are only partially provided', function (): void {
        $therapist = makeTherapistProfile();
        $before = patientCreationTableCounts();

        expect(fn () => app(IPatientService::class)->createForTherapist(
            therapistCreatePatientData((int) $therapist->user_id, [
                'phone' => null,
                'guardianPhone' => '+96170444444',
            ]),
        ))->toThrow(PatientContactRequiredException::class);

        $after = patientCreationTableCounts();

        expect($after)->toBe($before);
    });

    it('allows phone and a complete guardian set together', function (): void {
        $therapist = makeTherapistProfile();

        $patient = app(IPatientService::class)->createForTherapist(
            therapistCreatePatientData((int) $therapist->user_id, [
                'phone' => '+96171555555',
                'guardianFirstName' => 'Samir',
                'guardianLastName' => 'Nasser',
                'guardianPhone' => '+96170666666',
                'guardianRelationship' => 'father',
            ]),
        );

        expect($patient->user->phone)->toBe('+96171555555')
            ->and(GuardianPatient::query()->where('patient_id', $patient->id)->exists())->toBeTrue();
    });
});

describe('admin path — AdminCreatePatientAction::execute()', function (): void {
    it('rejects a non-lebanese phone before persistence', function (): void {
        $therapist = makeTherapistProfile();
        $before = patientCreationTableCounts();

        expect(fn () => app(AdminCreatePatientAction::class)->execute(
            adminCreatePatientData((int) $therapist->id, ['phone' => '+22507000808']),
        ))->toThrow(\Illuminate\Validation\ValidationException::class);

        expect(patientCreationTableCounts())->toBe($before);
    });

    it('allows phone-only creation without guardian fields', function (): void {
        $therapist = makeTherapistProfile();

        app(AdminCreatePatientAction::class)->execute(
            adminCreatePatientData((int) $therapist->id, [
                'phone' => '+96172220001',
            ]),
        );

        $patient = Patient::query()
            ->where('therapist_id', $therapist->user_id)
            ->whereHas('user', fn ($q) => $q->where('phone', '+96172220001'))
            ->first();

        expect($patient)->not->toBeNull();
    });

    it('allows null phone when a complete guardian set is provided and creates a guardian link', function (): void {
        $therapist = makeTherapistProfile();

        app(AdminCreatePatientAction::class)->execute(
            adminCreatePatientData((int) $therapist->id, [
                'phone' => null,
                'firstName' => 'Minor',
                'lastName' => 'Dependent',
                'guardianFirstName' => 'Lina',
                'guardianLastName' => 'Saleh',
                'guardianPhone' => '+96173333333',
                'guardianRelationship' => 'mother',
            ]),
        );

        $patient = Patient::query()
            ->where('therapist_id', $therapist->user_id)
            ->whereHas('user', fn ($q) => $q
                ->where('first_name', 'Minor')
                ->whereNull('phone'))
            ->first();

        expect($patient)->not->toBeNull()
            ->and(GuardianPatient::query()->where('patient_id', $patient->id)->exists())->toBeTrue();
    });

    it('throws when phone and guardian fields are all absent', function (): void {
        $therapist = makeTherapistProfile();
        $before = patientCreationTableCounts();

        expect(fn () => app(AdminCreatePatientAction::class)->execute(
            adminCreatePatientData((int) $therapist->id, [
                'phone' => null,
            ]),
        ))->toThrow(PatientContactRequiredException::class);

        $after = patientCreationTableCounts();

        expect($after)->toBe($before);
    });

    it('throws when guardian fields are only partially provided', function (): void {
        $therapist = makeTherapistProfile();
        $before = patientCreationTableCounts();

        expect(fn () => app(AdminCreatePatientAction::class)->execute(
            adminCreatePatientData((int) $therapist->id, [
                'phone' => null,
                'guardianPhone' => '+96174444444',
            ]),
        ))->toThrow(PatientContactRequiredException::class);

        $after = patientCreationTableCounts();

        expect($after)->toBe($before);
    });

    it('allows phone and a complete guardian set together', function (): void {
        $therapist = makeTherapistProfile();

        app(AdminCreatePatientAction::class)->execute(
            adminCreatePatientData((int) $therapist->id, [
                'phone' => '+96175555555',
                'guardianFirstName' => 'Nadim',
                'guardianLastName' => 'Khoury',
                'guardianPhone' => '+96176666666',
                'guardianRelationship' => 'father',
            ]),
        );

        $patient = Patient::query()
            ->where('therapist_id', $therapist->user_id)
            ->whereHas('user', fn ($q) => $q->where('phone', '+96175555555'))
            ->first();

        expect($patient)->not->toBeNull()
            ->and(GuardianPatient::query()->where('patient_id', $patient->id)->exists())->toBeTrue();
    });
});
