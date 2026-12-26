<?php

use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentSource;
use App\Domains\Appointments\Enums\AppointmentType;

it('defaults a new appointment to a manual source with no clinic location', function () {
    $dto = new CreateAppointmentData(
        therapistId: 1,
        patientId: 2,
        guestPatientName: null,
        date: '2026-05-26',
        time: '10:00:00',
        duration: 45,
        type: AppointmentType::FollowUp,
        injuryId: null,
        notes: null,
        locationType: AppointmentLocationType::Clinic,
    );

    expect($dto->source)->toBe(AppointmentSource::Manual)
        ->and($dto->therapistLocationId)->toBeNull();
});

it('defaults patient reassignment off on update', function () {
    $dto = new UpdateAppointmentData(
        appointmentId: 10,
        date: '2026-05-28',
        time: '14:00:00',
        duration: 60,
        type: AppointmentType::FollowUp,
        injuryId: null,
        notes: null,
        locationType: AppointmentLocationType::Clinic,
    );

    expect($dto->updatePatient)->toBeFalse()
        ->and($dto->patientId)->toBeNull()
        ->and($dto->guestPatientName)->toBeNull();
});
