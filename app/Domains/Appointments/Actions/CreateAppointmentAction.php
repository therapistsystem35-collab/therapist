<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\Interface\Services\IAppointmentService;
use App\Domains\Appointments\Models\AppointmentSchedule;

class CreateAppointmentAction
{
    public function __construct(
        private readonly IAppointmentService $service,
    ) {}

    public function execute(CreateAppointmentData $data): AppointmentSchedule
    {
        return $this->service->create($data);
    }
}
