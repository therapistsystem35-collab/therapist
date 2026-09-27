<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Listeners;

use App\Domains\PatientPortal\Actions\NotifyPatientTherapistLinkedAction;
use App\Domains\Patients\Events\PatientLinkedToExistingTherapist;

/**
 * Writes the patient inbox "therapist linked" row after a multi-therapist link.
 * Sync on purpose — same timing as the former direct Action call after commit.
 */
final class NotifyPatientTherapistLinkedListener
{
    public function __construct(
        private readonly NotifyPatientTherapistLinkedAction $notifyLinked,
    ) {}

    public function handle(PatientLinkedToExistingTherapist $event): void
    {
        $this->notifyLinked->execute(
            $event->patientUserId,
            $event->therapistUserId,
        );
    }
}
