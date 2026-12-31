<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Support;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\Actions\RecordReminderMessageNotSentAction;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Services\TherapistLocationService;

/**
 * What arming (AppointmentReminderService) and sending (AppointmentReminderDelivery) both write
 * when a reminder is skipped, and the clinic location both read for the reminder log row.
 */
final class AppointmentReminderSkipLog
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly RecordReminderMessageNotSentAction $recordNotSent,
        private readonly TherapistLocationService $therapistLocationService,
    ) {}

    public function auditPatientOptedOut(AppointmentSchedule $appointment, ?int $actorId, string $trigger): void
    {
        $this->auditLogService->log(
            AuditAction::ReminderSkippedPatientOptedOut,
            $appointment,
            $actorId,
            [],
            [
                'appointment_id' => (int) $appointment->id,
                'patient_id' => (int) $appointment->patient_id,
                'trigger' => $trigger,
            ],
        );
    }

    /**
     * The patient opted out or cannot be reached: the log shows the skip as a not-sent row (or the
     * job's open row, closed). Best effort, like every reminder log write.
     */
    public function recordNotSentMessage(AppointmentSchedule $appointment, string $reason, ?string $jobId = null): void
    {
        $this->recordNotSent->execute(
            $appointment,
            fn (): ?TherapistLocation => $this->resolveClinicLocation($appointment),
            $reason,
            $jobId,
        );
    }

    public function resolveClinicLocation(AppointmentSchedule $appointment): ?TherapistLocation
    {
        if ($appointment->therapistLocation !== null) {
            return $appointment->therapistLocation;
        }

        $therapist = $appointment->therapist;

        if ($therapist === null) {
            return null;
        }

        return $this->therapistLocationService->defaultLocationForTherapistUser($therapist);
    }
}
