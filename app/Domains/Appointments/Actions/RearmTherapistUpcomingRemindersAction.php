<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentReminderRepository;
use App\Domains\Appointments\Services\AppointmentReminderService;
use Carbon\CarbonImmutable;

/**
 * Re-arms a therapist's upcoming reminders after a settings change moved
 * their send instants.
 */
final class RearmTherapistUpcomingRemindersAction
{
    private const string OUTCOME_REARMED = 'rearmed';

    private const string OUTCOME_IN_FLIGHT_CLAIM = 'in_flight_claim';

    private const string OUTCOME_NOT_DUE_NOW = 'not_due_now';

    public function __construct(
        private readonly AppointmentReminderRepository $reminderRepository,
        private readonly AppointmentReminderService $reminderService,
        private readonly IAppointmentClock $clock,
    ) {}

    public function execute(int $therapistUserId, ?int $actorId = null): void
    {
        $zone = $this->clock->practiceZone($therapistUserId);
        $now = CarbonImmutable::now($zone);

        // One day of slack covers any zone offset; the instant filter below is exact.
        $candidates = $this->reminderRepository->findUnsentScheduledOnOrAfterDate(
            $therapistUserId,
            $now->utc()->subDay()->toDateString(),
        );

        foreach ($candidates as $appointment) {
            if (! $appointment instanceof AppointmentSchedule) {
                continue;
            }

            if ($this->clock->startAt($appointment, $zone)->lte($now)) {
                continue;
            }

            $this->rearmReminder($appointment, 'settings_rearm', $actorId);
        }
    }

    /**
     * Clears the current job id (unless an in-flight send claims the row) and
     * arms from scratch, which mints a new job id when a reminder is due.
     */
    private function rearmReminder(AppointmentSchedule $appointment, string $trigger, ?int $actorId): string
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
