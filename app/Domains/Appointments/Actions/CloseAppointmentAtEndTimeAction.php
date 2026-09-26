<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentStatusSource;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Services\AppointmentReminderService;

/**
 * Auto-closes a scheduled appointment when its end window elapses.
 *
 * Distinct from interactive complete via AppointmentService::complete():
 * correlates via close_job_id (supersession-safe) and does not require an
 * interactive therapist actor.
 */
final class CloseAppointmentAtEndTimeAction
{
    public function __construct(
        private readonly AppointmentReminderService $reminderService,
        private readonly AppointmentRepository $repository,
    ) {}

    public function execute(int $appointmentId, string $jobId): void
    {
        $appointment = AppointmentSchedule::query()->find($appointmentId);

        if ($appointment === null) {
            return;
        }

        if ($appointment->status !== AppointmentStatus::Scheduled) {
            return;
        }

        if ($appointment->close_job_id !== $jobId) {
            return;
        }

        $this->repository->updateCloseJobId($appointmentId, null);

        // System-completed: shown to the therapist as "Unconfirmed" until
        // they confirm it.
        $this->repository->updateStatus(
            $appointmentId,
            AppointmentStatus::Completed,
            AppointmentStatusSource::System,
        );

        $this->reminderService->invalidate($appointmentId);
    }
}
