<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Interface\Services;

use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Models\AppointmentSchedule;

/**
 * Service contract for the AppointmentSchedule aggregate.
 *
 * Every mutating method receives $therapistId (the therapist's `users.id`)
 * so the service can verify ownership before touching the repository.
 * The therapist id is intentionally NOT part of UpdateAppointmentData — ownership is
 * an authorization concern, not user input.
 *
 * Status transitions are split into dedicated methods (confirm /
 * complete / cancel / markNoShow). There is no generic changeStatus()
 * by design — each transition has its own audit + policy needs.
 */
interface IAppointmentService
{

    public function create(CreateAppointmentData $data): AppointmentSchedule;

    public function update(UpdateAppointmentData $data, int $therapistId): AppointmentSchedule;


    public function confirm(int $id, int $therapistId): void;


    public function complete(int $id, int $therapistId): void;


    public function cancel(int $id, int $therapistId): void;

    public function markNoShow(int $id, int $therapistId): void;

    /**
     * Reverse a closed appointment (Completed / Cancelled / Missed) back to
     * Scheduled so the therapist can correct a mistaken status change. The
     * service also re-arms the auto-close job because the appointment is
     * active once again.
     */
    public function revertToScheduled(int $id, int $therapistId): void;

    public function delete(int $id, int $therapistId): void;

 
    public function linkSession(int $appointmentId, int $sessionId, int $therapistId): void;
}
