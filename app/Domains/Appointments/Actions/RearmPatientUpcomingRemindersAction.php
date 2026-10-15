<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentReminderRepository;
use App\Domains\Patients\Models\Patient;

/**
 * Re-arms one patient's upcoming reminders after reminders were turned back on.
 *
 * Only future Scheduled appointments with no reminder sent are touched, and
 * walk-ins are never candidates. The send ladder and the same-window rule are
 * whatever arm() applies today.
 */
final class RearmPatientUpcomingRemindersAction
{
    public function __construct(
        private readonly AppointmentReminderRepository $reminderRepository,
        private readonly RearmAppointmentReminderAction $rearmAppointmentReminder,
        private readonly IAppointmentClock $clock,
    ) {}

    /**
     * @return int Reminders actually armed.
     */
    public function execute(Patient $patient, ?int $actorId = null): int
    {
        $therapistId = (int) $patient->therapist_id;
        $now = $this->clock->nowFor($therapistId);
        $rearmed = 0;

        $candidates = $this->reminderRepository->findUnsentScheduledForPatientOnOrAfterDate(
            (int) $patient->id,
            $now->utc()->subDay()->toDateString(),
        );

        foreach ($candidates as $appointment) {
            if (! $appointment instanceof AppointmentSchedule || $this->clock->startAt($appointment)->lte($now)) {
                continue;
            }

            $outcome = $this->rearmAppointmentReminder->execute($appointment, 'reminders_turned_on', $actorId);

            if ($outcome === RearmAppointmentReminderAction::OUTCOME_REARMED) {
                $rearmed++;
            }
        }

        return $rearmed;
    }
}
