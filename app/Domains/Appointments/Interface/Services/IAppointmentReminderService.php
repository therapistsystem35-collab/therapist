<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Interface\Services;

use App\Domains\Appointments\Models\AppointmentSchedule;
use Carbon\Carbon;
use Throwable;

interface IAppointmentReminderService
{
    public function arm(
        AppointmentSchedule $appointment,
        string $trigger,
        ?int $actorId = null,
    ): void;

    public function invalidate(int $appointmentId): void;

    public function resetAndReconcileAfterStartChange(
        int $appointmentId,
        bool $patientChanged,
        string $originalDate,
        string $originalTime,
        string $updatedDate,
        string $updatedTime,
        ?Carbon $previousReminderSentAt,
        ?int $actorId = null,
    ): void;

    public function reconcileAfterRestore(
        int $appointmentId,
        ?int $actorId = null,
    ): void;

    /**
     * Queue a reminder for the fixed-time daily batch (same calendar day).
     */
    public function queueForFixedTimeBatch(
        AppointmentSchedule $appointment,
        ?int $actorId = null,
    ): void;

    public function send(int $appointmentId, string $jobId, int $attempt): void;

    public function recordFinalFailure(
        int $appointmentId,
        string $jobId,
        Throwable $failure,
        int $attempts,
    ): void;
}
