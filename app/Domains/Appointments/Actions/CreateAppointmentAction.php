<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\Interface\Services\IAppointmentService;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Users\Support\NameCasing;

class CreateAppointmentAction
{
    public function __construct(
        private readonly IAppointmentService $service,
    ) {}

    public function execute(CreateAppointmentData $data): AppointmentSchedule
    {
        $data = new CreateAppointmentData(
            therapistId: $data->therapistId,
            patientId: $data->patientId,
            guestPatientName: NameCasing::format($data->guestPatientName),
            date: $data->date,
            time: $data->time,
            duration: $data->duration,
            type: $data->type,
            injuryId: $data->injuryId,
            notes: $data->notes,
            locationType: $data->locationType,
            therapistLocationId: $data->therapistLocationId,
        );

        return $this->service->create($data);
    }
}
