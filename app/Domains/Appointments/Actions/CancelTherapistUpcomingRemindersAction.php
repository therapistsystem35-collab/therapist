<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentReminderRepository;
use App\Domains\Therapists\Models\TherapistProfile;

/**
 * Cancels a therapist's armed reminders after they lost reminders: their plan no longer includes
 * them, or their subscription is hard-locked.
 *
 * Cancelling means clearing the job id, like CancelPatientUpcomingRemindersAction: the delayed
 * job wakes, fails its token check and exits. A row an in-flight send has claimed is left to that
 * send, reminder_sent_at is never touched and nothing is deleted. A log row the cancelled job had
 * already opened (a deferred send) is closed as not sent for the plan.
 */
final class CancelTherapistUpcomingRemindersAction
{
    public const string ACTION_PLAN_CHANGE_CANCELLED = 'reminder.plan_change_cancelled';

    public function __construct(
        private readonly AppointmentReminderRepository $reminderRepository,
        private readonly CloseReminderMessageAction $closeMessage,
        private readonly AuditLogService $auditLogService,
        private readonly IAppointmentClock $clock,
    ) {}

    /**
     * @return int Reminders cancelled.
     */
    public function execute(int $therapistUserId): int
    {
        $now = $this->clock->nowFor($therapistUserId);
        $cancelled = 0;

        $candidates = $this->reminderRepository->findScheduledOnOrAfterDate(
            $therapistUserId,
            $now->utc()->subDay()->toDateString(),
        );

        foreach ($candidates as $appointment) {
            if (! $appointment instanceof AppointmentSchedule
                || $appointment->reminder_job_id === null
                || $appointment->reminder_sent_at !== null
                || $this->clock->startAt($appointment)->lte($now)) {
                continue;
            }

            $jobId = (string) $appointment->reminder_job_id;

            if ($this->reminderRepository->clearJobIdUnlessClaimed((int) $appointment->id)) {
                $this->closeMessage->execute((int) $appointment->id, $jobId, CloseReminderMessageAction::REASON_PLAN_NO_REMINDERS);
                $cancelled++;
            }
        }

        if ($cancelled > 0) {
            $this->auditLogService->log(
                self::ACTION_PLAN_CHANGE_CANCELLED,
                TherapistProfile::query()->where('user_id', $therapistUserId)->first(),
                null,
                [],
                ['reminders_cancelled' => $cancelled, 'trigger' => RearmTherapistUpcomingRemindersAction::TRIGGER_PLAN_CHANGE],
            );
        }

        return $cancelled;
    }
}
