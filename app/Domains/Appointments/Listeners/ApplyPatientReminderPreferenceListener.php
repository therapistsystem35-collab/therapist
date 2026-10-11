<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Listeners;

use App\Domains\Appointments\Actions\CancelPatientUpcomingRemindersAction;
use App\Domains\Appointments\Actions\RearmPatientUpcomingRemindersAction;
use App\Domains\Patients\Events\PatientAppointmentRemindersChanged;
use App\Domains\Patients\Models\Patient;

/**
 * Sync on purpose, inside the caller's transaction: the toggle reports the
 * cancelled and re-armed counts, and queue dispatch is afterCommit, so a
 * rollback leaves no job behind.
 */
final class ApplyPatientReminderPreferenceListener
{
    public function __construct(
        private readonly CancelPatientUpcomingRemindersAction $cancelUpcomingReminders,
        private readonly RearmPatientUpcomingRemindersAction $rearmUpcomingReminders,
    ) {}

    public function handle(PatientAppointmentRemindersChanged $event): void
    {
        $patient = Patient::query()->find($event->patientId);

        if ($patient === null) {
            return;
        }

        if ($event->enabled) {
            $event->remindersRearmed = $this->rearmUpcomingReminders->execute($patient, $event->actorUserId);

            return;
        }

        $event->remindersCancelled = $this->cancelUpcomingReminders->execute($patient);
    }
}
