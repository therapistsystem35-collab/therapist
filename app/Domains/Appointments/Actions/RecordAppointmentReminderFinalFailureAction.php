<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Interface\Services\IAppointmentReminderService;
use Throwable;

final class RecordAppointmentReminderFinalFailureAction
{
    public function __construct(
        private readonly IAppointmentReminderService $service,
    ) {}

    public function execute(
        int $appointmentId,
        string $jobId,
        Throwable $failure,
        int $attempts,
    ): void {
        $this->service->recordFinalFailure(
            $appointmentId,
            $jobId,
            $failure,
            $attempts,
        );
    }
}
