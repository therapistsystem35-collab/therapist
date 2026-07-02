<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Interface\Services\IAppointmentService;
use App\Domains\Appointments\Models\AppointmentSchedule;

/**
 * Reschedule (edit) an existing appointment. Delegates to the service's
 * update path which handles ownership verification, the not-editable guard,
 * injury-belongs-to-patient re-validation, and re-dispatching the
 * auto-close job for the new end time.
 *
 * patient_id, therapist_id, status, and workout_session_id are intentionally
 * absent from UpdateAppointmentData — they each have a dedicated mutation
 * path and must never be touched by an edit form.
 */
class RescheduleAppointmentAction
{
    public function __construct(
        private readonly IAppointmentService $service,
    ) {}

    /**
     * @param int $therapistId Therapist user id (`users.id`).
     */
    public function execute(UpdateAppointmentData $data, int $therapistId): AppointmentSchedule
    {
        return $this->service->update($data, $therapistId);
    }
}
