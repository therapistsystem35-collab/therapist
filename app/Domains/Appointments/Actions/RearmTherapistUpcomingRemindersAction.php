<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Interface\Repositories\IAppointmentReminderRepository;
use App\Domains\Appointments\Interface\Services\IAppointmentReminderService;
use App\Domains\Appointments\Models\AppointmentSchedule;

final class RearmTherapistUpcomingRemindersAction
{
    public function __construct(
        private readonly IAppointmentReminderRepository $reminderRepository,
        private readonly IAppointmentReminderService $reminderService,
    ) {}

    public function execute(int $therapistUserId, ?int $actorId = null): void
    {
        $appointments = $this->reminderRepository
            ->findUpcomingUnsentScheduledForTherapist($therapistUserId);

        foreach ($appointments as $appointment) {
            if (! $appointment instanceof AppointmentSchedule) {
                continue;
            }

            $appointmentId = (int) $appointment->id;
            $this->reminderService->invalidate($appointmentId);

            $fresh = $this->reminderRepository->findForExecution($appointmentId);

            if ($fresh === null) {
                continue;
            }

            $this->reminderService->arm($fresh, 'settings_rearm', $actorId);
        }
    }
}
