<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Services;

use App\Core\Audit\Services\AuditLogService;
use App\Core\Logging\LogRedactor;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Appointments\Jobs\SendAppointmentReminderJob;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentReminderRepository;
use App\Domains\Appointments\Support\AppointmentReminderClaimToken;
use App\Domains\Appointments\Support\AppointmentReminderEligibility;
use App\Domains\Appointments\Support\AppointmentReminderSendInstantResolver;
use App\Domains\Appointments\Support\AppointmentReminderWindow;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Support\WhatsAppVariableSanitizer;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Interface\Support\IClinicLocationLinkResolver;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Presenters\TherapistProfilePresenter;
use App\Domains\Therapists\Services\TherapistLocationService;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use Throwable;
use Twilio\Exceptions\TwilioException;

class AppointmentReminderService
{
    private const int DELIVERY_MARK_MAX_ATTEMPTS = 3;

    public function __construct(
        private readonly AppointmentReminderRepository $repository,
        private readonly AppointmentReminderRecipientResolver $recipientResolver,
        private readonly AppointmentReminderTemplateResolver $templateResolver,
        private readonly IMessageChannel $messageChannel,
        private readonly AuditLogService $auditLogService,
        private readonly AdminSettingService $adminSettingService,
        private readonly AppointmentReminderEligibility $reminderEligibility,
        private readonly TherapistLocationService $therapistLocationService,
        private readonly IAppointmentClock $clock,
        private readonly IClinicLocationLinkResolver $clinicLocationLinkResolver,
        private readonly WhatsAppVariableSanitizer $variableSanitizer,
    ) {}

    public function arm(
        AppointmentSchedule $appointment,
        string $trigger,
        ?int $actorId = null,
    ): void {
        if (! $this->reminderEligibility->sendsReminders((int) $appointment->therapist_id)) {
            $this->auditLogService->log(
                'reminder.skipped_feature_gate',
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

        $therapist = User::query()
            ->with('therapistProfile')
            ->find((int) $appointment->therapist_id);

        if ($therapist instanceof User && TherapistSubscriptionGuard::isLockedOut($therapist)) {
            $this->auditLogService->log(
                'reminder.skipped_subscription_lockout',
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
            auditAction: 'reminder.armed',
        );
    }

    /**
     * The instant the reminder for this appointment would be sent, or null when it would not be sent at
     * all (reminders off for the therapist, subscription locked out, WhatsApp reminders switched off
     * globally, no patient or contact, not scheduled, already sent, fixed time with no time or already
     * passed). Read only: it follows the branching of arm() and armFixedTime() but writes, audits and
     * dispatches nothing. Online booking uses it to decide between a confirmation message and the
     * reminder itself (spec 12.2).
     */
    public function reminderSendTime(AppointmentSchedule $appointment): ?CarbonImmutable
    {
        $therapistId = (int) $appointment->therapist_id;

        if (! $this->reminderEligibility->sendsReminders($therapistId)) {
            return null;
        }

        $therapist = User::query()->with('therapistProfile')->find($therapistId);

        if ($therapist instanceof User && TherapistSubscriptionGuard::isLockedOut($therapist)) {
            return null;
        }

        if ($appointment->patient_id === null
            || $appointment->status !== AppointmentStatus::Scheduled
            || $appointment->reminder_sent_at !== null
            || ! $this->adminSettingService->areWhatsAppRemindersEnabled()
            || $this->recipientResolver->resolve($appointment) === null) {
            return null;
        }

        $now = $this->clock->nowFor($therapistId);
        $startAt = $this->clock->startAt($appointment);

        if ($this->reminderMode($therapist) !== ReminderMode::FixedTime) {
            return AppointmentReminderSendInstantResolver::resolve($startAt, ReminderMode::Relative, $now);
        }

        $rawTime = $therapist?->therapistProfile?->reminder_time;
        $time = match (true) {
            is_string($rawTime) => trim($rawTime),
            $rawTime instanceof Carbon => $rawTime->format('H:i:s'),
            default => '',
        };

        if ($time === '') {
            return null;
        }

        $practiceZone = $now->getTimezone()->getName();
        $appointmentDate = $startAt->setTimezone($practiceZone)->toDateString();
        $today = $now->toDateString();

        // A later day belongs to that day's batch, at the therapist's reminder time.
        if ($appointmentDate > $today) {
            return $this->clock->localToInstant($appointmentDate, $time, $practiceZone);
        }

        if ($appointmentDate < $today || $startAt->lte($now)) {
            return null;
        }

        $todaysCutoff = $this->clock->localToInstant($today, $time, $practiceZone);

        // Same day, before the therapist's batch time: left for the scheduler.
        if ($now->lt($todaysCutoff)) {
            return $todaysCutoff;
        }

        return AppointmentReminderSendInstantResolver::resolve($startAt, ReminderMode::FixedTime, $now);
    }

    /**
     * Sends the reminder right now and marks it sent, through the same claim mechanism as the delayed
     * job (spec 12.2.1): set a job id, claim the row, send, mark sent if the claim is still current.
     * Because arm(), queueForFixedTimeBatch(), claimForSend() and markSentIfCurrent() all skip rows with
     * reminder_sent_at set, the fallback delay and the fixed time batch then skip this appointment on their
     * own: one appointment, one reminder.
     *
     * Returns false when nothing was sent (no recipient, switched off, already sent, claim lost). If the
     * send itself fails the reminder is re-armed through the normal path and the failure is rethrown.
     */
    public function sendNowAndMarkSent(int $appointmentId): bool
    {
        $appointment = $this->repository->findForExecution($appointmentId);

        if ($appointment === null
            || $appointment->status !== AppointmentStatus::Scheduled
            || $appointment->patient_id === null
            || $appointment->reminder_sent_at !== null
            || ! $this->adminSettingService->areWhatsAppRemindersEnabled()) {
            return false;
        }

        $recipient = $this->recipientResolver->resolve($appointment);

        if ($recipient === null) {
            return false;
        }

        $template = $this->templateResolver->resolve($appointment->location_type);
        $variables = $this->buildReminderVariables($appointment, $recipient->recipientName);
        $jobId = (string) Str::uuid();
        $claimToken = AppointmentReminderClaimToken::mint();

        // The delayed job armed at create now finds a different job id and steps aside.
        $this->repository->setJobId($appointmentId, $jobId);

        if (! $this->repository->claimForSend($appointmentId, $jobId, $claimToken)) {
            return false;
        }

        try {
            $this->messageChannel->send(new MessageData(
                to: $recipient->phone,
                body: '',
                variables: $variables,
                contentSid: $template->contentSid,
            ));
        } catch (Throwable $failure) {
            $this->repository->clearJobIdIfMatches($appointmentId, $claimToken);

            $fresh = $this->repository->findForExecution($appointmentId);

            if ($fresh !== null) {
                $this->arm($fresh, 'send_now_failed');
            }

            throw $failure;
        }

        $this->persistSentStateOrFailAfterDelivery(
            $appointment,
            $appointmentId,
            $jobId,
            $claimToken,
            1,
            $recipient->recipientKind,
            $template->templateName,
            $template->contentSid,
            $variables,
        );

        return true;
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
                        'reminder.resend_suppressed_same_window',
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
            'reminder.armed',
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

    public function send(int $appointmentId, string $jobId, int $attempt): void
    {
        $appointment = $this->repository->findForExecution($appointmentId);

        if ($appointment === null
            || $appointment->status !== AppointmentStatus::Scheduled
            || $appointment->patient_id === null
            || $appointment->reminder_sent_at !== null) {
            return;
        }

        if ($appointment->reminder_job_id !== $jobId) {
            $this->tryRecoverPersistAfterSuccessfulDelivery($appointment, $appointmentId, $jobId, $attempt);

            return;
        }

        $recipient = $this->recipientResolver->resolve($appointment);

        if ($recipient === null) {
            $this->repository->clearJobIdIfMatches($appointmentId, $jobId);
            $this->auditLogService->log(
                'reminder.skipped_no_contact',
                $appointment,
                null,
                [],
                ['appointment_id' => $appointmentId],
            );

            return;
        }

        if (! $this->adminSettingService->areWhatsAppRemindersEnabled()) {
            $this->auditLogService->log(
                'reminder.skipped_whatsapp_reminders_disabled',
                $appointment,
                null,
                [],
                [
                    'appointment_id' => $appointmentId,
                    'job_id' => $jobId,
                ],
            );

            return;
        }

        $template = $this->templateResolver->resolve($appointment->location_type);
        $variables = $this->buildReminderVariables($appointment, $recipient->recipientName);
        $claimToken = AppointmentReminderClaimToken::mint();

        if (! $this->repository->claimForSend($appointmentId, $jobId, $claimToken)) {
            return;
        }

        try {
            $this->messageChannel->send(new MessageData(
                to: $recipient->phone,
                body: '',
                variables: $variables,
                contentSid: $template->contentSid,
            ));
        } catch (Throwable $failure) {
            $this->repository->restoreClaimForRetry($appointmentId, $claimToken, $jobId);

            throw $failure;
        }

        $this->persistSentStateOrFailAfterDelivery(
            $appointment,
            $appointmentId,
            $jobId,
            $claimToken,
            $attempt,
            $recipient->recipientKind,
            $template->templateName,
            $template->contentSid,
            $variables,
        );
    }

    public function recordFinalFailure(
        int $appointmentId,
        string $jobId,
        Throwable $failure,
        int $attempts,
    ): void {
        $appointment = $this->repository->findForExecution($appointmentId);

        if ($appointment === null || $appointment->reminder_job_id !== $jobId) {
            return;
        }

        $metadata = $this->templateResolver->resolveMetadata($appointment->location_type);

        $this->auditLogService->log(
            'reminder.failed_final',
            $appointment,
            null,
            [],
            [
                'appointment_id' => $appointmentId,
                'attempts' => $attempts,
                'exception_class' => $failure::class,
                'error' => LogRedactor::maskSensitiveSubstrings($failure->getMessage()),
                'location_type' => $appointment->location_type->value,
                'template' => $metadata->templateName,
                'content_sid' => $metadata->contentSid !== '' ? $metadata->contentSid : null,
                'failure_reason' => $this->classifyFailureReason($failure),
                'channel' => 'whatsapp',
            ],
        );
    }

    private function markSentWithRetries(int $appointmentId, string $claimToken): bool
    {
        for ($markAttempt = 0; $markAttempt < self::DELIVERY_MARK_MAX_ATTEMPTS; $markAttempt++) {
            if ($this->repository->markSentIfCurrent($appointmentId, $claimToken, $this->clock->storageNow())) {
                return true;
            }

            if ($markAttempt < self::DELIVERY_MARK_MAX_ATTEMPTS - 1) {
                usleep(10_000);
            }
        }

        return false;
    }

    private function tryRecoverPersistAfterSuccessfulDelivery(
        AppointmentSchedule $appointment,
        int $appointmentId,
        string $armedJobId,
        int $attempt,
    ): void {
        // Only a claim left by this job's earlier attempt can be recovered. A
        // plain job id means the row was re-armed since; the new job owns it.
        if ($attempt <= 1 || ! AppointmentReminderClaimToken::isClaim($appointment->reminder_job_id)) {
            return;
        }

        $claimToken = (string) $appointment->reminder_job_id;
        $recipient = $this->recipientResolver->resolve($appointment);

        if ($recipient === null) {
            if ($this->markSentWithRetries($appointmentId, $claimToken)) {
                return;
            }

            $this->failMarkAfterDelivery(
                $appointment,
                $appointmentId,
                $armedJobId,
                $claimToken,
                $attempt,
            );
        }

        $template = $this->templateResolver->resolve($appointment->location_type);
        $variables = $this->buildReminderVariables($appointment, $recipient->recipientName);

        $this->persistSentStateOrFailAfterDelivery(
            $appointment,
            $appointmentId,
            $armedJobId,
            $claimToken,
            $attempt,
            $recipient->recipientKind,
            $template->templateName,
            $template->contentSid,
            $variables,
            recoveredFromPersistFailure: true,
        );
    }

    /**
     * @param  array<string, string>  $variables
     */
    private function persistSentStateOrFailAfterDelivery(
        AppointmentSchedule $appointment,
        int $appointmentId,
        string $armedJobId,
        string $claimToken,
        int $attempt,
        string $recipientKind,
        string $templateName,
        string $contentSid,
        array $variables,
        bool $recoveredFromPersistFailure = false,
    ): void {
        if ($this->markSentWithRetries($appointmentId, $claimToken)) {
            $this->finalizeSuccessfulDelivery(
                $appointment,
                $appointmentId,
                $recipientKind,
                $attempt,
                $templateName,
                $contentSid,
                $variables,
                $recoveredFromPersistFailure,
            );

            return;
        }

        $this->failMarkAfterDelivery(
            $appointment,
            $appointmentId,
            $armedJobId,
            $claimToken,
            $attempt,
        );
    }

    /**
     * @param  array<string, string>  $variables
     */
    private function finalizeSuccessfulDelivery(
        AppointmentSchedule $appointment,
        int $appointmentId,
        string $recipientKind,
        int $attempt,
        string $templateName,
        string $contentSid,
        array $variables,
        bool $recoveredFromPersistFailure = false,
    ): void {
        $appointment->forceFill([
            'reminder_job_id' => null,
            'reminder_sent_at' => $this->clock->storageNow(),
        ]);

        $payload = [
            'appointment_id' => $appointmentId,
            'channel' => 'whatsapp',
            'recipient_kind' => $recipientKind,
            'attempt' => $attempt,
            'template' => $templateName,
            'content_sid' => $contentSid,
            'location_type' => $appointment->location_type->value,
            'appointment_start' => $this->clock->startAt($appointment)->toIso8601String(),
            'content_variable_2' => $variables['2'],
            'content_variables' => $this->auditReminderContentVariables($variables),
        ];

        if ($recoveredFromPersistFailure) {
            $payload['recovered_from_persist_failure'] = true;
        }

        $this->auditLogService->log(
            'reminder.sent',
            $appointment,
            null,
            [],
            $payload,
        );
    }

    private function failMarkAfterDelivery(
        AppointmentSchedule $appointment,
        int $appointmentId,
        string $armedJobId,
        string $claimToken,
        int $attempt,
    ): never {
        $this->auditLogService->log(
            ReconcileStuckReminderClaimsService::ACTION_MARK_FAILED_AFTER_DELIVERY,
            $appointment,
            null,
            [],
            [
                'appointment_id' => $appointmentId,
                'claim_token' => $claimToken,
                'job_id' => $claimToken,
                'armed_job_id' => $armedJobId,
                'mark_attempts' => self::DELIVERY_MARK_MAX_ATTEMPTS,
                'attempt' => $attempt,
                'channel' => 'whatsapp',
            ],
        );

        throw new MessageDeliveryException(
            'WhatsApp delivery succeeded but reminder state could not be persisted; queue retry will reconcile.',
        );
    }

    private function classifyFailureReason(Throwable $failure): string
    {
        if (! $failure instanceof MessageDeliveryException) {
            return 'unknown';
        }

        if (str_contains($failure->getMessage(), 'reminder state could not be persisted')) {
            return 'mark_after_delivery_failed';
        }

        if (str_contains($failure->getMessage(), 'content template SID is not configured')) {
            return 'template_sid_not_configured';
        }

        if ($failure->getPrevious() instanceof TwilioException) {
            return 'provider_rejected';
        }

        return 'delivery_failed';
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
                'reminder.skipped_fixed_time_missing',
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
                'reminder.skipped_fixed_time_passed',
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
                    'reminder.skipped_fixed_time_passed',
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
            auditAction: 'reminder.armed_immediate_fixed_time_fallback',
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
        string $auditAction,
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

    /**
     * Redacted copy of Twilio content variables for durable audit storage.
     *
     * @param  array<string, string>  $variables
     * @return array<string, string>
     */
    private function auditReminderContentVariables(array $variables): array
    {
        $redacted = [];

        foreach ($variables as $key => $value) {
            $key = (string) $key;

            $redacted[$key] = match ($key) {
                '2', '3' => $value,
                '1' => LogRedactor::maskContact($value) ?? '***',
                '5', '6' => $this->auditReminderContactOrLocationVariable($value),
                default => LogRedactor::maskSensitiveSubstrings($value),
            };
        }

        return $redacted;
    }

    private function auditReminderContactOrLocationVariable(string $value): string
    {
        $trimmed = trim($value);

        if ($trimmed === '') {
            return $value;
        }

        if (preg_match('/^\+?[\d\s\-]{7,20}$/', $trimmed) === 1) {
            return LogRedactor::maskPhone($trimmed);
        }

        return LogRedactor::maskSensitiveSubstrings($trimmed);
    }

    /**
     * @return array<string, string>
     */
    private function buildReminderVariables(AppointmentSchedule $appointment, string $recipientName): array
    {
        $therapistName = TherapistProfilePresenter::reminderDisplayName(
            $appointment->therapist?->therapistProfile,
            $appointment->therapist
        );

        $variables = [
            '1' => $recipientName,
            '2' => $this->formatReminderAppointmentDate($appointment),
            '3' => Carbon::parse((string) $appointment->time)->format('g:i A'),
            '4' => (string) ($therapistName !== '' ? $therapistName : 'Therapist'),
        ];

        if ($appointment->location_type !== AppointmentLocationType::Clinic) {
            $variables['5'] = $this->formatClinicContactPhoneVariable(null, $appointment);

            return $this->sanitizeReminderVariables($variables, clinic: false);
        }

        $location = $this->resolveClinicLocation($appointment);
        $locationLine = $this->formatClinicLocationVariable($location);

        $variables['5'] = (string) ($locationLine !== '' ? $locationLine : 'Clinic location');
        $variables['6'] = $this->formatClinicContactPhoneVariable($location, $appointment);

        return $this->sanitizeReminderVariables($variables, clinic: true);
    }

    private function formatReminderAppointmentDate(AppointmentSchedule $appointment): string
    {
        $date = $appointment->date;

        if ($date === null) {
            return '';
        }

        return $date->format('M j, Y');
    }

    /**
     * @param  array<string, string>  $variables
     * @return array<string, string>
     */
    private function sanitizeReminderVariables(array $variables, bool $clinic): array
    {
        // No length cap: reminder output stays byte for byte what it was before the shared sanitizer.
        return $this->variableSanitizer->sanitize($variables, [
            '1' => 'Patient',
            '2' => 'soon',
            '3' => 'soon',
            '4' => 'Therapist',
            '5' => $clinic ? 'Clinic location' : 'Contact your clinic',
            '6' => 'Contact your clinic',
        ], maxLength: null);
    }

    private function resolveClinicLocation(AppointmentSchedule $appointment): ?TherapistLocation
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

    private function formatClinicLocationVariable(?TherapistLocation $location): string
    {
        return $this->clinicLocationLinkResolver->reminderLocationLine($location);
    }

    private function formatClinicContactPhoneVariable(
        ?TherapistLocation $location,
        AppointmentSchedule $appointment,
    ): string {
        if ($location !== null) {
            $locationPhone = trim((string) ($location->phone ?? ''));

            if ($locationPhone !== '') {
                return app(PhoneDisplayFormatter::class)->format($locationPhone);
            }
        }

        $therapistPhone = trim((string) ($appointment->therapist?->phone ?? ''));

        if ($therapistPhone !== '') {
            return app(PhoneDisplayFormatter::class)->format($therapistPhone);
        }

        return 'Contact your clinic';
    }
}
