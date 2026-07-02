<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Interface\Services\IAppointmentService;

class CompleteAppointmentAction
{
    public function __construct(
        private readonly IAppointmentService $service,
    ) {}

    /**
     * @param int $therapistId Therapist user id (`users.id`).
     */
    public function execute(int $appointmentId, int $therapistId): void
    {
        $this->service->complete($appointmentId, $therapistId);
    }
}
