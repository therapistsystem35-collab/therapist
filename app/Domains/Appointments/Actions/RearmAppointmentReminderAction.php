<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentReminderRepository;
use App\Domains\Appointments\Services\AppointmentReminderService;

/**
 * Re-arms one appointment's reminder from scratch.
 *
 * Clears the current job id (unless an in-flight send claims the row) and
 * arms again, which mints a new job id when a reminder is due.
 */
final class RearmAppointmentReminderAction
{
    public const string OUTCOME_REARMED = 'rearmed';

    public const string OUTCOME_IN_FLIGHT_CLAIM = 'in_flight_claim';

    public const string OUTCOME_NOT_DUE_NOW = 'not_due_now';

    public function __construct(
        private readonly AppointmentReminderRepository $reminderRepository,
        private readonly AppointmentReminderService $reminderService,
    ) {}

    public function execute(AppointmentSchedule $appointment, string $trigger, ?int $actorId): string
    {
        $appointmentId = (int) $appointment->id;

        if (! $this->reminderRepository->clearJobIdUnlessClaimed($appointmentId)) {
            return self::OUTCOME_IN_FLIGHT_CLAIM;
        }

        $fresh = $this->reminderRepository->findForExecution($appointmentId);

        if ($fresh === null) {
            return self::OUTCOME_NOT_DUE_NOW;
        }

        $this->reminderService->arm($fresh, $trigger, $actorId);

        // arm() stamps the model only when it dispatched a new job.
        return $fresh->reminder_job_id !== null ? self::OUTCOME_REARMED : self::OUTCOME_NOT_DUE_NOW;
    }
}
