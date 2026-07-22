<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Interface\Services\IAppointmentReminderService;

final class SendAppointmentReminderAction
{
    public function __construct(
        private readonly IAppointmentReminderService $service,
    ) {}

    public function execute(int $appointmentId, string $jobId, int $attempt): void
    {
        $this->service->send($appointmentId, $jobId, $attempt);
    }
}
