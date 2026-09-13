<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentReminderRepository;
use App\Domains\Appointments\Services\AppointmentReminderService;

final class RearmTherapistUpcomingRemindersAction
{
    public function __construct(
        private readonly AppointmentReminderRepository $reminderRepository,
        private readonly AppointmentReminderService $reminderService,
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
