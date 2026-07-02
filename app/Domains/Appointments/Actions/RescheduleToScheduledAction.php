<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Interface\Services\IAppointmentService;

/**
 * Reverse an already-closed appointment (Completed / Cancelled / Missed)
 * back to Scheduled. Used by the detail modal's "Mark scheduled" button
 * when the therapist needs to undo an erroneous status change without
 * deleting and recreating the row.
 */
class RescheduleToScheduledAction
{
    public function __construct(
        private readonly IAppointmentService $service,
    ) {}

    /**
     * @param int $therapistId Therapist user id (`users.id`).
     */
    public function execute(int $appointmentId, int $therapistId): void
    {
        $this->service->revertToScheduled($appointmentId, $therapistId);
    }
}
