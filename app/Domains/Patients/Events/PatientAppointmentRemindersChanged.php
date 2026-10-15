<?php

declare(strict_types=1);

namespace App\Domains\Patients\Events;

/**
 * Appointment reminders were turned on or off for one therapist-patient row.
 *
 * The flag is already saved when this fires. The Appointments listener is
 * synchronous on purpose: the caller reports how many reminders were cancelled
 * or re-armed, so the listener records them here.
 */
final class PatientAppointmentRemindersChanged
{
    public int $remindersCancelled = 0;

    public int $remindersRearmed = 0;

    public function __construct(
        public readonly int $patientId,
        public readonly bool $enabled,
        public readonly int $actorUserId,
    ) {}
}
