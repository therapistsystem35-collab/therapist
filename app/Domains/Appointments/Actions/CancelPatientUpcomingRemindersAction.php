<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentReminderRepository;
use App\Domains\Patients\Models\Patient;

/**
 * Cancels one patient's scheduled reminders after reminders were turned off.
 *
 * Cancelling means clearing the job id: the delayed job wakes, fails its
 * token check and exits. A row an in-flight send has claimed is left to that
 * send, and reminder_sent_at is never touched.
 */
final class CancelPatientUpcomingRemindersAction
{
    public function __construct(
        private readonly AppointmentReminderRepository $reminderRepository,
        private readonly IAppointmentClock $clock,
    ) {}

    /**
     * @return int Reminders cancelled.
     */
    public function execute(Patient $patient): int
    {
        $now = $this->clock->nowFor((int) $patient->therapist_id);
        $cancelled = 0;

        $candidates = $this->reminderRepository->findUnsentScheduledForPatientOnOrAfterDate(
            (int) $patient->id,
            $now->utc()->subDay()->toDateString(),
        );

        foreach ($candidates as $appointment) {
            if (! $appointment instanceof AppointmentSchedule
                || $appointment->reminder_job_id === null
                || $this->clock->startAt($appointment)->lte($now)) {
                continue;
            }

            if ($this->reminderRepository->clearJobIdUnlessClaimed((int) $appointment->id)) {
                $cancelled++;
            }
        }

        return $cancelled;
    }
}
