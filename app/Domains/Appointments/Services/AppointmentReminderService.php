<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Services;

use App\Core\Logging\LogRedactor;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Interface\Repositories\IAppointmentReminderRepository;
use App\Domains\Appointments\Interface\Services\IAppointmentReminderRecipientResolver;
use App\Domains\Appointments\Interface\Services\IAppointmentReminderService;
use App\Domains\Appointments\Jobs\SendAppointmentReminderJob;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Subscriptions\Interface\Services\IFeatureAccessService;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Therapists\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Throwable;

final class AppointmentReminderService implements IAppointmentReminderService
{
    public function __construct(
        private readonly IAppointmentReminderRepository $repository,
        private readonly IAppointmentReminderRecipientResolver $recipientResolver,
        private readonly IMessageChannel $messageChannel,
        private readonly IAuditLogService $auditLogService,
        private readonly IFeatureAccessService $featureAccessService,
    ) {}

    public function arm(
        AppointmentSchedule $appointment,
        string $trigger,
        ?int $actorId = null,
    ): void {
        if (! $this->featureAccessService->hasAutomation((int) $appointment->therapist_id)) {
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

        $therapist = User::query()->find((int) $appointment->therapist_id);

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

        $now = now(config('app.timezone'));
        $startAt = $this->startAt($appointment);

        if ($startAt->lt($now->copy()->addHours(24))) {
            $this->repository->clearJobId((int) $appointment->id);
            $this->auditLogService->log(
                'reminder.skipped_less_than_24h',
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

        $jobId = (string) Str::uuid();
        $remindAt = $startAt->copy()->subHours(24);

        $this->repository->setJobId((int) $appointment->id, $jobId);

        try {
            SendAppointmentReminderJob::dispatch((int) $appointment->id, $jobId)
                ->delay($remindAt);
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
                'remind_at' => $remindAt->toIso8601String(),
                'trigger' => $trigger,
            ],
        );
    }

    public function invalidate(int $appointmentId): void
    {
        $this->repository->clearJobId($appointmentId);
    }

    public function resetAndReconcileAfterStartChange(
        int $appointmentId,
        ?int $actorId = null,
    ): void {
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

    public function send(int $appointmentId, string $jobId, int $attempt): void
    {
        $appointment = $this->repository->findForExecution($appointmentId);

        if ($appointment === null
            || $appointment->status !== AppointmentStatus::Scheduled
            || $appointment->patient_id === null
            || $appointment->reminder_job_id !== $jobId
            || $appointment->reminder_sent_at !== null) {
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

        $therapistName = trim((string) $appointment->therapist?->fullName());

        $this->messageChannel->send(new MessageData(
            to: $recipient->phone,
            body: '',
            variables: [
                '1' => $recipient->recipientName,
                '2' => Carbon::parse((string) $appointment->time)->format('g:i A'),
                '3' => $therapistName !== '' ? $therapistName : 'Therapist',
            ],
            contentSid: trim((string) config('services.twilio.whatsapp_appointment_reminder_template')),
        ));

        if (! $this->repository->markSentIfCurrent($appointmentId, $jobId)) {
            return;
        }

        $appointment->forceFill([
            'reminder_job_id' => null,
            'reminder_sent_at' => now(),
        ]);

        $this->auditLogService->log(
            'reminder.sent',
            $appointment,
            null,
            [],
            [
                'appointment_id' => $appointmentId,
                'channel' => 'whatsapp',
                'recipient_kind' => $recipient->recipientKind,
                'attempt' => $attempt,
                'template' => 'theralink_appointment_reminder',
            ],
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
            ],
        );
    }

    private function startAt(AppointmentSchedule $appointment): Carbon
    {
        return Carbon::parse(
            $appointment->date->format('Y-m-d').' '.(string) $appointment->time,
            (string) config('app.timezone'),
        );
    }
}
