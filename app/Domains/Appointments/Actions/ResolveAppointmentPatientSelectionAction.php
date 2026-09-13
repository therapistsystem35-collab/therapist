<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\DTO\ResolveAppointmentPatientSelectionData;
use App\Domains\Appointments\DTO\ResolvedAppointmentPatientSelection;
use App\Domains\Appointments\Support\AppointmentFieldGuard;
use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\Patients\Repositories\PhysioPatientListRepository;
use Illuminate\Validation\ValidationException;

final class ResolveAppointmentPatientSelectionAction
{
    public function __construct(
        private readonly PatientRepository $patients,
        private readonly PhysioPatientListRepository $patientList,
    ) {}

    public function execute(ResolveAppointmentPatientSelectionData $data): ResolvedAppointmentPatientSelection
    {
        if ($data->selectedPatientId > 0) {
            if ($this->patients->findByOwningTherapist(
                $data->selectedPatientId,
                $data->therapistId,
            ) === null) {
                return ResolvedAppointmentPatientSelection::notFound();
            }

            return new ResolvedAppointmentPatientSelection(
                patientId: $data->selectedPatientId,
                guestPatientName: null,
                autoLinkedFromTypedName: false,
            );
        }

        $typedName = trim($data->typedGuestName);
        $resolution = AppointmentFieldGuard::resolveOwnedPatientForTypedGuestName(
            $data->therapistId,
            $typedName,
            $this->patientList,
        );

        if ($resolution->isAmbiguous) {
            throw ValidationException::withMessages([
                'newPatient' => AppointmentFieldGuard::ambiguousOwnedPatientNameMessage($typedName),
            ]);
        }

        if ($resolution->patientId !== null) {
            return new ResolvedAppointmentPatientSelection(
                patientId: $resolution->patientId,
                guestPatientName: null,
                autoLinkedFromTypedName: true,
            );
        }

        return new ResolvedAppointmentPatientSelection(
            patientId: null,
            guestPatientName: $typedName,
            autoLinkedFromTypedName: false,
        );
    }
}
