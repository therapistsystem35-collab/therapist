<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Enums\ReminderMessageEventType;
use App\Domains\Appointments\Interface\Repositories\IAppointmentReminderMessageRepository;
use App\Domains\Appointments\Support\ReminderMessageLogGuard;
use App\Domains\Appointments\Support\ReminderMessageStatusResolver;
use Carbon\CarbonImmutable;

/**
 * The reminder job stopped for good before Meta accepted its message: it gave up after its last
 * try (final_failure, shown as rejected), or a later run found it should not send at all (shown as
 * not sent). Without this the row would stay queued or delayed forever.
 */
final class CloseReminderMessageAction
{
    /** The therapist's plan no longer included reminders, or the subscription was hard-locked. */
    public const string REASON_PLAN_NO_REMINDERS = 'plan_no_reminders';

    public function __construct(private readonly IAppointmentReminderMessageRepository $messages) {}

    public function execute(
        int $appointmentId,
        string $jobId,
        string $reason,
        ?string $errorCode = null,
        ?string $errorMessage = null,
    ): void {
        ReminderMessageLogGuard::attempt('closed', function () use ($appointmentId, $jobId, $reason, $errorCode, $errorMessage): void {
            $message = $this->messages->findOpenForJob($appointmentId, $jobId);

            if ($message === null) {
                return;
            }

            $now = CarbonImmutable::now();
            $finalFailure = $reason === ReminderMessageStatusResolver::FINAL_FAILURE;

            $message->closed_at = $now;
            $message->closed_reason = $reason;

            // A refusal Meta already reported keeps its own code and message.
            if ($finalFailure && $message->rejected_at === null) {
                $message->rejected_at = $now;
                $message->error_code = $errorCode;
                $message->error_message = $errorMessage !== null ? mb_substr($errorMessage, 0, 2000) : null;
            }

            ReminderMessageStatusResolver::refresh($message);
            $this->messages->save($message);

            $this->messages->appendEvent($message, hash('sha256', $message->correlation_id.'|closed'), [
                'type' => $finalFailure ? ReminderMessageEventType::Rejected : ReminderMessageEventType::NotSent,
                'occurred_at' => $now,
                'received_at' => $now,
                'error_code' => $finalFailure ? $message->error_code : null,
                'error_message' => $finalFailure ? $message->error_message : null,
                'detail' => ['reason' => $reason, 'final' => true],
            ]);
        });
    }
}
