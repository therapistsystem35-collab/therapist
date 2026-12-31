<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Services;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\Actions\RecordReminderMessageNotSentAction;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Jobs\SendAppointmentReminderJob;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentReminderRepository;
use App\Domains\Appointments\Support\AppointmentReminderEligibility;
use App\Domains\Appointments\Support\AppointmentReminderSendInstantResolver;
use App\Domains\Appointments\Support\AppointmentReminderSkipLog;
use App\Domains\Appointments\Support\AppointmentReminderWindow;
use App\Domains\Automation\Exceptions\WhatsAppSendDeferred;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use Throwable;

/**
 * Arms appointment reminders: decides when (relative or fixed-time mode) and puts the delayed
 * SendAppointmentReminderJob on the queue. The send side lives in AppointmentReminderDelivery;
 * send(), recordFinalFailure() and recordDeferral() stay here as its entry points.
 */
class AppointmentReminderService
{
    public function __construct(
        private readonly AppointmentReminderRepository $repository,
        private readonly AuditLogService $auditLogService,
        private readonly AppointmentReminderEligibility $reminderEligibility,
        private readonly AppointmentClock $clock,
        private readonly AppointmentReminderSkipLog $skipLog,
        private readonly AppointmentReminderDelivery $delivery,
    ) {}

    public function arm(
        AppointmentSchedule $appointment,
        string $trigger,
        ?int $actorId = null,
    ): void {
        if (! $this->reminderEligibility->sendsReminders((int) $appointment->therapist_id)) {
            $this->auditLogService->log(
                AuditAction::ReminderSkippedFeatureGate,
                $appointment,
                $actorId,
                [],
                [
                    'appointment_id' => (int) $appointment->id,
                    'trigger' => $trigger,
                    'therapist_id' => (int) $appointment->therapist_id,
                ],
            );

            return;
        }

        if ($appointment->patient_id !== null
            && ! $this->reminderEligibility->patientAcceptsReminders((int) $appointment->patient_id)) {
            $this->skipLog->auditPatientOptedOut($appointment, $actorId, $trigger);
            $this->skipLog->recordNotSentMessage($appointment, RecordReminderMessageNotSentAction::REASON_OPTED_OUT);

            return;
        }

        $therapist = User::query()
            ->with('therapistProfile')
            ->find((int) $appointment->therapist_id);

        if ($therapist instanceof User && TherapistSubscriptionGuard::isLockedOut($therapist)) {
            $this->auditLogService->log(
                AuditAction::ReminderSkippedSubscriptionLockout,
                $appointment,
                $actorId,
                [],
                [
                    'appointment_id' => (int) $appointment->id,
                    'trigger' => $trigger,
                    'therapist_id' => (int) $appointment->therapist_id,
                ],
            );

            return;
        }

        if ($appointment->patient_id === null) {
            $this->repository->clearJobId((int) $appointment->id);

            return;
        }

        if ($appointment->status !== AppointmentStatus::Scheduled) {
            $this->repository->clearJobId((int) $appointment->id);

            return;
        }

        if ($appointment->reminder_sent_at !== null) {
            return;
        }

        $now = $this->clock->nowFor((int) $appointment->therapist_id);
        $startAt = $this->clock->startAt($appointment);

        if ($this->reminderMode($therapist) === ReminderMode::FixedTime) {
            $this->armFixedTime($appointment, $trigger, $actorId, $now, $startAt, $therapist);

            return;
        }

        $sendAt = AppointmentReminderSendInstantResolver::resolve(
            $startAt,
            ReminderMode::Relative,
            $now,
        );

        if ($sendAt === null) {
            $this->repository->clearJobId((int) $appointment->id);

            return;
        }

        $this->dispatchDelayedReminder(
            $appointment,
            $sendAt,
            $trigger,
            $actorId,
            auditAction: AuditAction::ReminderArmed,
        );
    }

    public function invalidate(int $appointmentId): void
    {
        $this->repository->clearJobId($appointmentId);
    }

    /**
     * Cancel paths: clear the pending reminder unless a send() already claimed the row, so a cancel
     * racing an in-flight send cannot wipe the claim and leave a stuck or duplicate reminder
     * (spec 13.8, edge 38).
     */
    public function invalidateKeepingClaim(int $appointmentId): void
    {
        $this->repository->clearJobIdUnlessClaimed($appointmentId);
    }

    public function resetAndReconcileAfterStartChange(
        int $appointmentId,
        bool $patientChanged,
        string $originalDate,
        string $originalTime,
        string $updatedDate,
        string $updatedTime,
        ?Carbon $previousReminderSentAt,
        ?int $actorId = null,
    ): void {
        unset($patientChanged);

        if ($originalDate === $updatedDate && $originalTime === $updatedTime) {
            return;
        }

        if ($previousReminderSentAt !== null) {
            $appointment = $this->repository->findForExecution($appointmentId);

            if ($appointment !== null) {
                $therapist = $appointment->therapist;
                $mode = $this->reminderMode($therapist);
                $reminderTime = $this->normalizedReminderTime($therapist);

                // Both wall clocks, and both window kinds (calendar day for
                // relative, reminder_time cycle for fixed time), are read in
                // the practice zone.
                $zone = $this->clock->zoneFor($appointment);
                $originalStart = $this->clock->localToInstant($originalDate, $originalTime, $zone);
                $newStart = $this->clock->localToInstant($updatedDate, $updatedTime, $zone);

                if (AppointmentReminderWindow::sameWindow(
                    $mode,
                    $originalStart,
                    $newStart,
                    $reminderTime,
                    $zone,
                )) {
                    $this->auditLogService->log(
                        AuditAction::ReminderResendSuppressedSameWindow,
                        $appointment,
                        $actorId,
                        [],
                        [
                            'appointment_id' => $appointmentId,
                            'original_date' => $originalDate,
                            'original_time' => $originalTime,
                            'updated_date' => $updatedDate,
                            'updated_time' => $updatedTime,
                            'prior_reminder_sent_at' => $previousReminderSentAt->toIso8601String(),
                            'reminder_mode' => $mode->value,
                        ],
                    );

                    return;
                }
            }
        }

        $this->repository->resetState($appointmentId);

        $appointment = $this->repository->findForExecution($appointmentId);

        if ($appointment !== null && $appointment->status === AppointmentStatus::Scheduled) {
            $this->arm($appointment, 'reschedule', $actorId);
        }
    }

    public function reconcileAfterRestore(
        int $appointmentId,
        ?int $actorId = null,
    ): void {
        $appointment = $this->repository->findForExecution($appointmentId);

        if ($appointment !== null) {
            $this->arm($appointment, 'restore', $actorId);
        }
    }

    public function queueForFixedTimeBatch(
        AppointmentSchedule $appointment,
        ?int $actorId = null,
    ): void {
        if ($appointment->patient_id === null
            || $appointment->status !== AppointmentStatus::Scheduled
            || $appointment->reminder_sent_at !== null
            || $appointment->reminder_job_id !== null) {
            return;
        }

        if (! $this->reminderEligibility->patientAcceptsReminders((int) $appointment->patient_id)) {
            $this->skipLog->auditPatientOptedOut($appointment, $actorId, 'fixed_time_batch');
            $this->skipLog->recordNotSentMessage($appointment, RecordReminderMessageNotSentAction::REASON_OPTED_OUT);

            return;
        }

        $now = $this->clock->nowFor((int) $appointment->therapist_id);
        $startAt = $this->clock->startAt($appointment);
        $sendAt = AppointmentReminderSendInstantResolver::resolve(
            $startAt,
            ReminderMode::FixedTime,
            $now,
        );

        if ($sendAt === null) {
            return;
        }

        $jobId = (string) Str::uuid();

        $this->repository->setJobId((int) $appointment->id, $jobId);

        try {
            SendAppointmentReminderJob::dispatch((int) $appointment->id, $jobId)
                ->afterCommit()
                ->delay(Carbon::instance($sendAt));
        } catch (Throwable $failure) {
            $this->repository->clearJobIdIfMatches((int) $appointment->id, $jobId);

            throw $failure;
        }

        $appointment->forceFill(['reminder_job_id' => $jobId]);

        $this->auditLogService->log(
            AuditAction::ReminderArmed,
            $appointment,
            $actorId,
            [],
            [
                'appointment_id' => (int) $appointment->id,
                'remind_at' => $sendAt->toIso8601String(),
                'trigger' => 'fixed_time_batch',
            ],
        );
    }

    /**
     * @param  bool  $deferred  the WhatsApp budget held this reminder at least once; it is then
     *                          dropped once the appointment has started
     */
    public function send(int $appointmentId, string $jobId, int $attempt, bool $deferred = false): void
    {
        $this->delivery->send($appointmentId, $jobId, $attempt, $deferred);
    }

    public function recordFinalFailure(
        int $appointmentId,
        string $jobId,
        Throwable $failure,
        int $attempts,
    ): void {
        $this->delivery->recordFinalFailure($appointmentId, $jobId, $failure, $attempts);
    }

    /**
     * The send budget or a Meta throttle held the reminder and the job is about to put a delayed
     * copy of itself on the queue: the reminder's log row shows the delay.
     */
    public function recordDeferral(int $appointmentId, string $jobId, WhatsAppSendDeferred $deferred): void
    {
        $this->delivery->recordDeferral($appointmentId, $jobId, $deferred);
    }

    private function reminderMode(?User $therapist): ReminderMode
    {
        $mode = $therapist?->therapistProfile?->reminder_mode;

        return $mode instanceof ReminderMode ? $mode : ReminderMode::Relative;
    }

    private function armFixedTime(
        AppointmentSchedule $appointment,
        string $trigger,
        ?int $actorId,
        CarbonImmutable $now,
        CarbonImmutable $startAt,
        ?User $therapist,
    ): void {
        $rawTime = $therapist?->therapistProfile?->reminder_time;
        $time = match (true) {
            is_string($rawTime) => trim($rawTime),
            $rawTime instanceof Carbon => $rawTime->format('H:i:s'),
            default => '',
        };

        if ($time === '') {
            $this->repository->clearJobId((int) $appointment->id);
            $this->auditLogService->log(
                AuditAction::ReminderSkippedFixedTimeMissing,
                $appointment,
                $actorId,
                [],
                [
                    'appointment_id' => (int) $appointment->id,
                    'trigger' => $trigger,
                    'appointment_start' => $startAt->toIso8601String(),
                ],
            );

            return;
        }

        // Calendar days and the batch cutoff are read in the practice zone
        // ($now comes from nowFor), where the daily batch runs.
        $practiceZone = $now->getTimezone()->getName();
        $appointmentDate = $startAt->setTimezone($practiceZone)->toDateString();
        $today = $now->toDateString();

        // Future calendar days are owned by the daily batch command on that day.
        if ($appointmentDate > $today) {
            $this->repository->clearJobId((int) $appointment->id);

            return;
        }

        // Past calendar days (or same day with a start already gone) do not get reminders.
        if ($appointmentDate < $today || $startAt->lte($now)) {
            $this->repository->clearJobId((int) $appointment->id);
            $this->auditLogService->log(
                AuditAction::ReminderSkippedFixedTimePassed,
                $appointment,
                $actorId,
                [],
                [
                    'appointment_id' => (int) $appointment->id,
                    'trigger' => $trigger,
                    'appointment_start' => $startAt->toIso8601String(),
                ],
            );

            return;
        }

        $todaysCutoff = $this->clock->localToInstant($today, $time, $practiceZone);

        // Same day, before the therapist's daily batch clock — leave for the scheduler.
        if ($now->lt($todaysCutoff)) {
            $this->repository->clearJobId((int) $appointment->id);

            return;
        }

        $sendAt = AppointmentReminderSendInstantResolver::resolve(
            $startAt,
            ReminderMode::FixedTime,
            $now,
        );

        if ($sendAt === null) {
            $this->repository->clearJobId((int) $appointment->id);

            if ($startAt->lte($now)) {
                $this->auditLogService->log(
                    AuditAction::ReminderSkippedFixedTimePassed,
                    $appointment,
                    $actorId,
                    [],
                    [
                        'appointment_id' => (int) $appointment->id,
                        'trigger' => $trigger,
                        'appointment_start' => $startAt->toIso8601String(),
                    ],
                );
            }

            return;
        }

        $this->dispatchDelayedReminder(
            $appointment,
            $sendAt,
            $trigger,
            $actorId,
            auditAction: AuditAction::ReminderArmedImmediateFixedTimeFallback,
            auditExtra: ['appointment_start' => $startAt->toIso8601String()],
        );
    }

    /**
     * @param  array<string, mixed>  $auditExtra
     */
    private function dispatchDelayedReminder(
        AppointmentSchedule $appointment,
        CarbonInterface $sendAt,
        string $trigger,
        ?int $actorId,
        AuditAction $auditAction,
        array $auditExtra = [],
    ): void {
        $jobId = (string) Str::uuid();

        $this->repository->setJobId((int) $appointment->id, $jobId);

        try {
            SendAppointmentReminderJob::dispatch((int) $appointment->id, $jobId)
                ->afterCommit()
                ->delay(Carbon::instance($sendAt));
        } catch (Throwable $failure) {
            $this->repository->clearJobIdIfMatches((int) $appointment->id, $jobId);

            throw $failure;
        }

        $appointment->forceFill(['reminder_job_id' => $jobId]);

        $this->auditLogService->log(
            $auditAction,
            $appointment,
            $actorId,
            [],
            array_merge([
                'appointment_id' => (int) $appointment->id,
                'remind_at' => $sendAt->toIso8601String(),
                'trigger' => $trigger,
            ], $auditExtra),
        );
    }

    private function normalizedReminderTime(?User $therapist): string
    {
        $rawTime = $therapist?->therapistProfile?->reminder_time;

        return match (true) {
            is_string($rawTime) => trim($rawTime),
            $rawTime instanceof Carbon => $rawTime->format('H:i:s'),
            default => '00:00:00',
        };
    }
}
