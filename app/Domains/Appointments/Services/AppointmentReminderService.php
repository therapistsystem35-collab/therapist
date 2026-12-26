<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Services;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Logging\LogRedactor;
use App\Domains\Appointments\Actions\CloseReminderMessageAction;
use App\Domains\Appointments\Actions\RecordReminderMessageDeferredAction;
use App\Domains\Appointments\Actions\RecordReminderMessageNotSentAction;
use App\Domains\Appointments\Actions\RecordReminderMessageQueuedAction;
use App\Domains\Appointments\DTO\AppointmentWhatsAppMessage;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Jobs\SendAppointmentReminderJob;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentReminderRepository;
use App\Domains\Appointments\Support\AppointmentReminderClaimToken;
use App\Domains\Appointments\Support\AppointmentReminderEligibility;
use App\Domains\Appointments\Support\AppointmentReminderSendInstantResolver;
use App\Domains\Appointments\Support\AppointmentReminderWindow;
use App\Domains\Appointments\Support\AppointmentWhatsAppMessageBuilder;
use App\Domains\Appointments\Support\ReminderMessageStatusResolver;
use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\DTO\WhatsAppFailedSend;
use App\Domains\Automation\Events\WhatsAppSendDropped;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Exceptions\MetaWhatsAppApiException;
use App\Domains\Automation\Exceptions\WhatsAppSendDeferred;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Support\UnicodeIsolate;
use App\Domains\Automation\Support\WhatsAppProvider;
use App\Domains\Automation\Support\WhatsAppTemplateKey;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Services\TherapistLocationService;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use Throwable;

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
        private readonly AppointmentClock $clock,
        private readonly AppointmentWhatsAppMessageBuilder $messageBuilder,
        private readonly RecordReminderMessageQueuedAction $recordQueuedMessage,
        private readonly RecordReminderMessageDeferredAction $recordDeferredMessage,
        private readonly CloseReminderMessageAction $closeMessage,
        private readonly RecordReminderMessageNotSentAction $recordNotSent,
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
            $this->auditPatientOptedOut($appointment, $actorId, $trigger);
            $this->recordNotSentMessage($appointment, RecordReminderMessageNotSentAction::REASON_OPTED_OUT);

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

    private function auditPatientOptedOut(AppointmentSchedule $appointment, ?int $actorId, string $trigger): void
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
            $this->auditPatientOptedOut($appointment, $actorId, 'fixed_time_batch');
            $this->recordNotSentMessage($appointment, RecordReminderMessageNotSentAction::REASON_OPTED_OUT);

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
        $appointment = $this->repository->findForExecution($appointmentId);

        if ($appointment === null
            || $appointment->status !== AppointmentStatus::Scheduled
            || $appointment->patient_id === null
            || $appointment->reminder_sent_at !== null) {
            // Already sent: its row is Meta's, not closed here.
            if ($appointment === null || $appointment->reminder_sent_at === null) {
                $this->closeOpenReminderMessage($appointmentId, $jobId, 'appointment_closed');
            }

            return;
        }

        if ($appointment->reminder_job_id !== $jobId) {
            $this->tryRecoverPersistAfterSuccessfulDelivery($appointment, $appointmentId, $jobId, $attempt);

            // A claim token is this job's own delivered send being recovered, not a replacement.
            if (! AppointmentReminderClaimToken::isClaim($appointment->reminder_job_id)) {
                $this->closeOpenReminderMessage($appointmentId, $jobId, 'replaced');
            }

            return;
        }

        // The plan, opt-out and lockout are read again here, in arm()'s order: any of them may have
        // changed since the job was armed.
        if (! $this->reminderEligibility->sendsReminders((int) $appointment->therapist_id)) {
            $this->skipSendForTherapist($appointment, $jobId, AuditAction::ReminderSkippedFeatureGate);

            return;
        }

        if (! $this->reminderEligibility->patientAcceptsReminders((int) $appointment->patient_id)) {
            $this->repository->clearJobIdIfMatches($appointmentId, $jobId);
            $this->auditPatientOptedOut($appointment, null, 'send');
            $this->recordNotSentMessage($appointment, RecordReminderMessageNotSentAction::REASON_OPTED_OUT, $jobId);

            return;
        }

        // Inside the post-expiry grace the therapist is not locked out and the reminder still sends.
        if ($appointment->therapist instanceof User && TherapistSubscriptionGuard::isLockedOut($appointment->therapist)) {
            $this->skipSendForTherapist($appointment, $jobId, AuditAction::ReminderSkippedSubscriptionLockout);

            return;
        }

        if ($deferred && $this->clock->startAt($appointment)->isPast()) {
            $this->repository->clearJobIdIfMatches($appointmentId, $jobId);
            $this->closeOpenReminderMessage($appointmentId, $jobId, 'past_start');
            $this->recordDroppedReminder($appointment, $appointmentId);
            $this->auditLogService->log(
                AuditAction::ReminderSkippedDeferredPastStart,
                $appointment,
                null,
                [],
                [
                    'appointment_id' => $appointmentId,
                    'appointment_start' => $this->clock->startAt($appointment)->toIso8601String(),
                    'channel' => 'whatsapp',
                ],
            );

            return;
        }

        $recipient = $this->recipientResolver->resolve($appointment);

        if ($recipient === null) {
            $this->repository->clearJobIdIfMatches($appointmentId, $jobId);
            $this->recordNotSentMessage($appointment, RecordReminderMessageNotSentAction::REASON_NO_CONTACT, $jobId);
            $this->auditLogService->log(
                AuditAction::ReminderSkippedNoContact,
                $appointment,
                null,
                [],
                ['appointment_id' => $appointmentId],
            );

            return;
        }

        if (! $this->adminSettingService->areWhatsAppRemindersEnabled()) {
            $this->closeOpenReminderMessage($appointmentId, $jobId, 'reminders_disabled');
            $this->auditLogService->log(
                AuditAction::ReminderSkippedWhatsappRemindersDisabled,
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
        $message = $this->buildReminderMessage($appointment, $recipient->recipientName);
        $claimToken = AppointmentReminderClaimToken::mint();

        if (! $this->repository->claimForSend($appointmentId, $jobId, $claimToken)) {
            return;
        }

        // Best effort, so a null id just means this send has no reminder log row.
        $correlationId = $this->recordQueuedMessage->execute($appointment, $recipient, $message->meta, $this->resolveClinicLocation($appointment), $jobId, $attempt);

        try {
            $this->messageChannel->send(new MessageData(
                to: $recipient->phone,
                body: '',
                therapistId: (int) $appointment->therapist_id,
                template: $message->meta,
                context: new MessageContext(MessageContext::APPOINTMENT, $appointmentId),
                correlationId: $correlationId,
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
            $message,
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

        $metadata = $this->templateResolver->resolve($appointment->location_type);

        $this->auditLogService->log(
            AuditAction::ReminderFailedFinal,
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
                'failure_reason' => $this->classifyFailureReason($failure),
                'channel' => 'whatsapp',
            ],
        );

        $graphError = $this->graphErrorOf($failure);
        $this->closeMessage->execute(
            $appointmentId,
            $jobId,
            ReminderMessageStatusResolver::FINAL_FAILURE,
            $graphError?->graphCode !== null ? (string) $graphError->graphCode : null,
            LogRedactor::maskSensitiveSubstrings($graphError?->getMessage() ?? $failure->getMessage()),
        );
    }

    /**
     * The send budget or a Meta throttle held the reminder and the job is about to put a delayed
     * copy of itself on the queue: the reminder's log row shows the delay.
     */
    public function recordDeferral(int $appointmentId, string $jobId, WhatsAppSendDeferred $deferred): void
    {
        $this->recordDeferredMessage->execute($appointmentId, $jobId, $deferred->reason->value, $deferred->retryAfterSeconds);
    }

    private function closeOpenReminderMessage(int $appointmentId, string $jobId, string $reason): void
    {
        $this->closeMessage->execute($appointmentId, $jobId, $reason);
    }

    /**
     * The patient opted out or cannot be reached: the log shows the skip as a not-sent row (or the
     * job's open row, closed). Best effort, like every reminder log write.
     */
    private function recordNotSentMessage(AppointmentSchedule $appointment, string $reason, ?string $jobId = null): void
    {
        $this->recordNotSent->execute(
            $appointment,
            fn (): ?TherapistLocation => $this->resolveClinicLocation($appointment),
            $reason,
            $jobId,
        );
    }

    /**
     * The therapist's plan no longer includes reminders, or the subscription is hard-locked, by
     * the time the job runs. Nothing is sent; only a row the job already opened (a deferred send)
     * is closed, and no new row is written.
     */
    private function skipSendForTherapist(AppointmentSchedule $appointment, string $jobId, AuditAction $auditAction): void
    {
        $appointmentId = (int) $appointment->id;

        $this->repository->clearJobIdIfMatches($appointmentId, $jobId);
        $this->closeOpenReminderMessage($appointmentId, $jobId, CloseReminderMessageAction::REASON_PLAN_NO_REMINDERS);
        $this->auditLogService->log(
            $auditAction,
            $appointment,
            null,
            [],
            [
                'appointment_id' => $appointmentId,
                'trigger' => 'send',
                'therapist_id' => (int) $appointment->therapist_id,
            ],
        );
    }

    /**
     * A deferred reminder dropped because the appointment started: Automation writes one failed
     * outbound row, so the message log shows it.
     */
    private function recordDroppedReminder(AppointmentSchedule $appointment, int $appointmentId): void
    {
        WhatsAppSendDropped::dispatch(new WhatsAppFailedSend(
            templateKey: WhatsAppTemplateKey::fromMetaTemplate($this->templateResolver->resolve($appointment->location_type)->metaTemplate),
            therapistId: (int) $appointment->therapist_id,
            userId: null,
            errorCode: WhatsAppFailedSend::DEFERRAL_EXPIRED,
            provider: WhatsAppProvider::META,
            context: new MessageContext(MessageContext::APPOINTMENT, $appointmentId),
            recipientHash: null,
        ));
    }

    private function graphErrorOf(Throwable $failure): ?MetaWhatsAppApiException
    {
        for ($e = $failure; $e !== null; $e = $e->getPrevious()) {
            if ($e instanceof MetaWhatsAppApiException) {
                return $e;
            }
        }

        return null;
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
        $message = $this->buildReminderMessage($appointment, $recipient->recipientName);

        $this->persistSentStateOrFailAfterDelivery(
            $appointment,
            $appointmentId,
            $armedJobId,
            $claimToken,
            $attempt,
            $recipient->recipientKind,
            $template->templateName,
            $message,
            recoveredFromPersistFailure: true,
        );
    }

    private function persistSentStateOrFailAfterDelivery(
        AppointmentSchedule $appointment,
        int $appointmentId,
        string $armedJobId,
        string $claimToken,
        int $attempt,
        string $recipientKind,
        string $templateName,
        AppointmentWhatsAppMessage $message,
        bool $recoveredFromPersistFailure = false,
    ): void {
        if ($this->markSentWithRetries($appointmentId, $claimToken)) {
            $this->finalizeSuccessfulDelivery(
                $appointment,
                $appointmentId,
                $recipientKind,
                $attempt,
                $templateName,
                $message,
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

    private function finalizeSuccessfulDelivery(
        AppointmentSchedule $appointment,
        int $appointmentId,
        string $recipientKind,
        int $attempt,
        string $templateName,
        AppointmentWhatsAppMessage $message,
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
            'location_type' => $appointment->location_type->value,
            'appointment_start' => $this->clock->startAt($appointment)->toIso8601String(),
            'content_variable_2' => $message->meta->bodyParameters[1] ?? '',
            // What was actually sent: the Meta body, English then Arabic half. Button codes are
            // never stored.
            'content_variables' => $this->auditMetaBodyParameters($message),
        ];

        if ($recoveredFromPersistFailure) {
            $payload['recovered_from_persist_failure'] = true;
        }

        $this->auditLogService->log(
            AuditAction::ReminderSent,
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
            AuditAction::ReminderMarkFailedAfterDelivery,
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

        throw MessageDeliveryException::afterDelivery(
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

        if (str_contains($failure->getMessage(), 'Meta template is not set')) {
            return 'meta_template_not_set';
        }

        if ($failure->providerRejected()) {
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

    /**
     * Redacted copy of the Meta body parameters for durable audit storage, keyed "1" onwards. Each
     * slot is masked by what it holds.
     *
     * @return array<string, string>
     */
    private function auditMetaBodyParameters(AppointmentWhatsAppMessage $message): array
    {
        $redacted = [];

        foreach ($message->meta->bodyParameters as $index => $value) {
            // The Arabic half's isolate marks would hide a phone from the phone mask.
            $value = UnicodeIsolate::strip($value);
            $redacted[(string) ($index + 1)] = match ($message->metaSlots[$index] ?? null) {
                AppointmentWhatsAppMessage::SLOT_DATE, AppointmentWhatsAppMessage::SLOT_TIME => $value,
                AppointmentWhatsAppMessage::SLOT_NAME => LogRedactor::maskContact($value) ?? '***',
                AppointmentWhatsAppMessage::SLOT_LOCATION, AppointmentWhatsAppMessage::SLOT_PHONE => $this->auditReminderContactOrLocationVariable($value),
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

    private function buildReminderMessage(AppointmentSchedule $appointment, string $recipientName): AppointmentWhatsAppMessage
    {
        $template = $this->templateResolver->resolve($appointment->location_type);

        return $this->messageBuilder->build(
            $appointment,
            $this->resolveClinicLocation($appointment),
            $recipientName,
            $template->metaTemplate,
        );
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
}
