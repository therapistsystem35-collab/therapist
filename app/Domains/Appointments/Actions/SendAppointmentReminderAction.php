<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Services\AppointmentReminderService;

final class SendAppointmentReminderAction
{
    public function __construct(
        private readonly AppointmentReminderService $service,
    ) {}

    public function execute(int $appointmentId, string $jobId, int $attempt): void
    {
        $this->service->send($appointmentId, $jobId, $attempt);
    }
}
