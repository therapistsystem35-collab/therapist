<?php

use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentType;

// ═════════════════════════════════════════════════════════════════════════════
// CreateAppointmentData
// ═════════════════════════════════════════════════════════════════════════════

describe('CreateAppointmentData', function () {

    // ── Construction ──────────────────────────────────────────────────────────

    it('constructs with all fields', function () {
        $dto = new CreateAppointmentData(
            therapistId: 1,
            patientId:   2,
            guestPatientName: null,
            date:        '2026-05-26',
            time:        '10:00:00',
            duration:    45,
            type:        AppointmentType::FollowUp,
            injuryId:    null,
            notes:       null,
            locationType: AppointmentLocationType::Clinic,
        );

        expect($dto->therapistId)->toBe(1);
        expect($dto->patientId)->toBe(2);
        expect($dto->date)->toBe('2026-05-26');
        expect($dto->time)->toBe('10:00:00');
        expect($dto->duration)->toBe(45);
        expect($dto->type)->toBe(AppointmentType::FollowUp);
        expect($dto->injuryId)->toBeNull();
        expect($dto->notes)->toBeNull();
    });

    it('constructs with optional fields set', function () {
        $dto = new CreateAppointmentData(
            therapistId: 1,
            patientId:   2,
            guestPatientName: null,
            date:        '2026-05-26',
            time:        '10:00:00',
            duration:    60,
            type:        AppointmentType::Initial,
            injuryId:    5,
            notes:       'Patient arrives at 9:50',
            locationType: AppointmentLocationType::Clinic,
        );

        expect($dto->injuryId)->toBe(5);
        expect($dto->notes)->toBe('Patient arrives at 9:50');
    });

    it('accepts all four appointment types', function () {
        foreach (AppointmentType::cases() as $type) {
            $dto = new CreateAppointmentData(
                therapistId: 1,
                patientId:   2,
                guestPatientName: null,
                date:        '2026-05-26',
                time:        '10:00:00',
                duration:    45,
                type:        $type,
                injuryId:    null,
                notes:       null,
                locationType: AppointmentLocationType::Clinic,
            );

            expect($dto->type)->toBe($type);
        }
    });

    // ── Readonly ──────────────────────────────────────────────────────────────

    it('is readonly — therapistId cannot be changed', function () {
        $dto = new CreateAppointmentData(
            therapistId: 1,
            patientId:   2,
            guestPatientName: null,
            date:        '2026-05-26',
            time:        '10:00:00',
            duration:    45,
            type:        AppointmentType::FollowUp,
            injuryId:    null,
            notes:       null,
            locationType: AppointmentLocationType::Clinic,
        );

        expect(fn() => $dto->therapistId = 99)->toThrow(\Error::class);
    });

    it('is readonly — patientId cannot be changed', function () {
        $dto = new CreateAppointmentData(
            therapistId: 1,
            patientId:   2,
            guestPatientName: null,
            date:        '2026-05-26',
            time:        '10:00:00',
            duration:    45,
            type:        AppointmentType::FollowUp,
            injuryId:    null,
            notes:       null,
            locationType: AppointmentLocationType::Clinic,
        );

        expect(fn() => $dto->patientId = 99)->toThrow(\Error::class);
    });

    // ── What is NOT in this DTO ───────────────────────────────────────────────

    it('has no status property', function () {
        $dto = new CreateAppointmentData(
            therapistId: 1,
            patientId:   2,
            guestPatientName: null,
            date:        '2026-05-26',
            time:        '10:00:00',
            duration:    45,
            type:        AppointmentType::FollowUp,
            injuryId:    null,
            notes:       null,
            locationType: AppointmentLocationType::Clinic,
        );

        expect(property_exists($dto, 'status'))->toBeFalse();
    });

    it('has no workoutSessionId property', function () {
        $dto = new CreateAppointmentData(
            therapistId: 1,
            patientId:   2,
            guestPatientName: null,
            date:        '2026-05-26',
            time:        '10:00:00',
            duration:    45,
            type:        AppointmentType::FollowUp,
            injuryId:    null,
            notes:       null,
            locationType: AppointmentLocationType::Clinic,
        );

        expect(property_exists($dto, 'workoutSessionId'))->toBeFalse();
    });

    it('has no fromArray method', function () {
        expect(method_exists(CreateAppointmentData::class, 'fromArray'))->toBeFalse();
    });

    it('has no toArray method', function () {
        expect(method_exists(CreateAppointmentData::class, 'toArray'))->toBeFalse();
    });

    // ── Properties are typed correctly ────────────────────────────────────────

    it('therapistId is an int', function () {
        $dto = new CreateAppointmentData(
            therapistId: 1,
            patientId:   2,
            guestPatientName: null,
            date:        '2026-05-26',
            time:        '10:00:00',
            duration:    45,
            type:        AppointmentType::FollowUp,
            injuryId:    null,
            notes:       null,
            locationType: AppointmentLocationType::Clinic,
        );

        expect($dto->therapistId)->toBeInt();
    });

    it('duration is an int', function () {
        $dto = new CreateAppointmentData(
            therapistId: 1,
            patientId:   2,
            guestPatientName: null,
            date:        '2026-05-26',
            time:        '10:00:00',
            duration:    45,
            type:        AppointmentType::FollowUp,
            injuryId:    null,
            notes:       null,
            locationType: AppointmentLocationType::Clinic,
        );

        expect($dto->duration)->toBeInt();
    });

    it('type is an AppointmentType enum instance', function () {
        $dto = new CreateAppointmentData(
            therapistId: 1,
            patientId:   2,
            guestPatientName: null,
            date:        '2026-05-26',
            time:        '10:00:00',
            duration:    45,
            type:        AppointmentType::Initial,
            injuryId:    null,
            notes:       null,
            locationType: AppointmentLocationType::Clinic,
        );

        expect($dto->type)->toBeInstanceOf(AppointmentType::class);
    });

    it('injuryId accepts null', function () {
        $dto = new CreateAppointmentData(
            therapistId: 1,
            patientId:   2,
            guestPatientName: null,
            date:        '2026-05-26',
            time:        '10:00:00',
            duration:    45,
            type:        AppointmentType::FollowUp,
            injuryId:    null,
            notes:       null,
            locationType: AppointmentLocationType::Clinic,
        );

        expect($dto->injuryId)->toBeNull();
    });

    it('injuryId accepts an integer', function () {
        $dto = new CreateAppointmentData(
            therapistId: 1,
            patientId:   2,
            guestPatientName: null,
            date:        '2026-05-26',
            time:        '10:00:00',
            duration:    45,
            type:        AppointmentType::FollowUp,
            injuryId:    7,
            notes:       null,
            locationType: AppointmentLocationType::Clinic,
        );

        expect($dto->injuryId)->toBe(7);
    });

    it('notes accepts null', function () {
        $dto = new CreateAppointmentData(
            therapistId: 1,
            patientId:   2,
            guestPatientName: null,
            date:        '2026-05-26',
            time:        '10:00:00',
            duration:    45,
            type:        AppointmentType::FollowUp,
            injuryId:    null,
            notes:       null,
            locationType: AppointmentLocationType::Clinic,
        );

        expect($dto->notes)->toBeNull();
    });

    it('notes accepts a string', function () {
        $dto = new CreateAppointmentData(
            therapistId: 1,
            patientId:   2,
            guestPatientName: null,
            date:        '2026-05-26',
            time:        '10:00:00',
            duration:    45,
            type:        AppointmentType::FollowUp,
            injuryId:    null,
            notes:       'Bring x-ray',
            locationType: AppointmentLocationType::Clinic,
        );

        expect($dto->notes)->toBe('Bring x-ray');
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// UpdateAppointmentData
// ═════════════════════════════════════════════════════════════════════════════

describe('UpdateAppointmentData', function () {

    // ── Construction ──────────────────────────────────────────────────────────

    it('constructs with all fields', function () {
        $dto = new UpdateAppointmentData(
            appointmentId: 10,
            date:          '2026-05-28',
            time:          '14:00:00',
            duration:      60,
            type:          AppointmentType::ReAssessment,
            injuryId:      null,
            notes:         null,
            locationType: AppointmentLocationType::Clinic,
        );

        expect($dto->appointmentId)->toBe(10);
        expect($dto->date)->toBe('2026-05-28');
        expect($dto->time)->toBe('14:00:00');
        expect($dto->duration)->toBe(60);
        expect($dto->type)->toBe(AppointmentType::ReAssessment);
        expect($dto->injuryId)->toBeNull();
        expect($dto->notes)->toBeNull();
    });

    it('constructs with injuryId set to explicitly unlink a case', function () {
        // null injuryId means "remove the case link" — this is intentional
        $dto = new UpdateAppointmentData(
            appointmentId: 10,
            date:          '2026-05-28',
            time:          '14:00:00',
            duration:      60,
            type:          AppointmentType::FollowUp,
            injuryId:      null,
            notes:         null,
            locationType: AppointmentLocationType::Clinic,
        );

        expect($dto->injuryId)->toBeNull();
    });

    it('constructs with notes set to explicitly clear notes', function () {
        $dto = new UpdateAppointmentData(
            appointmentId: 10,
            date:          '2026-05-28',
            time:          '14:00:00',
            duration:      60,
            type:          AppointmentType::FollowUp,
            injuryId:      null,
            notes:         null,
            locationType: AppointmentLocationType::Clinic,
        );

        expect($dto->notes)->toBeNull();
    });

    // ── Readonly ──────────────────────────────────────────────────────────────

    it('is readonly — appointmentId cannot be changed', function () {
        $dto = new UpdateAppointmentData(
            appointmentId: 10,
            date:          '2026-05-28',
            time:          '14:00:00',
            duration:      60,
            type:          AppointmentType::FollowUp,
            injuryId:      null,
            notes:         null,
            locationType: AppointmentLocationType::Clinic,
        );

        expect(fn() => $dto->appointmentId = 99)->toThrow(\Error::class);
    });

    // ── What is NOT in this DTO ───────────────────────────────────────────────

    it('defaults patient reassignment off', function () {
        $dto = new UpdateAppointmentData(
            appointmentId: 10,
            date:          '2026-05-28',
            time:          '14:00:00',
            duration:      60,
            type:          AppointmentType::FollowUp,
            injuryId:      null,
            notes:         null,
            locationType: AppointmentLocationType::Clinic,
        );

        expect($dto->updatePatient)->toBeFalse()
            ->and($dto->patientId)->toBeNull()
            ->and($dto->guestPatientName)->toBeNull();
    });

    it('has no therapistId property', function () {
        $dto = new UpdateAppointmentData(
            appointmentId: 10,
            date:          '2026-05-28',
            time:          '14:00:00',
            duration:      60,
            type:          AppointmentType::FollowUp,
            injuryId:      null,
            notes:         null,
            locationType: AppointmentLocationType::Clinic,
        );

        expect(property_exists($dto, 'therapistId'))->toBeFalse();
    });

    it('has no status property', function () {
        $dto = new UpdateAppointmentData(
            appointmentId: 10,
            date:          '2026-05-28',
            time:          '14:00:00',
            duration:      60,
            type:          AppointmentType::FollowUp,
            injuryId:      null,
            notes:         null,
            locationType: AppointmentLocationType::Clinic,
        );

        expect(property_exists($dto, 'status'))->toBeFalse();
    });

    it('has no workoutSessionId property', function () {
        $dto = new UpdateAppointmentData(
            appointmentId: 10,
            date:          '2026-05-28',
            time:          '14:00:00',
            duration:      60,
            type:          AppointmentType::FollowUp,
            injuryId:      null,
            notes:         null,
            locationType: AppointmentLocationType::Clinic,
        );

        expect(property_exists($dto, 'workoutSessionId'))->toBeFalse();
    });

    it('has no fromArray method', function () {
        expect(method_exists(UpdateAppointmentData::class, 'fromArray'))->toBeFalse();
    });

    it('has no toArray method', function () {
        expect(method_exists(UpdateAppointmentData::class, 'toArray'))->toBeFalse();
    });

    // ── Properties are typed correctly ────────────────────────────────────────

    it('appointmentId is an int', function () {
        $dto = new UpdateAppointmentData(
            appointmentId: 10,
            date:          '2026-05-28',
            time:          '14:00:00',
            duration:      60,
            type:          AppointmentType::FollowUp,
            injuryId:      null,
            notes:         null,
            locationType: AppointmentLocationType::Clinic,
        );

        expect($dto->appointmentId)->toBeInt();
    });

    it('type is an AppointmentType enum instance', function () {
        $dto = new UpdateAppointmentData(
            appointmentId: 10,
            date:          '2026-05-28',
            time:          '14:00:00',
            duration:      60,
            type:          AppointmentType::Discharge,
            injuryId:      null,
            notes:         null,
            locationType: AppointmentLocationType::Clinic,
        );

        expect($dto->type)->toBeInstanceOf(AppointmentType::class);
        expect($dto->type)->toBe(AppointmentType::Discharge);
    });

    it('accepts all four appointment types', function () {
        foreach (AppointmentType::cases() as $type) {
            $dto = new UpdateAppointmentData(
                appointmentId: 10,
                date:          '2026-05-28',
                time:          '14:00:00',
                duration:      60,
                type:          $type,
                injuryId:      null,
                notes:         null,
            locationType: AppointmentLocationType::Clinic,
            );

            expect($dto->type)->toBe($type);
        }
    });
});
