<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Listeners;

use App\Domains\Patients\Events\PatientTherapistCountIncreased;
use App\Domains\Therapists\Services\PatientLimitNotificationService;

/**
 * Best-effort inbox when a therapist's patient count crosses a plan max.
 * Sync on purpose — same timing as the former direct service call after commit.
 */
final class NotifyPatientLimitAfterCountIncreaseListener
{
    public function __construct(
        private readonly PatientLimitNotificationService $patientLimitNotificationService,
    ) {}

    public function handle(PatientTherapistCountIncreased $event): void
    {
        $this->patientLimitNotificationService->notifyAfterCountIncrease(
            $event->therapistUserId,
            $event->previousCount,
            $event->currentCount,
        );
    }
}
