<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Jobs;

use App\Core\Logging\LogRedactor;
use App\Domains\Appointments\Actions\RecordAppointmentReminderFinalFailureAction;
use App\Domains\Appointments\Actions\SendAppointmentReminderAction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

final class SendAppointmentReminderJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 30;

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new RateLimited('appointment-reminders')];
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function __construct(
        public readonly int $appointmentId,
        public readonly string $jobId,
    ) {}

    public function handle(
        SendAppointmentReminderAction $sendAction,
        RecordAppointmentReminderFinalFailureAction $failureAction,
    ): void {
        $attempt = $this->attempts();

        try {
            $sendAction->execute($this->appointmentId, $this->jobId, $attempt);
        } catch (Throwable $failure) {
            if ($attempt < $this->tries) {
                $delay = $this->backoff()[$attempt - 1];
                $this->writeLog('warning', 'Appointment reminder delivery retry scheduled.', $failure, [
                    'attempt' => $attempt,
                    'retry_in_seconds' => $delay,
                ]);
                $this->release($delay);

                return;
            }

            try {
                $failureAction->execute(
                    $this->appointmentId,
                    $this->jobId,
                    $failure,
                    $attempt,
                );
            } catch (Throwable $auditFailure) {
                $this->writeLog('error', 'Appointment reminder final-failure audit could not be recorded.', $auditFailure, [
                    'attempt' => $attempt,
                ]);
            }

            $this->writeLog('error', 'Appointment reminder delivery failed permanently.', $failure, [
                'attempt' => $attempt,
            ]);
            $this->fail($failure);
        }
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function writeLog(
        string $level,
        string $message,
        Throwable $failure,
        array $context,
    ): void {
        try {
            Log::log($level, $message, array_merge($context, [
                'appointment_id' => $this->appointmentId,
                'exception_class' => $failure::class,
                'error' => LogRedactor::maskSensitiveSubstrings($failure->getMessage()),
            ]));
        } catch (Throwable) {
            // Logging must never escape the queue retry boundary.
        }
    }
}
