<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Enums\ReminderMessageEventType;
use App\Domains\Appointments\Interface\Repositories\IAppointmentReminderMessageRepository;
use App\Domains\Appointments\Support\ReminderMessageLogGuard;
use App\Domains\Appointments\Support\ReminderMessageStatusResolver;
use Carbon\CarbonImmutable;

/**
 * The send budget or a Meta throttle held the reminder: the job puts a delayed copy of itself on
 * the queue. The open row counts the delay and shows it on the timeline.
 */
final class RecordReminderMessageDeferredAction
{
    public function __construct(private readonly IAppointmentReminderMessageRepository $messages) {}

    public function execute(int $appointmentId, string $jobId, string $reason, int $retryInSeconds): void
    {
        ReminderMessageLogGuard::attempt('deferred', function () use ($appointmentId, $jobId, $reason, $retryInSeconds): void {
            $message = $this->messages->findOpenForJob($appointmentId, $jobId);

            if ($message === null) {
                return;
            }

            $now = CarbonImmutable::now();
            $message->deferrals++;
            ReminderMessageStatusResolver::refresh($message);
            $message->last_status_at = $now;
            $this->messages->save($message);

            $this->messages->appendEvent($message, hash('sha256', $message->correlation_id.'|deferred|'.$message->deferrals), [
                'type' => ReminderMessageEventType::Deferred,
                'occurred_at' => $now,
                'received_at' => $now,
                'detail' => ['reason' => $reason, 'retry_in_seconds' => max(0, $retryInSeconds), 'deferral' => $message->deferrals],
            ]);
        });
    }
}
